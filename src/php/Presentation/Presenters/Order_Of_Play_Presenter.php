<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use DateTimeImmutable;
use Exception;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Presentation\View_Models\Order_Of_Play_Match_View_Model;
use Racketmanager\Presentation\View_Models\Order_Of_Play_View_Model;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use function count;
use function floor;
use function in_array;
use function is_numeric;
use function strcmp;
use function usort;

/**
 * Presents fixture schedules as an order-of-play view model.
 *
 * The presenter reads fixture, league, team, and optional configuration data to
 * normalise court schedules into a time-sorted grid, skipping empty or missing
 * fixtures and preserving pending team placeholders when team IDs are unresolved.
 */
final readonly class Order_Of_Play_Presenter {

    /**
     * Creates an instance with its required fixture, competition, and team dependencies.
     *
     * @param Fixture_Repository_Interface  $fixture_repository Repository used to access fixture data.
     * @param Competition_Service_Interface $competition_service Service used to access competition data.
     * @param Team_Service_Interface        $team_service Service used to access team data.
     * @param Option_Gateway_Interface|null $option_gateway Optional gateway used to access persisted options.
     *
     * @return void
     */
    public function __construct(
        private Fixture_Repository_Interface $fixture_repository,
        private Competition_Service_Interface $competition_service,
        private Team_Service_Interface $team_service,
        private ?Option_Gateway_Interface $option_gateway = null,
    ) {
    }

    /**
     * Builds an order-of-play view model from the configured finals court order.
     *
     * @param array<int, array{court?: string, matches?: array<int, int|string|null>, fixtures?: array<int, int|string|null>}> $finals_order Finals grouped by court with match or fixture identifiers.
     * @param string|null                                                                                                      $time_format Optional PHP date format used to render match times; falls back to the configured time format or `H:i`.
     *
     * @return Order_Of_Play_View_Model View model containing ordered courts, times, column layout data, and match grid data.
     */
    public function present( array $finals_order, ?string $time_format = null ): Order_Of_Play_View_Model {
        $default_time = '99:99:99';
        $format       = $time_format ?? ( $this->option_gateway ? (string) $this->option_gateway->get_option( 'time_format', 'H:i' ) : 'H:i' );

        $match_time_grid = array();
        $times           = array();
        $time_sort_keys  = array();
        $courts          = array();

        foreach ( $finals_order as $final_courts ) {
            $court            = $final_courts['court'] ?? '';
            $courts[ $court ] = array();
            $matches          = $final_courts['matches'] ?? $final_courts['fixtures'] ?? array();
            foreach ( $matches as $match_id ) {
                if ( ! $match_id ) {
                    continue;
                }

                $match = $this->fixture_repository->find_by_id( (int) $match_id );
                if ( ! $match ) {
                    continue;
                }

                $league   = $match->get_league_id() ? $this->competition_service->find_league_by_id( (int) $match->get_league_id() ) : null;
                $home_val = $match->get_home_team();
                $away_val = $match->get_away_team();
                if ( ! empty( $home_val ) ) {
                    $home_dtls = is_numeric( $home_val ) ? $this->team_service->get_team_details( (int) $home_val ) : ( $this->team_service->derive_team_details( $home_val ) );
                } else {
                    $home_dtls = is_numeric( $home_val ) ? $this->team_service->get_team_details( (int) $home_val ) : ( null );
                }
                if ( ! empty( $away_val ) ) {
                    $away_dtls = is_numeric( $away_val ) ? $this->team_service->get_team_details( (int) $away_val ) : ( $this->team_service->derive_team_details( $away_val ) );
                } else {
                    $away_dtls = is_numeric( $away_val ) ? $this->team_service->get_team_details( (int) $away_val ) : ( null );
                }

                $match_time    = '';
                $time_sort_key = $default_time;
                if ( $match->get_date() ) {
                    try {
                        $dt            = new DateTimeImmutable( $match->get_date() );
                        $match_time    = $dt->format( $format );
                        $time_sort_key = $dt->format( 'H:i:s' );
                    } catch ( Exception ) {
                        $dt = null;
                    }
                }

                $is_home_pending = ! is_numeric( $home_val );
                $is_away_pending = ! is_numeric( $away_val );
                $home_title      = $home_dtls ? $home_dtls->team->get_name() : (string) $home_val;
                $away_title      = $away_dtls ? $away_dtls->team->get_name() : (string) $away_val;
                $league_title    = $league ? $league->get_name() : '';

                $final_match = new Order_Of_Play_Match_View_Model(
                    id: (int) $match_id,
                    league_name: $league_title,
                    home_match_title: $home_title,
                    away_match_title: $away_title,
                    is_home_pending: $is_home_pending,
                    is_away_pending: $is_away_pending,
                    time: $match_time,
                    location: $match->get_location() ?? '',
                    winner: $match->get_winner_id(),
                    home_team: $home_val,
                    away_team: $away_val,
                );

                $time = $match_time;
                if ( ! in_array( $time, $times, true ) ) {
                    $times[] = $time;
                }
                if ( ! isset( $time_sort_keys[ $time ] ) || strcmp( $time_sort_key, $time_sort_keys[ $time ] ) < 0 ) {
                    $time_sort_keys[ $time ] = $time_sort_key;
                }
                $match_time_grid[ $time ][ $court ] = $final_match;
                $courts[ $court ][ $time ][]        = $final_match;
            }
        }

        usort(
            $times,
            static function ( string $first, string $second ) use ( $default_time, $time_sort_keys ): int {
                $sort_order = strcmp( $time_sort_keys[ $first ] ?? $default_time, $time_sort_keys[ $second ] ?? $default_time );
                return 0 !== $sort_order ? $sort_order : strcmp( $first, $second );
            }
        );
        foreach ( $times as $time ) {
            foreach ( $courts as $court => $court_matches ) {
                if ( ! isset( $court_matches[ $time ] ) ) {
                    $courts[ $court ][ $time ] = array();
                }
            }
        }
        foreach ( $courts as $court => $court_matches ) {
            $ordered_court_matches = array();
            foreach ( $times as $time ) {
                $ordered_court_matches[ $time ] = $court_matches[ $time ] ?? array();
            }
            $courts[ $court ] = $ordered_court_matches;
        }

        $num_courts  = count( $courts );
        $col_width   = $num_courts > 0 ? (int) floor( 12 / $num_courts ) : 12;
        $is_expanded = ( 2 === $col_width );

        return new Order_Of_Play_View_Model(
            courts: $courts,
            times: $times,
            col_width: $col_width,
            is_expanded: $is_expanded,
            match_time: $match_time_grid,
        );
    }
}
