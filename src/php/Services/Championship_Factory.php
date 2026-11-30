<?php
/**
 * Championship Factory API: Championship_Factory class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Services
 */

declare( strict_types=1 );

namespace Racketmanager\Services;

use Closure;
use Racketmanager\Domain\Competition\Final_Round_Lookup;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Domain\Tournament\Championship_Settings;
use Racketmanager\Repositories\Interfaces\League_Repository_Interface;
use Racketmanager\Services\Competition\League_Query_Service;

final class Championship_Factory {
    /**
     * @param League_Repository_Interface|null   $league_repository    league repository.
     * @param League_Query_Service|Closure|null $league_query_service league query service, or a lazy resolver
     *                                                                (used by League_Repository to avoid a cycle).
     *                                                                When null (or when the resolver does not yield a
     *                                                                League_Query_Service) the consolation
     *                                                                "outstanding first-round matches" check is
     *                                                                skipped and the draw is sized from the team count.
     */
    public function __construct(
        private ?League_Repository_Interface $league_repository = null,
        private League_Query_Service|Closure|null $league_query_service = null,
    ) {
    }

    /**
     * Resolve the league query service lazily (exactly once) and cache it; null when unavailable.
     */
    private function league_query(): ?League_Query_Service {
        if ( $this->league_query_service instanceof Closure ) {
            $resolved                   = ( $this->league_query_service )();
            $this->league_query_service = $resolved instanceof League_Query_Service ? $resolved : null;
        }
        return $this->league_query_service;
    }

