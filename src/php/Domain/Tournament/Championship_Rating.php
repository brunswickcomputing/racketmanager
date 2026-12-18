<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Tournament;

use DateTimeImmutable;
use Racketmanager\Domain\Fixture\Championship_Tie_Policy;

/**
 * Pure domain service for calculating championship match ratings and event points.
 *
 * @package RacketManager
 * @subpackage Domain\Tournament
 */
class Championship_Rating {

    /**
     * Calculate event points multiplier based on age limit.
     *
     * @param mixed $age_limit Age limit definition.
     * @return float Event points multiplier.
     */
    public static function event_points( mixed $age_limit ): float {
        if ( isset( $age_limit ) ) {
            if ( $age_limit >= 30 ) {
                return 0.25;
            }
            if ( 16 === $age_limit ) {
                return 0.4;
            }
            if ( 14 === $age_limit ) {
                return 0.25;
            }
            if ( 12 === $age_limit ) {
                return 0.15;
            }
        }

        return 1.0;
    }

    /**
     * Calculate championship rating for a match and team.
     *
     * @param object            $match   Match object.
     * @param int               $team_id Team identifier.
     * @param DateTimeImmutable $now Current time.
     * @return int Points calculated.
     */
    public static function calculate( object $match, int $team_id, DateTimeImmutable $now ): int {
        $points       = 0;
        $event_points = self::event_points( $match->league->event->age_limit ?? null );

        if ( empty( $match->leg ) || 2 === $match->leg ) {
            $is_two_legged = ! empty( $match->leg );
            $winner_col    = Championship_Tie_Policy::get_progression_column( $is_two_legged, true );
            $loser_col     = Championship_Tie_Policy::get_progression_column( $is_two_legged, false );
            $winner_id     = $match->{$winner_col};
            $loser_id      = $match->{$loser_col};
            $first_round   = $match->league->championship->get_final_keys( 1 );
            switch ( $match->final_round ) {
                case 'final':
                    if ( $winner_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 88;
                        } else {
                            $base_points = 300;
                        }
                    } elseif ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 80;
                        } else {
                            $base_points = 240;
                        }
                    }
                    break;
                case 'semi':
                    if ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 72;
                        } else {
                            $base_points = 180;
                        }
                    }
                    break;
                case 'quarter':
                    if ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 56;
                        } else {
                            $base_points = 120;
                        }
                    }
                    break;
                case 'last-16':
                    if ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 24;
                        } else {
                            $base_points = 88;
                        }
                    }
                    break;
                case 'last-32':
                    if ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 24;
                        } else {
                            $base_points = 72;
                        }
                    }
                    break;
                case 'last-64':
                    if ( $loser_id === $team_id ) {
                        if ( $match->league->championship->is_consolation ) {
                            $base_points = 0;
                        } else {
                            $base_points = 20;
                        }
                    }
                    break;
                default:
                    $base_points = 0;
                    break;
            }
            if ( $first_round === $match->final_round ) {
                $base_points = 0;
            }
            if ( ! empty( $base_points ) ) {
                $last_year    = $now->setTimezone( new \DateTimeZone( 'UTC' ) )->modify( '-1 year' )->format( 'Y-m-d H:i:s' );
                $point_adjust = 1.0;
                if ( $match->date < $last_year ) {
                    $point_adjust = 0.5;
                }
                $points = (int) ceil( $base_points * $event_points * $point_adjust );
            }
        }

        return $points;
    }
}
