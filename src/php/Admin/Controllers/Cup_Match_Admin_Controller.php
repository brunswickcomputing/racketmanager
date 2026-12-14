<?php
declare( strict_types=1 );
/**
 * Cup Match Admin Controller
 *
 * Handles view=match on cup screens (editing single cup match).
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Tournament_Fixtures_Page_View_Model;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Tournament\DTO\Draw_Action_Request_DTO;
use Racketmanager\Application\Admin\DTO\Championship\Draw_Action_Response_DTO;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Admin\Ports\Draw_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;

/**
 * Cup Match Admin Controller.
 */
final readonly class Cup_Match_Admin_Controller {

    /**
     * Construct.
     *
     * @param Competition_Lookup_Interface     $competition_lookup Competition lookup.
     * @param League_Repository_Interface      $league_repository League repository.
     * @param Fixture_Repository_Interface     $fixture_repository Fixture repository.
     * @param Team_Repository_Interface        $team_repository Team repository.
     * @param Draw_Action_Dispatcher_Interface $draw_action_dispatcher Draw action dispatcher.
     * @param Action_Guard_Interface           $action_guard Action guard.
     * @param Http_Request_Interface           $request Request.
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private League_Repository_Interface $league_repository,
        private Fixture_Repository_Interface $fixture_repository,
        private Team_Repository_Interface $team_repository,
        private Draw_Action_Dispatcher_Interface $draw_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     *
     * @return array{view_model?:Tournament_Fixtures_Page_View_Model, redirect?:string, message?:string, message_type?:bool|string}
     *
     * @throws Competition_Not_Found_Exception When the operation fails.
     * @throws League_Not_Found_Exception When the operation fails.
     * @throws Fixture_Not_Found_Exception When the operation fails.
     */
    public function match_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        $is_post = $this->request->is_post();

        if ( $is_post ) {
            $league_id = isset( $query['league'] ) ? intval( $query['league'] ) : ( isset( $query['league_id'] ) ? intval( $query['league_id'] ) : ( isset( $post['league_id'] ) ? intval( $post['league_id'] ) : null ) );
            $season    = isset( $post['season'] ) ? sanitize_text_field( wp_unslash( strval( $post['season'] ) ) ) : ( isset( $query['season'] ) ? sanitize_text_field( wp_unslash( strval( $query['season'] ) ) ) : null );

            $dto = new Draw_Action_Request_DTO(
                tournament_id: 0,
                league_id: $league_id ?? 0,
                season: $season,
                post: $post
            );

            try {
                $response = $this->draw_action_dispatcher->handle( $dto );
            } catch ( Invalid_Status_Exception $e ) {
                $response = new Draw_Action_Response_DTO(
                    message: $e->getMessage(),
                    message_type: Admin_Message_Type::ERROR
                );
            }

            if ( $response->is_handled() ) {
                $extra_args = array();
                if ( null !== $response->tab_override && '' !== $response->tab_override ) {
                    $extra_args['tab'] = $response->tab_override;
                }

                $redirect = Admin_Redirect_Url_Builder::cup_screen( $query, $extra_args );

                return array(
                    'redirect'     => $redirect,
                    'message'      => $response->message,
                    'message_type' => Admin_Message_Mapper::to_legacy( $response->message_type ),
                );
            }
        }

        $season         = isset( $query['season'] ) ? intval( $query['season'] ) : null;
        $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : null;
        $league_id      = isset( $query['league'] ) ? intval( $query['league'] ) : ( isset( $query['league_id'] ) ? intval( $query['league_id'] ) : null );
        $final_key      = isset( $query['final'] ) ? sanitize_text_field( wp_unslash( strval( $query['final'] ) ) ) : null;
        $match_id       = isset( $query['edit'] ) ? intval( $query['edit'] ) : null;

        if ( ! $competition_id ) {
            throw new Competition_Not_Found_Exception( __( 'Competition not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $competition = $this->competition_lookup->get_competition( $competition_id );
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( __( 'Competition not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        if ( ! $league_id ) {
            throw new League_Not_Found_Exception( __( 'League not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $league = $this->league_repository->find_by_id( (int) $league_id );
        if ( ! $league instanceof League ) {
            throw new League_Not_Found_Exception( __( 'League not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        if ( ! $match_id ) {
            throw new Fixture_Not_Found_Exception( __( 'Match not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $match = $this->fixture_repository->find_by_id( (int) $match_id );
        if ( ! $match ) {
            throw new Fixture_Not_Found_Exception( __( 'Match not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $is_finals       = true;
        $single_cup_game = true;
        $bulk            = false;
        $mode            = 'edit';
        $edit            = true;
        $form_title      = __( 'Edit Match', 'racketmanager' );
        $submit_title    = $form_title;
        $matches         = array( $match );
        $match_day       = $match->match_day ?? null;
        $max_matches     = 1;

        $final       = $league->championship?->get_finals( $final_key ?? false );
        $final_teams = $league->championship?->get_final_teams( $final['key'] ?? '' ) ?? array();

        if ( is_numeric( $match->home_team ?? null ) ) {
            $home_team  = $this->team_repository->find_by_id( (int) $match->home_team );
            $home_title = (string) ( $home_team?->title ?? '' );
        } else {
            $home_team  = $final_teams[ $match->home_team ] ?? null;
            $home_title = (string) ( $home_team?->title ?? '' );
        }

        if ( is_numeric( $match->away_team ?? null ) ) {
            $away_team  = $this->team_repository->find_by_id( (int) $match->away_team );
            $away_title = (string) ( $away_team?->title ?? '' );
        } else {
            $away_team  = $final_teams[ $match->away_team ] ?? null;
            $away_title = (string) ( $away_team?->title ?? '' );
        }

        $vm = new Tournament_Fixtures_Page_View_Model(
            league: $league,
            tournament: $competition,
            competition: $competition,
            season: (string) $season,
            form_title: $form_title,
            submit_title: $submit_title,
            fixtures: $matches,
            edit: $edit,
            bulk: $bulk,
            is_finals: $is_finals,
            mode: $mode,
            teams: is_array( $final_teams ) ? $final_teams : array(),
            single_cup_game: $single_cup_game,
            max_fixtures: $max_matches,
            final_key: (string) ( $final_key ?? '' ),
            home_title: $home_title,
            away_title: $away_title,
            match_day: $match_day ? (int) $match_day : null,
        );

        return array(
            'view_model' => $vm,
        );
    }
}
