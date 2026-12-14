<?php
declare( strict_types=1 );
/**
 * Tournament_Fixtures_Admin_Service class
 *
 * @package RacketManager
 * @subpackage Services/Admin/Tournament
 */

namespace Racketmanager\Services\Admin\Tournament;

use Racketmanager\Application\Tournament\Ports\Tournament_Fixtures_Admin_Service_Interface;
use Racketmanager\Domain\Competition\Final_Round_Lookup;
use Racketmanager\Application\Admin\DTO\Tournament\Tournament_Fixtures_Data_DTO;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;

/**
 * Service to prepare data for the Tournament Fixtures admin page.
 */
readonly class Tournament_Fixtures_Admin_Service implements Tournament_Fixtures_Admin_Service_Interface {

    /**
     * Initialises the service with dependencies required to manage tournaments, fixtures, leagues, teams, and league queries.
     *
     * @param Tournament_Service   $tournament_service Service used for tournament operations.
     * @param Fixture_Service      $fixture_service Service used for fixture operations.
     * @param League_Service       $league_service Service used for league operations.
     * @param Team_Service         $team_service Service used for team operations.
     * @param League_Query_Service $league_query_service Service used for league query operations.
     *
     * @return void
     */
    public function __construct(
        private Tournament_Service $tournament_service,
        private Fixture_Service $fixture_service,
        private League_Service $league_service,
        private Team_Service $team_service,
        private League_Query_Service $league_query_service,
    ) {
    }

    /**
     * Prepares fixture data for a tournament and league view.
     *
     * @param int|null    $tournament_id Tournament identifier used to load tournament and season details.
     * @param int|null    $league_id League identifier used to load fixture context.
     * @param string|null $final_key Finals stage key, or null when preparing non-finals fixture data.
     * @param int|null    $fixture_id Fixture identifier used when preparing a single fixture view.
     * @param string      $view Requested fixture view type.
     *
     * @return Tournament_Fixtures_Data_DTO Prepared fixture data transfer object for rendering or editing fixtures.
     * @throws Invalid_Status_Exception When the requested tournament or league is not found.
     */
    public function prepare_fixtures_data( ?int $tournament_id, ?int $league_id, ?string $final_key, ?int $fixture_id, string $view ): Tournament_Fixtures_Data_DTO {
        $tournament = $this->tournament_service->get_tournament( $tournament_id );
        $season     = $tournament->get_season();

        $league = $this->league_service->get_league( $league_id );
        if ( ! $league ) {
            throw new Invalid_Status_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }

        $is_finals = ! empty( $final_key );
        $data      = array(
            'form_title'   => __( 'Fixtures', 'racketmanager' ),
            'submit_title' => __( 'Fixtures', 'racketmanager' ),
            'fixtures'     => array(),
            'teams'        => array(),
            'max_fixtures' => 0,
            'home_title'   => '',
            'away_title'   => '',
            'match_day'    => null,
        );

        if ( 'fixture' === $view ) {
            $data = $this->prepare_fixture_view_data( $league, $final_key, $fixture_id );
        } elseif ( $is_finals ) {
            $data = $this->prepare_finals_view_data( $league, $final_key );
        }

        return new Tournament_Fixtures_Data_DTO(
            league: $league,
            tournament: $tournament,
            competition: $league->event->competition,
            season: strval( $season ),
            form_title: $data['form_title'],
            submit_title: $data['submit_title'],
            fixtures: $data['fixtures'],
            edit: true,
            bulk: false,
            is_finals: $is_finals,
            mode: 'edit',
            teams: $data['teams'],
            single_cup_game: ( 'fixture' === $view ),
            max_fixtures: $data['max_fixtures'],
            final_key: $final_key ?? '',
            home_title: $data['home_title'],
            away_title: $data['away_title'],
            match_day: $data['match_day'],
        );
    }


    /**
     * Prepares view data for editing a single championship fixture.
     *
     * @param object      $league League object containing championship data.
     * @param string|null $final_key Key identifying the championship final.
     * @param int|null    $fixture_id Fixture identifier to retrieve and prepare.
     *
     * @return array Fixture view data including titles, fixture details, match day, team names, and available teams.
     * @throws Invalid_Status_Exception When the requested fixture is not found.
     */
    private function prepare_fixture_view_data( object $league, ?string $final_key, ?int $fixture_id ): array {
        if ( ! $fixture_id ) {
            throw new Invalid_Status_Exception( esc_html__( 'Fixture not found', 'racketmanager' ) );
        }

        $fixture = $this->fixture_service->get_fixture( $fixture_id );
        if ( ! $fixture ) {
            throw new Invalid_Status_Exception( esc_html__( 'Fixture not found', 'racketmanager' ) );
        }

        $final       = $league->championship->get_finals( $final_key );
        $final_teams = $league->championship->get_final_teams( $final['key'] ?? '' );

        $title = __( 'Edit Fixture', 'racketmanager' );

        return array(
            'form_title'   => $title,
            'submit_title' => $title,
            'fixtures'     => array( $fixture ),
            'match_day'    => $fixture->match_day,
            'max_fixtures' => 1,
            'home_title'   => $this->resolve_team_title( $fixture->home_team, $final_teams ),
            'away_title'   => $this->resolve_team_title( $fixture->away_team, $final_teams ),
            'teams'        => $final_teams ?? array(),
        );
    }

    /**
     * Prepares view data for editing fixtures in a finals round.
     *
     * @param object      $league League object containing championship, season, and fixture data.
     * @param string|null $final_key Finals round key used to retrieve round configuration and teams.
     *
     * @return array View data including titles, fixtures, teams, fixture limit, and default match fields.
     */
    private function prepare_finals_view_data( object $league, ?string $final_key ): array {
        $final        = $league->championship->get_finals( $final_key );
        $max_fixtures = intval( $final['num_matches'] ?? 0 );

        /* translators: %s: round name */
        $title = sprintf( __( 'Edit Fixtures - %s', 'racketmanager' ), Final_Round_Lookup::name( $final_key, '__' ) );

        $fixture_args = array(
            'final'   => $final_key,
            'orderby' => array( 'id' => 'ASC' ),
        );

        $has_home_away = ! empty( $league->current_season['home_away'] ) && 'true' === $league->current_season['home_away'];
        if ( 'final' !== $final_key && $has_home_away ) {
            $fixture_args['leg'] = 1;
        }

        return array(
            'form_title'   => $title,
            'submit_title' => $title,
            'fixtures'     => $this->league_query_service->get_matches( $league, $fixture_args ),
            'teams'        => $league->championship->get_final_teams( $final_key ) ?? array(),
            'max_fixtures' => $max_fixtures,
            'home_title'   => '',
            'away_title'   => '',
            'match_day'    => null,
        );
    }

    /**
     * Resolves the title for a team identifier from the team service or provided team list.
     *
     * @param mixed $team_id Team identifier or key used to locate the team.
     * @param array $final_teams Available teams keyed by team identifier.
     *
     * @return string Team title, or an empty string when no matching team is found.
     */
    private function resolve_team_title( mixed $team_id, array $final_teams ): string {
        if ( is_numeric( $team_id ) ) {
            $team = $this->team_service->get_team_by_id( intval( $team_id ) );
            return $team->title ?? '';
        }

        $team = $final_teams[ $team_id ] ?? null;
        return $team ? $team->title : '';
    }
}
