<?php
declare( strict_types=1 );
/**
 * Championship Manager API: Championship_Manager class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Services
 */

namespace Racketmanager\Services;

use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Application\Tournament\Ports\Championship_Manager_Interface;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Fixture\Championship_Tie_Policy;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Teams_Determined_Event;
use Racketmanager\Domain\Result\Result_Factory;

/**
 * Manages championship progression.
 */
final readonly class Championship_Manager implements Championship_Manager_Interface {

    /**
     * Constructor.
     *
     * @param Result_Service                    $result_service Result service.
     * @param Fixture_Repository_Interface      $fixture_repository Fixture repository.
     * @param League_Service                    $league_service League service.
     * @param Event_Repository_Interface        $event_repository Event repository.
     * @param League_Query_Service              $league_query_service League query service.
     * @param Domain_Event_Dispatcher_Interface $event_dispatcher Event dispatcher.
     * @param Clock_Interface                   $clock Clock.
     */
    public function __construct(
        private Result_Service $result_service,
        private Fixture_Repository_Interface $fixture_repository,
        private League_Service $league_service,
        private Event_Repository_Interface $event_repository,
        private League_Query_Service $league_query_service,
        private Domain_Event_Dispatcher_Interface $event_dispatcher,
        private Clock_Interface $clock
    ) {
    }

    /**
     * Update final round results and progress competition if needed.
     *
     * @param Championship $championship championship domain object.
     * @param array        $matches fixtures.
     * @param array        $home_points home points.
     * @param array        $away_points away points.
     * @param array        $custom custom values.
     * @param int          $round round.
     *
     * @throws Database_Operation_Exception When a result cannot be saved.
     * @return int Number of updated fixtures.
     */
    public function update_final_results(
        Championship $championship,
        array $matches,
        array $home_points,
        array $away_points,
        array $custom,
        int $round
    ): int {
        $num_updated = 0;
        $save_error  = null;

        foreach ( $matches as $match_id ) {
            $fixture = $this->fixture_repository->find_by_id( (int) $match_id );
            if ( ! $fixture ) {
                continue;
            }

            $result_data = [
                'home_points' => $home_points[ $match_id ] ?? 0,
                'away_points' => $away_points[ $match_id ] ?? 0,
                'custom'      => $custom[ $match_id ] ?? [],
                'status'      => 0, // Assuming 0 for completed if points are provided.
            ];

            $result = Result_Factory::from_array( $result_data );
            try {
                $this->result_service->apply_to_fixture( $fixture, $result );
                ++$num_updated;
            } catch ( Database_Operation_Exception $e ) {
                $save_error = $e;
                break;
            }
        }

        if ( $round < $championship->num_rounds() && $num_updated > 0 ) {
            $this->proceed( $championship, $round );
        }

        if ( $save_error ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is not HTML output.
            throw new Database_Operation_Exception( $save_error->getMessage(), (int) $save_error->getCode(), $save_error, $num_updated );
        }

        return $num_updated;
    }

    /**
     * Proceed to the next round.
     *
     * @param Championship $championship championship domain object.
     * @param int          $round round number.
     * @param League|null  $league Optional league object to avoid legacy get_league call.
     *
     * @return void
     */
    public function proceed( Championship $championship, int $round, ?League $league = null ): void {
        if ( $round >= $championship->num_rounds() ) {
            return;
        }

        $current   = $championship->final_key_for_round( $round );
        $next      = $championship->final_key_for_round( $round + 1 );
        $legs      = false;
        $prev_home = null;
        $prev_away = null;
        if ( ! $league ) {
            $league = $this->league_service->get_league( $championship->league_id() );
        }

        $matches = $this->fixture_repository->find_by_league_and_final(
            $league->get_id(),
            $league->get_season(),
            $next,
            ! empty( $league->current_season['home_away'] ) && 'final' !== $next ? 1 : null
        );

        foreach ( $matches as $match ) {
            $update = true;
            $home   = explode( '_', (string) ( $match->home_team ?? '' ) );
            $away   = explode( '_', (string) ( $match->away_team ?? '' ) );

            if ( is_array( $home ) && is_array( $away ) ) {
                $winner_col = Championship_Tie_Policy::get_progression_column( $legs, true );
                $loser_col  = Championship_Tie_Policy::get_progression_column( $legs, false );

                if ( isset( $home[1] ) ) {
                    $col  = ( '1' === $home[0] ) ? $winner_col : $loser_col;
                    $home = array(
                        'col'      => $col,
                        'finalkey' => $home[1],
                        'no'       => $home[2],
                    );
                } else {
                    $home['no'] = 0;
                }

                if ( isset( $away[1] ) ) {
                    $col  = ( '1' === $away[0] ) ? $winner_col : $loser_col;
                    $away = array(
                        'col'      => $col,
                        'finalkey' => $away[1],
                        'no'       => $away[2],
                    );
                } else {
                    $away['no'] = 0;
                }

                $prev_match_args = array(
                    'final'   => $current,
                    'limit'   => false,
                    'orderby' => array(
                        'id' => 'ASC',
                    ),
                );

                if ( $legs ) {
                    $prev_match_args['leg'] = 2;
                }

                $prev      = $this->fixture_repository->find_by_league_and_final(
                    $league->get_id(),
                    $league->get_season(),
                    $current,
                    ! empty( $league->current_season['home_away'] ) ? 2 : null
                );
                $home_team = 0;
                $away_team = 0;

                if ( isset( $prev[ $home['no'] - 1 ] ) ) {
                    $prev_home = $prev[ $home['no'] - 1 ];
                    $home_team = $prev_home->{$home['col']};
                }

                if ( isset( $prev[ $away['no'] - 1 ] ) ) {
                    $prev_away = $prev[ $away['no'] - 1 ];
                    $away_team = $prev_away->{$away['col']};
                }

                if ( empty( $home_team ) && empty( $away_team ) ) {
                    $update = false;
                }

                if ( $update ) {
                    $this->set_teams( $match, (string) $home_team, (string) $away_team );

                    if ( ! empty( $league->event->primary_league ) && $league->event->primary_league === $league->id && $round < 3 ) {
                        if ( ! empty( $prev_home ) ) {
                            $this->set_consolation_team( $prev_home, $current, $league );
                        }
                        if ( ! empty( $prev_away ) ) {
                            $this->set_consolation_team( $prev_away, $current, $league );
                        }
                    }

                    if ( 'third' === $next ) {
                        $final_matches = $this->fixture_repository->find_by_league_and_final(
                            $league->get_id(),
                            $league->get_season(),
                            'final'
                        );

                        if ( ! empty( $final_matches[0] ) && ! empty( $prev_home ) && ! empty( $prev_away ) ) {
                            $final_match = $final_matches[0];
                            $this->set_teams( $final_match, (string) $prev_home->loser_id, (string) $prev_away->loser_id );
                        }
                    }
                }
            }
        }
    }

    /**
     * Set teams for a match and linked match.
     *
     * @param object|int      $match   match object or fixture ID.
     * @param string|int|null $home_id home team id.
     * @param string|int|null $away_id away team id.
     *
     * @return void
     */
    public function set_teams( object|int $match, string|int|null $home_id, string|int|null $away_id ): void {
        $fixture_id = is_object( $match ) ? (int) $match->id : (int) $match;
        $fixture    = $this->fixture_repository->find_by_id( $fixture_id );
        if ( ! $fixture ) {
            return;
        }

        if ( null !== $home_id && '' !== (string) $home_id ) {
            $fixture->set_home_team( (string) $home_id );
        }
        if ( null !== $away_id && '' !== (string) $away_id ) {
            $fixture->set_away_team( (string) $away_id );
        }

        $this->fixture_repository->save( $fixture );

        if ( is_numeric( $fixture->get_home_team() ) && is_numeric( $fixture->get_away_team() ) ) {
            $this->event_dispatcher->dispatch( new Fixture_Teams_Determined_Event( (int) $fixture->get_id(), $this->clock->now() ) );
        }

        $linked_fixture_id = $fixture->get_linked_fixture();
        if ( ! empty( $linked_fixture_id ) ) {
            $linked_fixture = $this->fixture_repository->find_by_id( (int) $linked_fixture_id );
            if ( $linked_fixture ) {
                if ( null !== $home_id && '' !== (string) $home_id ) {
                    $linked_fixture->set_home_team( (string) $home_id );
                }
                if ( null !== $away_id && '' !== (string) $away_id ) {
                    $linked_fixture->set_away_team( (string) $away_id );
                }

                $this->fixture_repository->save( $linked_fixture );

                if ( is_numeric( $linked_fixture->get_home_team() ) && is_numeric( $linked_fixture->get_away_team() ) ) {
                    $this->event_dispatcher->dispatch( new Fixture_Teams_Determined_Event( (int) $linked_fixture->get_id(), $this->clock->now() ) );
                }
            }
        }
    }

    /**
     * Set consolation teams.
     *
     * @param object $match source match.
     * @param string $round round name.
     * @param object $league league object.
     *
     * @return void
     */
    private function set_consolation_team( object $match, string $round, object $league ): void {
        if ( empty( $match->loser_id ) ) {
            return;
        }

        if ( $match->is_walkover ) {
            $team_switch = '-1';
        } else {
            $team_switch = $match->loser_id;
            $matches     = $this->fixture_repository->find_by_league_and_team(
                $league->get_id(),
                $league->get_season(),
                (string) $match->loser_id
            );

            if ( 2 === count( $matches ) ) {
                if ( $matches[0]->get_id() === $match->id ) {
                    $first_match = $matches[1];
                } else {
                    $first_match = $matches[0];
                }

                if ( '-1' !== $first_match->get_home_team() && '-1' !== $first_match->get_away_team() && ! $first_match->is_walkover() ) {
                    $team_switch = '-1';
                }
            }
        }

        $team_ref = '2_' . $round . '_' . $match->id;
        $event_id = isset( $league->event->id ) ? (int) $league->event->id : (int) ( method_exists( $league, 'get_event_id' ) ? $league->get_event_id() : 0 );
        $event    = $this->event_repository->find_by_id( $event_id );

        if ( $event ) {
            $event_leagues = $this->event_repository->query_leagues( $event_id, array( 'consolation' => true ) );

            if ( is_array( $event_leagues ) ) {
                foreach ( $event_leagues as $event_league ) {
                    $consolation_league = $this->league_service->get_league( (int) ( $event_league->id ?? $event_league ) );
                    if ( ! $consolation_league ) {
                        continue;
                    }

                    if ( '-1' !== $team_switch ) {
                        $switch_teams = $this->league_query_service->get_league_teams(
                            $consolation_league,
                            array(
                                'team_id'          => $team_switch,
                                'reset_query_args' => true,
                            )
                        );

                        if ( ! $switch_teams ) {
                            $this->league_query_service->add_team( $consolation_league, $team_switch, $consolation_league->current_season['name'] );
                        }
                    }

                    $consolation_teams = $this->league_query_service->get_league_teams(
                        $consolation_league,
                        array(
                            'team_name'        => $team_ref,
                            'reset_query_args' => true,
                        )
                    );

                    if ( $consolation_teams ) {
                        $consolation_team    = $consolation_teams[0];
                        $consolation_matches = $this->fixture_repository->find_by_league_and_team(
                            $consolation_league->get_id(),
                            $league->get_season(),
                            (string) $consolation_team->id
                        );

                        if ( $consolation_matches ) {
                            foreach ( $consolation_matches as $consolation_match ) {
                                if ( $consolation_match->get_home_team() === (string) $consolation_team->id ) {
                                    $this->set_teams( $consolation_match, (string) $team_switch, null );
                                } elseif ( $consolation_match->get_away_team() === (string) $consolation_team->id ) {
                                    $this->set_teams( $consolation_match, null, (string) $team_switch );
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}
