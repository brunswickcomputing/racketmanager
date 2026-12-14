<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Notification\Queries;

use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Fixture\DTO\Fixture_Presentation_Row;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Application\Notification\DTO\Notification_Fixture_Data;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\DTO\Export\Export_Criteria;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;

/**
 * Assembles the notification read model of a fixture.
 */
final readonly class Get_Notification_Fixture_Data_Handler {
    /**
     * @param Team_Repository_Interface            $team_repository       Team repository.
     * @param Club_Repository_Interface            $club_repository       Club repository.
     * @param Tournament_Repository_Interface      $tournament_repository Tournament repository.
     * @param Fixture_Repository_Interface         $fixture_repository    Fixture repository.
     * @param Get_Fixture_Presentation_Row_Handler $fixture_row_handler   Fixture row query handler.
     * @param Team_Service_Interface               $team_service          Team details lookup.
     * @param League_Query_Service_Interface       $league_query_service  League status lookup.
     */
    public function __construct(
        private Team_Repository_Interface $team_repository,
        private Club_Repository_Interface $club_repository,
        private Tournament_Repository_Interface $tournament_repository,
        private Fixture_Repository_Interface $fixture_repository,
        private Get_Fixture_Presentation_Row_Handler $fixture_row_handler,
        private Team_Service_Interface $team_service,
        private League_Query_Service_Interface $league_query_service
    ) {
    }

    /**
     * Build the read model. Rubbers stay on the presentation row; the fixture is not mutated.
     *
     * @param Fixture         $fixture           Fixture.
     * @param int|string|null $tournament_id     Tournament id (or search value); null when not needed.
     * @param string          $tournament_search Tournament search field.
     * @param bool            $for_match_notification Whether the match notification needs withdrawn flags and tournament placeholder titles.
     */
    public function handle( Fixture $fixture, int|string|null $tournament_id = null, string $tournament_search = 'id', bool $for_match_notification = false ): Notification_Fixture_Data {
        $presentation_row = $this->fixture_row_handler->handle( $fixture );
        if ( $for_match_notification ) {
            $this->apply_withdrawn_status( $presentation_row, $fixture );
        }

        $home_id = (int) $fixture->get_home_team();
        $away_id = (int) $fixture->get_away_team();
        $home    = $home_id > 0 ? $this->team_repository->find_by_id( $home_id ) : null;
        $away    = $away_id > 0 ? $this->team_repository->find_by_id( $away_id ) : null;

        $tournament = $tournament_id ? $this->tournament_repository->find_by_id( $tournament_id, $tournament_search ) : null;

        $league_fixtures          = array();
        $placeholder_team_details = array();
        if ( $for_match_notification && Competition_Type::is_tournament_competition( $presentation_row->competition ) && 'final' === $fixture->get_final() && ! empty( $this->placeholder_rounds( $fixture ) ) && $fixture->get_league_id() ) {
            $league_fixtures          = $this->fixture_repository->find_by_criteria(
                new Export_Criteria(
                    array(
                        'league_id' => (int) $fixture->get_league_id(),
                        'season'    => (string) $fixture->get_season(),
                    )
                )
            );
            $placeholder_team_details = $this->placeholder_team_details(
                $league_fixtures,
                $presentation_row->league,
                (string) $fixture->get_season(),
                $this->placeholder_rounds( $fixture )
            );
        }

        return new Notification_Fixture_Data(
            $presentation_row,
            $home,
            $away,
            $this->club_shortcode( $home ),
            $this->club_shortcode( $away ),
            $tournament,
            $league_fixtures,
            $placeholder_team_details
        );
    }

    /**
     * Round parts of non-numeric placeholder references (<group>_<round>).
     *
     * @param Fixture $fixture Fixture.
     * @return string[]
     */
    private function placeholder_rounds( Fixture $fixture ): array {
        $rounds = array();
        foreach ( array( $fixture->get_home_team(), $fixture->get_away_team() ) as $ref ) {
            if ( empty( $ref ) || is_numeric( $ref ) ) {
                continue;
            }
            $round = explode( '_', (string) $ref )[1] ?? null;
            if ( ! empty( $round ) ) {
                $rounds[] = $round;
            }
        }

        return array_values( array_unique( $rounds ) );
    }

    /**
     * Set withdrawn flags on the row's team details using the fixture season.
     *
     * @param Fixture_Presentation_Row $row     Presentation row.
     * @param Fixture                  $fixture Fixture.
     */
    private function apply_withdrawn_status( Fixture_Presentation_Row $row, Fixture $fixture ): void {
        $season = (string) $fixture->get_season();
        $this->mark_withdrawn( $row->home_team_details, $fixture->get_home_team(), $row->league, $season );
        $this->mark_withdrawn( $row->away_team_details, $fixture->get_away_team(), $row->league, $season );
    }

    /**
     * Team details for previous-fixture placeholder titles.
     *
     * @param Fixture[]   $league_fixtures League-season fixtures.
     * @param object|null $league League used for withdrawn status.
     * @param string      $season Fixture season.
     * @param string[]    $rounds Placeholder rounds needed.
     * @return array<string, Team_Details_DTO|null>
     */
    private function placeholder_team_details( array $league_fixtures, ?object $league, string $season, array $rounds ): array {
        $details = array();
        $matched = array();
        foreach ( $rounds as $round ) {
            foreach ( $league_fixtures as $candidate ) {
                if ( $candidate->get_final() === $round ) {
                    $matched[] = $candidate;
                    break;
                }
            }
        }
        foreach ( $matched as $league_fixture ) {
            foreach ( array( $league_fixture->get_home_team(), $league_fixture->get_away_team() ) as $team_ref ) {
                $key = (string) $team_ref;
                if ( '' === $key || array_key_exists( $key, $details ) ) {
                    continue;
                }
                $details[ $key ] = $this->team_details_for_ref( $team_ref );
                $this->mark_withdrawn( $details[ $key ], $team_ref, $league, $season );
            }
        }

        return $details;
    }

    /**
     * Resolve team details for a numeric id or placeholder reference.
     *
     * @param mixed $team_ref Team reference.
     */
    private function team_details_for_ref( mixed $team_ref ): ?Team_Details_DTO {
        if ( is_numeric( $team_ref ) ) {
            return $this->team_service->get_team_details( (int) $team_ref );
        }
        if ( ! empty( $team_ref ) ) {
            return $this->team_service->derive_team_details( (string) $team_ref );
        }

        return null;
    }

    /**
     * Mark a team as withdrawn when the league status is W.
     *
     * @param Team_Details_DTO|null $details  Team details.
     * @param mixed                 $team_ref Team reference.
     * @param object|null           $league   League.
     * @param string                $season   Season.
     */
    private function mark_withdrawn( ?Team_Details_DTO $details, mixed $team_ref, ?object $league, string $season ): void {
        if ( ! $details || ! $league || ! is_numeric( $team_ref ) ) {
            return;
        }

        $details->is_withdrawn = ( 'W' === $this->league_query_service->get_status( $league, (int) $team_ref, $season ) );
    }

    /**
     * Club shortcode of a team.
     *
     * @param Team|null $team Team.
     */
    private function club_shortcode( ?Team $team ): ?string {
        if ( $team && $team->club_id ) {
            $club = $this->club_repository->find_by_id( (int) $team->club_id );
            if ( $club && ! empty( $club->shortcode ) ) {
                return $club->shortcode;
            }
        }

        return null;
    }
}
