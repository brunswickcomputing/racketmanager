<?php
declare( strict_types=1 );
/**
 * Tournament team admin controller
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Exception;
use Racketmanager\Admin\View_Models\Tournament_Team_Page_View_Model;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\League\Ports\League_Team_Query_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Day_Lookup;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;

/**
 * Coordinates the tournament team administration workflow.
 *
 * Validates access, resolves the requested team in an optional league and tournament context,
 * prepares supporting data for the edit screen, and returns either a page view model or an
 * error response suitable for display in the admin interface.
 */
final readonly class Tournament_Team_Admin_Controller {

    /**
     * Initialises the instance with the services required to manage tournaments, leagues, teams, clubs, action authorisation, and league queries.
     *
     * @param Tournament_Lookup_Interface  $tournament_lookup Tournament lookup port.
     * @param League_Service_Interface     $league_service Service for league-related operations.
     * @param Team_Service_Interface       $team_service Service for team-related operations.
     * @param Club_Query_Service_Interface $club_service Service for club-related operations.
     * @param Action_Guard_Interface       $action_guard Guard used to validate whether actions are allowed.
     * @param League_Team_Query_Interface  $league_team_queries Service used to query league data.
     *
     * @return void
     */
    public function __construct(
        private Tournament_Lookup_Interface $tournament_lookup,
        private League_Service_Interface $league_service,
        private Team_Service_Interface $team_service,
        private Club_Query_Service_Interface $club_service,
        private Action_Guard_Interface $action_guard,
        private League_Team_Query_Interface $league_team_queries,
    ) {
    }

    /**
     * Handles the team edit request by validating permissions, resolving the requested team, loading related league or tournament context, and preparing the page view model.
     *
     * @param array $query Request query data containing the team identifier and optional league, season, or tournament identifiers.
     *
     * @return array Response data containing either an error message with message type or the view model required to render the team edit page.
     */
    public function handle( array $query ): array {
        try {
            $this->action_guard->assert_capability( 'edit_teams' );
            $team_id    = $this->resolve_team_id( $query );
            $context    = $this->resolve_league_context( $query );
            $tournament = $this->resolve_tournament( $query );
            $team       = $this->resolve_team( $context['league'], $team_id );
        } catch ( Exception $e ) {
            return array(
                'message'      => $e->getMessage(),
                'message_type' => true,
            );
        }

        return array(
            'view_model' => new Tournament_Team_Page_View_Model(
                $team,
                $context['league'],
                $tournament,
                $this->club_service->get_clubs(),
                __( 'Edit Team', 'racketmanager' ),
                __( 'Update', 'racketmanager' ),
                $context['file'],
                $context['season'],
                $context['match_days'],
            ),
        );
    }

    /**
     * Resolves the team identifier from the request query.
     *
     * @param array $query Request query data.
     *
     * @return int Team identifier.
     * @throws Invalid_Argument_Exception When no team is specified.
     */
    private function resolve_team_id( array $query ): int {
        $team_id = isset( $query['edit'] ) ? intval( $query['edit'] ) : 0;
        if ( ! $team_id ) {
            throw new Invalid_Argument_Exception( esc_html__( 'Team not specified', 'racketmanager' ) );
        }
        return $team_id;
    }

    /**
     * Resolves the optional league context (league, template file, season and match days).
     *
     * @param array $query Request query data.
     *
     * @return array{league: ?object, file: string, season: string, match_days: array} League context.
     */
    private function resolve_league_context( array $query ): array {
        $context = array(
            'league'     => null,
            'file'       => 'team.php',
            'season'     => '',
            'match_days' => array(),
        );
        if ( isset( $query['league_id'] ) ) {
            $league                = $this->league_service->get_league( intval( $query['league_id'] ) );
            $context['league']     = $league ?: null;
            $context['season']     = isset( $query['season'] ) ? sanitize_text_field( wp_unslash( $query['season'] ) ) : '';
            $context['match_days'] = Match_Day_Lookup::all();
            if ( $league && $league->event->competition->is_player_entry ) {
                $context['file'] = 'player-team.php';
            }
        }
        return $context;
    }

    /**
     * Resolves the optional tournament from the request query.
     *
     * @param array $query Request query data.
     *
     * @return object|null Tournament, or null when none requested.
     * @throws Tournament_Not_Found_Exception When the requested tournament does not exist.
     */
    private function resolve_tournament( array $query ): ?object {
        $tournament_id = isset( $query['tournament'] ) ? intval( $query['tournament'] ) : 0;
        return $tournament_id ? $this->tournament_lookup->get_tournament( $tournament_id ) : null;
    }

    /**
     * Resolves the team, using league details when a league is available.
     *
     * @param object|null $league  League context, if any.
     * @param int         $team_id Team identifier.
     *
     * @return object Team.
     * @throws Invalid_Argument_Exception When the team cannot be found.
     */
    private function resolve_team( ?object $league, int $team_id ): object {
        $team = $league ? $this->league_team_queries->get_team_dtls( $league, $team_id ) : $this->team_service->get_team_by_id( $team_id );
        if ( ! $team ) {
            throw new Invalid_Argument_Exception( esc_html__( 'Team not found', 'racketmanager' ) );
        }
        return $team;
    }
}