    /**
     * Create a championship domain object from league and settings.
     *
     * @param object $league league object.
     * @param Championship_Settings $settings settings object.
     * @param string|null $requested_final requested final key.
     *
     * @return Championship
     */
    public function create( object $league, Championship_Settings $settings, ?string $requested_final = null ): Championship {
        $league_id       = (int) $league->id;
        $is_consolation  = $this->is_consolation( $league );
        $num_groups      = $settings->num_groups();
        $num_teams       = (int) $league->num_teams_total;

        if ( $settings->has_groups() ) {
            $num_advance           = $settings->num_advance;
            $num_teams_first_round = $num_groups * $num_advance;
            $num_rounds            = (int) log( max( 1, $num_teams_first_round ), 2 );
        } elseif ( $is_consolation ) {
            $progression           = $this->build_consolation_progression( $league, $num_teams );
            $num_teams             = $progression['num_teams'];
            $num_advance           = $progression['num_advance'];
            $num_rounds            = $progression['num_rounds'];
            $num_teams_first_round = $progression['num_teams_first_round'];
        } else {
            $progression           = $this->build_standard_progression( $league, $num_teams );
            $num_advance           = $progression['num_advance'];
            $num_rounds            = $progression['num_rounds'];
            $num_teams_first_round = $progression['num_teams_first_round'];
        }

        $num_seeds           = $this->calculate_num_seeds( (int) $league->num_teams_total, $is_consolation );
        $keys_by_round       = array();
        $finals_by_key       = array();
        $final_teams_by_round = array();

        $round_team_count = 2;
        $round_number     = $num_rounds;

        while ( $round_team_count <= $num_teams_first_round ) {
            $final_key   = Championship::resolve_final_key( $round_team_count );
            $num_matches = (int) ( $round_team_count / 2 );
            $is_final    = 'final' === $final_key;

            $finals_by_key[ $final_key ] = array(
                'key'         => $final_key,
                'is_final'    => $is_final,
                'name'        => Final_Round_Lookup::name( $final_key, '__' ),
                'num_matches' => $num_matches,
                'num_teams'   => $round_team_count,
                'colspan'     => ( $num_teams_first_round / 2 >= 4 ) ? (int) ceil( 4 / $num_matches ) : (int) ceil( ( $num_teams_first_round / 2 ) / $num_matches ),
                'round'       => $round_number,
            );

            $keys_by_round[ $round_number ] = $final_key;

            if ( 2 === $round_team_count && $settings->match_place3 ) {
                $finals_by_key['third'] = array(
                    'key'         => 'third',
                    'name'        => Final_Round_Lookup::name( 'third', '__' ),
                    'num_matches' => $num_matches,
                    'num_teams'   => $round_team_count,
                    'colspan'     => ( $num_teams_first_round / 2 >= 4 ) ? (int) ceil( 4 / $num_matches ) : (int) ceil( ( $num_teams_first_round / 2 ) / $num_matches ),
                    'round'       => $round_number,
                );
            }

            --$round_number;
            $round_team_count = $round_team_count * 2;
        }

        foreach ( $finals_by_key as $key => $data ) {
            $final_teams_by_round[ $key ] = array();

            if ( $data['round'] > 1 ) {
                $previous_final_key = $keys_by_round[ $data['round'] - 1 ] ?? null;
                $previous_final     = null !== $previous_final_key ? ( $finals_by_key[ $previous_final_key ] ?? null ) : null;

                if ( isset( $previous_final['num_matches'] ) ) {
                    for ( $x = 1; $x <= $previous_final['num_matches']; $x++ ) {
                        if ( 'third' === $key ) {
                            /* translators: %1$s: round %2$d: match */
                            $title   = sprintf( __( 'Loser %1$s %2$d', 'racketmanager' ), $previous_final['name'], $x );
                            $team_id = '2_' . $previous_final['key'] . '_' . $x;
                        } else {
                            /* translators: %1$s: round %2$d: match */
                            $title   = sprintf( __( 'Winner %1$s %2$d', 'racketmanager' ), $previous_final['name'], $x );
                            $team_id = '1_' . $previous_final['key'] . '_' . $x;
                        }

                        $final_teams_by_round[ $key ][ $team_id ] = (object) array(
                            'id'    => $team_id,
                            'title' => $title,
                            'home'  => 0,
                        );
                    }
                }
            } elseif ( $settings->has_groups() ) {
                foreach ( $settings->groups as $group ) {
                    for ( $a = 1; $a <= $num_advance; $a++ ) {
                        $team_id = $a . '_' . $group;
                        $final_teams_by_round[ $key ][ $team_id ] = (object) array(
                            'id'    => $team_id,
                            /* translators: %1$d: team rank %2$s: group */
                            'title' => sprintf( __( '%1$d. Group %2$s', 'racketmanager' ), $a, $group ),
                            'home'  => 0,
                        );
                    }
                }
            } else {
                for ( $a = 1; $a <= $num_teams_first_round; $a++ ) {
                    $team_id = $a . '_';
                    $final_teams_by_round[ $key ][ $team_id ] = (object) array(
                        'id'    => $team_id,
                        /* translators: %d: rank number */
                        'title' => sprintf( __( 'Team Rank %d', 'racketmanager' ), $a ),
                        'home'  => 0,
                    );
                }
            }
        }

        return new Championship(
            $league_id,
            $is_consolation,
            $settings,
            $num_advance,
            $num_rounds,
            $num_teams,
            $num_teams_first_round,
            $num_seeds,
            $keys_by_round,
            $finals_by_key,
            $final_teams_by_round,
            $this->determine_current_final( $keys_by_round, $requested_final )
        );
    }

    /**
     * Check if the league is a consolation draw.
     *
     * @param object $league league object.
     *
     * @return bool
     */
    private function is_consolation( object $league ): bool {
        $primary_league = $league->event->primary_league ?? null;
        return ! empty( $primary_league ) && (int) $league->id !== (int) $primary_league;
    }

    /**
     * Build progression data for consolation draw.
     *
     * @param object $league league object.
     * @param int $num_teams number of teams.
     *
     * @return array{num_teams: int, num_advance: int, num_rounds: int, num_teams_first_round: int}
     */
    private function build_consolation_progression( object $league, int $num_teams ): array {
        $primary_league_id = $league->event->primary_league ?? null;
        if ( ! $primary_league_id ) {
            return array(
                'num_teams'             => $num_teams,
                'num_advance'           => $num_teams,
                'num_rounds'            => 0,
                'num_teams_first_round' => $num_teams,
            );
        }

        $primary_league = $this->league_repository?->find_by_id( (int) $primary_league_id );

        if ( ! $primary_league || ! isset( $primary_league->championship ) ) {
            $num_rounds            = (int) ceil( log( max( 1, $num_teams ), 2 ) );
            $num_teams_first_round = (int) pow( 2, $num_rounds );
            return array(
                'num_teams'             => $num_teams,
                'num_advance'           => $num_teams_first_round,
                'num_rounds'            => $num_rounds,
                'num_teams_first_round' => $num_teams_first_round,
            );
        }

        $max_rounds            = $primary_league->championship->num_rounds - 1;
        $max_teams_first_round = (int) pow( 2, $max_rounds );
        $first_round           = $primary_league->championship->get_final_keys( 1 );

        $season_name = is_array( $league->current_season )
            ? ( $league->current_season['name'] ?? null )
            : ( $league->current_season->name ?? null );

        $outstanding_matches = false;
        $query_service       = $this->league_query();
        if ( null !== $query_service ) {
            $outstanding_matches = (bool) $query_service->get_matches(
                $primary_league,
                array(
                    'pending'          => true,
                    'final'            => $first_round,
                    'count'            => true,
                    'season'           => $season_name,
                    'reset_query_args' => true,
                )
            );
        }

        if ( $outstanding_matches || $num_teams > $max_teams_first_round ) {
            $num_teams  = 0;
            $num_rounds = $max_rounds;
        } else {
            $num_rounds = (int) ceil( log( max( 1, $num_teams ), 2 ) );
        }

        $num_teams_first_round = (int) pow( 2, $num_rounds );

        return array(
            'num_teams'             => $num_teams,
            'num_advance'           => $num_teams_first_round,
            'num_rounds'            => $num_rounds,
            'num_teams_first_round' => $num_teams_first_round,
        );
    }

    /**
     * Build progression data for standard draw.
     *
     * @param object $league league object.
     * @param int $num_teams number of teams.
     *
     * @return array{num_teams: int, num_advance: int, num_rounds: int, num_teams_first_round: int}
     */
    private function build_standard_progression( object $league, int $num_teams ): array {
        $num_match_days = is_array( $league->current_season )
            ? ( $league->current_season['num_match_days'] ?? 0 )
            : ( $league->current_season->num_match_days ?? 0 );
        $num_advance = (int) pow( 2, (int) $num_match_days );

        $competition = $league->event->competition ?? null;
        $is_active   = $competition->is_active ?? false;
        $is_complete = $competition->is_complete ?? false;

        if ( $is_active || $is_complete ) {
            $use_teams = true;
        } elseif ( $num_teams > $num_advance ) {
            $use_teams = true;
        } else {
            $use_teams = false;
        }

        if ( $use_teams ) {
            $num_rounds            = (int) ceil( log( max( 1, $num_teams ), 2 ) );
            $num_teams_first_round = (int) pow( 2, $num_rounds );
        } else {
            $num_teams_first_round = $num_advance;
            $num_rounds            = (int) $num_match_days;
        }

        return array(
            'num_teams'             => $num_teams,
            'num_advance'           => $num_advance,
            'num_rounds'            => $num_rounds,
            'num_teams_first_round' => $num_teams_first_round,
        );
    }

    /**
     * Calculate seed count.
     *
     * @param int $num_teams team count.
     * @param bool $is_consolation consolation flag.
     *
     * @return int
     */
    private function calculate_num_seeds( int $num_teams, bool $is_consolation ): int {
        return match ( true ) {
            $is_consolation => 0,
            $num_teams <= 10 => 2,
            $num_teams <= 20 => 4,
            $num_teams <= 40 => 8,
            $num_teams <= 80 => 16,
            $num_teams <= 132 => 32,
            default => 0,
        };
    }

    /**
     * Determine current final from request or default.
     *
     * @param array $keys_by_round keys by round.
     * @param string|null $requested_final requested final key.
     *
     * @return string
     */
    private function determine_current_final( array $keys_by_round, ?string $requested_final = null ): string {
        if ( null !== $requested_final && '' !== $requested_final ) {
            return $requested_final;
        }

        if ( isset( $_GET['final'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return sanitize_text_field( wp_unslash( $_GET['final'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }

        return isset( $keys_by_round[1] ) ? (string) $keys_by_round[1] : '';
    }
}
