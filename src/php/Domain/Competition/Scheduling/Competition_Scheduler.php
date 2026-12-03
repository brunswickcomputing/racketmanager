<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

use Closure;
use DateTimeImmutable;
use Exception;

/**
 * Conflict-minimising league scheduler (port of the 9.7.0 Admin_Competition_Scheduler).
 *
 * Algorithm:
 *  1. Map teams to physical court resources: teams of a club sharing a slot are
 *     interleaved by event and paired two per court (`{club}_{slot}_C{n}`).
 *  2. Rank divisions by aggregate club demand.
 *  3. Retry loop over random seedings. Teams sharing a court get complementary seeds
 *     `x` and `x + n/2` so they are never both at home in the same week; same-club teams
 *     in one division (derbies) are seeded to meet in week 1; remaining seeds are random.
 *     A circle-rotation round-robin is played out from the seeds; the schedule with the
 *     fewest same-court-same-week conflicts is kept, stopping early at zero conflicts,
 *     on `max_retries` or on `timeout`.
 *  4. Byes in under-populated divisions are replaced by extra matches within the
 *     same division (max three meetings per pair, at most two at home for either side).
 *  5. Teams with more home matches than `teams - 1` raise an equity alert.
 *
 * Pure: no WordPress, database or global state. Randomness and the clock are injectable
 * so results can be made deterministic in tests.
 */
final class Competition_Scheduler {
    public const int DEFAULT_MAX_RETRIES = 375550;
    public const float DEFAULT_TIMEOUT   = 60.0;

    private const array DAY_OFFSETS = [
        'Monday'    => 0,
        'Tuesday'   => 1,
        'Wednesday' => 2,
        'Thursday'  => 3,
        'Friday'    => 4,
        'Saturday'  => 5,
        'Sunday'    => 6,
    ];

    private Closure $shuffle_fn;
    private Closure $rand_bool;
    private Closure $clock;

    private int $teams_per_division = 0;
    private int $total_weeks        = 0;
    /** @var string[] */
    private array $match_dates = [];
    /** @var array<int, array<int, string>> league_id => [team_id => resource_id] */
    private array $team_resources = [];
    /** @var array<string, array<int, array{id: int, name: string, division: string, league: string, league_id: int}>> */
    private array $resource_pairings = [];

    /**
     * @param int          $max_retries Maximum number of seeding attempts.
     * @param float        $timeout     Wall-clock budget in seconds for the retry loop.
     * @param Closure|null $shuffle     `fn( array &$items ): void` – defaults to shuffle().
     * @param Closure|null $rand_bool   `fn(): bool` – defaults to random_int( 0, 1 ).
     * @param Closure|null $clock       `fn(): float` – defaults to microtime( true ).
     */
    public function __construct(
        private readonly int $max_retries = self::DEFAULT_MAX_RETRIES,
        private readonly float $timeout = self::DEFAULT_TIMEOUT,
        ?Closure $shuffle = null,
        ?Closure $rand_bool = null,
        ?Closure $clock = null,
    ) {
        $this->shuffle_fn = $shuffle ?? static function ( array &$items ): void {
            shuffle( $items );
        };
        $this->rand_bool  = $rand_bool ?? static fn(): bool => 1 === random_int( 0, 1 );
        $this->clock      = $clock ?? static fn(): float => microtime( true );
    }

    /**
     * Builds a season schedule for the requested divisions, teams, dates, and resource constraints.
     *
     * Attempts multiple seed assignments to generate round-robin fixtures, reduce shared-court conflicts,
     * track home counts, preserve the best attempt, sort the resulting schedule, and add replacement
     * matches for byes where applicable.
     *
     * @param Schedule_Request_DTO $request Scheduling input containing divisions, teams per division, match dates, and week configuration.
     *
     * @return Schedule_Result_DTO Scheduling result containing the generated schedule, retry information, validity status, and related metadata.
     */
    public function schedule( Schedule_Request_DTO $request ): Schedule_Result_DTO {
        $start_time               = ( $this->clock )();
        $this->teams_per_division = $request->teams_per_division;
        $this->match_dates        = array_values( $request->match_dates );
        $this->total_weeks        = $request->total_weeks();
        $this->team_resources     = [];
        $this->resource_pairings  = [];

        /** @var array<int, Schedule_Division_DTO> $divisions */
        $divisions = [];
        foreach ( $request->divisions as $division ) {
            $divisions[ $division->league_id ] = $division;
        }

        if ( empty( $divisions ) ) {
            return new Schedule_Result_DTO(
                retry: 0,
                is_valid: true,
                total_weeks: $this->total_weeks,
            );
        }

        // Early validation: detect duplicate team IDs within any division/league.
        foreach ( $divisions as $league_id => $division ) {
            $seen_team_ids = [];
            foreach ( $division->teams as $team ) {
                $tid = $team->id;
                if ( isset( $seen_team_ids[ $tid ] ) ) {
                    return new Schedule_Result_DTO(
                        retry: 0,
                        is_valid: false,
                        total_weeks: $this->total_weeks,
                        alerts: [
                            [
                                'type'      => 'duplicate_team',
                                'team_id'   => $tid,
                                'division'  => $division->league_name,
                                'league'    => $division->league_name,
                                'message'   => "League '{$division->league_name}' contains duplicate team ID '{$tid}'",
                            ],
                        ],
                    );
                }
                $seen_team_ids[ $tid ] = true;
            }
        }

        // 1. Global resource mapping.
        $this->map_physical_courts( $divisions );
        $ranked_divisions = $this->rank_divisions( $divisions );
        $rotation         = $this->get_circle_rotation( $this->teams_per_division );
        $half_weeks       = $this->teams_per_division - 1;
        $n                = $this->teams_per_division;
        $half             = intdiv( $n, 2 );

        $best_schedule    = $this->empty_schedule( $divisions );
        $best_home_counts = $this->zero_home_counts( $divisions );
        $best_conflicts   = null;
        $best_valid       = false;
        $alerts           = [];

        // 2. Retry loop for seed assignment.
        for ( $retry = 0; $retry < $this->max_retries; $retry++ ) {
            $division_seeds            = [];
            $court_usage               = [];
            $current_retry_home_counts = $this->zero_home_counts( $divisions );
            $current_schedule          = $this->empty_schedule( $divisions );

            // 2.0 Shuffle resource pairings to change allocation order on each retry.
            $res_keys = array_keys( $this->resource_pairings );
            $this->shuffle( $res_keys );

            // 2.1 Initial seeding for shared resources: complementary seeds x and x + n/2.
            foreach ( $res_keys as $res_id ) {
                $teams = $this->resource_pairings[ $res_id ];
                if ( count( $teams ) < 2 ) {
                    continue;
                }
                if ( ( $this->rand_bool )() ) {
                    $t1_info = $teams[0];
                    $t2_info = $teams[1];
                } else {
                    $t1_info = $teams[1];
                    $t2_info = $teams[0];
                }

                $t1_id = $t1_info['id'];
                $t2_id = $t2_info['id'];
                $l1_id = $t1_info['league_id'];
                $l2_id = $t2_info['league_id'];

                // Ensure teams aren't already seeded in their respective leagues.
                $already_seeded_t1 = in_array( $t1_id, array_map( static fn( Schedule_Team_DTO $t ): int => $t->id, $division_seeds[ $l1_id ] ?? [] ), true );
                $already_seeded_t2 = in_array( $t2_id, array_map( static fn( Schedule_Team_DTO $t ): int => $t->id, $division_seeds[ $l2_id ] ?? [] ), true );
                if ( $already_seeded_t1 || $already_seeded_t2 ) {
                    continue;
                }

                $team1 = $divisions[ $l1_id ]->find_team( $t1_id );
                $team2 = $divisions[ $l2_id ]->find_team( $t2_id );
                if ( null === $team1 || null === $team2 ) {
                    continue;
                }

                $seeds_to_try = $half > 0 ? range( 1, $half ) : [];
                $this->shuffle( $seeds_to_try );
                foreach ( $seeds_to_try as $x ) {
                    $seed_t1 = $x;
                    $seed_t2 = $x + $half;
                    if ( ! isset( $division_seeds[ $l1_id ][ $seed_t1 ] ) && ! isset( $division_seeds[ $l2_id ][ $seed_t2 ] ) ) {
                        $division_seeds[ $l1_id ][ $seed_t1 ] = $team1;
                        $division_seeds[ $l2_id ][ $seed_t2 ] = $team2;
                        break;
                    }
                }
            }

            // 2.2 Finalise remaining seeds for each division (derbies first, then random).
            $failed_to_seed = false;
            $div_ids        = array_keys( $ranked_divisions );
            $this->shuffle( $div_ids );
            foreach ( $div_ids as $div_id ) {
                $division                  = $ranked_divisions[ $div_id ];
                $division_seeds[ $div_id ] = $this->finalize_seeds( $division->teams, $n, $division_seeds[ $div_id ] ?? [] );
                if ( count( $division_seeds[ $div_id ] ) < count( $division->teams ) ) {
                    $failed_to_seed = true;
                    break;
                }
            }
            if ( $failed_to_seed ) {
                if ( $this->timed_out( $start_time ) ) {
                    break;
                }
                continue;
            }

            // 3. Generate the schedule from the seeds.
            $conflicts = [];
            for ( $week = 1; $week <= $this->total_weeks; $week++ ) {
                $week_in_rotation = ( $week - 1 ) % $half_weeks;
                $is_second_half   = $week > $half_weeks;
                foreach ( $divisions as $div_id => $division ) {
                    $seeds = $division_seeds[ $div_id ] ?? [];
                    if ( empty( $seeds ) ) {
                        continue;
                    }
                    foreach ( $rotation[ $week_in_rotation ] as $pair ) {
                        [ $p1, $p2 ] = $pair;
                        if ( $is_second_half ) {
                            [ $p1, $p2 ] = [ $p2, $p1 ];
                        }
                        $t1 = $seeds[ $p1 ] ?? null;
                        $t2 = $seeds[ $p2 ] ?? null;
                        if ( null === $t1 || null === $t2 ) {
                            $real = $t1 ?? $t2;
                            if ( null !== $real ) {
                                $current_schedule[ $div_id ]['weeks'][ $week ][] = Scheduled_Match_DTO::bye( $real, $this->match_dates[ $week - 1 ] ?? null );
                            }
                            continue;
                        }

                        // Home/away is deterministic from the seeds.
                        $home = $t1;
                        $away = $t2;
                        $res  = $this->team_resources[ $div_id ][ $home->id ] ?? 'N/A';
                        if ( isset( $court_usage[ $res ][ $week ] ) ) {
                            $prev        = $court_usage[ $res ][ $week ];
                            $conflicts[] = [
                                'week'        => $week,
                                'division'    => $division->league_name,
                                'court'       => $res,
                                'home'        => $home->name,
                                'with'        => $prev['name'],
                                'league'      => $division->league_name,
                                'with_league' => $prev['league'],
                            ];
                        } else {
                            $court_usage[ $res ][ $week ] = [
                                'name'   => $home->name,
                                'league' => $division->league_name,
                            ];
                        }
                        $current_retry_home_counts[ $div_id ][ $home->id ] = ( $current_retry_home_counts[ $div_id ][ $home->id ] ?? 0 ) + 1;
                        $current_schedule[ $div_id ]['weeks'][ $week ][]   = Scheduled_Match_DTO::fixture(
                            $home,
                            $away,
                            $this->match_date_for( $home, $week ),
                            $res,
                        );
                    }
                }
            }

            // 4. Keep the best schedule so far (fewest conflicts; ties go to the latest attempt).
            if ( empty( $conflicts ) ) {
                $best_schedule    = $current_schedule;
                $best_conflicts   = [];
                $best_home_counts = $current_retry_home_counts;
                $best_valid       = true;
                break;
            }
            if ( null === $best_conflicts || count( $conflicts ) <= count( $best_conflicts ) ) {
                $best_schedule    = $current_schedule;
                $best_conflicts   = $conflicts;
                $best_home_counts = $current_retry_home_counts;
            }
            if ( $this->timed_out( $start_time ) ) {
                break;
            }
        }

        $best_conflicts ??= [];
        $this->sort_schedule( $best_schedule );

        // 5. Bye-replacement matches for under-populated divisions.
        $this->add_bye_replacement_matches( $divisions, $best_schedule, $best_home_counts );

        // 6. Equity compromise detection.
        foreach ( $divisions as $div_id => $division ) {
            $max_allowed_home = count( $division->teams ) - 1;
            foreach ( $division->teams as $team ) {
                $count = $best_home_counts[ $div_id ][ $team->id ] ?? 0;
                if ( $count > $max_allowed_home ) {
                    $alerts[] = [
                        'type'      => 'equity_compromise',
                        'team_name' => $team->name,
                        'division'  => $division->league_name,
                        'league'    => $division->league_name,
                        'count'     => $count,
                        'ideal'     => $this->total_weeks / 2,
                    ];
                }
            }
        }

        return new Schedule_Result_DTO(
            retry: $retry + 1,
            is_valid: $best_valid,
            total_weeks: $this->total_weeks,
            schedule: $best_schedule,
            conflicts: $best_conflicts,
            alerts: $alerts,
            resource_pairings: $this->resource_pairings,
        );
    }

    /**
     * Generate round-robin fixture rotations using the circle method.
     *
     * @param int $n Number of teams or positions to schedule; odd values are rounded up to include a bye.
     *
     * @return array List of rounds, each containing home/away fixture pairs.
     */
    public function get_circle_rotation( int $n ): array {
        if ( 0 !== $n % 2 ) {
            ++$n;
        }
        if ( $n < 2 ) {
            return [];
        }
        $teams_range = range( 1, $n );
        $half        = intdiv( $n, 2 );
        $indexes     = $teams_range;
        $rounds      = [];

        for ( $round_num = 1; $round_num < $n; $round_num++ ) {
            $fixtures = [];
            $start    = 0;

            // In even rounds the highest index is home.
            if ( 0 === $round_num % 2 ) {
                $home       = $teams_range[ $indexes[ $n - 1 ] - 1 ];
                $away       = $teams_range[ $indexes[0] - 1 ];
                $fixtures[] = [ $home, $away ];
                ++$start;
            }
            for ( $i = $start; $i < $half; $i++ ) {
                $home       = $teams_range[ $indexes[ $i ] - 1 ];
                $away       = $teams_range[ $indexes[ $n - 1 - $i ] - 1 ];
                $fixtures[] = [ $home, $away ];
            }
            $rounds[] = $fixtures;

            // Rotate: keep the constant (last) index, move the first half to the end.
            $constant   = array_splice( $indexes, $n - 1, 1 )[0];
            $first_half = array_splice( $indexes, 0, $half );
            $indexes    = array_merge( $indexes, $first_half );
            $indexes[]  = $constant;
        }

        return $rounds;
    }

    /**
     * Maps division teams to shared physical court resources by grouping teams by club and slot, interleaving teams across events, and pairing them onto courts.
     *
     * @param array $divisions Division objects containing teams to be assigned to physical court resources.
     *
     * @return void
     */
    private function map_physical_courts( array $divisions ): void {
        $grouped_teams = [];
        foreach ( $divisions as $league_id => $division ) {
            foreach ( $division->teams as $team ) {
                $key                     = $team->club_id . '_' . $team->slot();
                $grouped_teams[ $key ][] = [
                    'team'        => $team,
                    'league_id'   => $league_id,
                    'league_name' => $division->league_name,
                ];
            }
        }

        foreach ( $grouped_teams as $key => $entries ) {
            // Interleave events so that e.g. men's and ladies' teams pair across events:
            // E1, E1, E2, E2 -> E1, E2, E1, E2 -> courts (E1, E2), (E1, E2).
            $by_event = [];
            foreach ( $entries as $entry ) {
                $by_event[ $entry['team']->event_id ][] = $entry;
            }
            $interleaved = [];
            $max_count   = max( array_map( 'count', $by_event ) );
            for ( $i = 0; $i < $max_count; $i++ ) {
                foreach ( $by_event as $event_teams ) {
                    if ( isset( $event_teams[ $i ] ) ) {
                        $interleaved[] = $event_teams[ $i ];
                    }
                }
            }

            foreach ( $interleaved as $idx => $entry ) {
                $team                                                       = $entry['team'];
                $res                                                        = $key . '_C' . intdiv( $idx, 2 );
                $this->team_resources[ $entry['league_id'] ][ $team->id ]   = $res;
                $this->resource_pairings[ $res ][]                          = [
                    'id'        => $team->id,
                    'name'      => $team->name,
                    'division'  => $entry['league_name'],
                    'league'    => $entry['league_name'],
                    'league_id' => $entry['league_id'],
                ];
            }
        }
    }

    /**
     * Rank divisions by aggregate club demand, highest demand first.
     *
     * @param array $divisions Divisions keyed by division identifier.
     *
     * @return array Divisions reordered by descending aggregate club demand.
     */
    private function rank_divisions( array $divisions ): array {
        $club_demand = [];
        foreach ( $divisions as $division ) {
            foreach ( $division->teams as $team ) {
                $club_demand[ $team->club_id ] = ( $club_demand[ $team->club_id ] ?? 0 ) + 1;
            }
        }
        $scores = [];
        foreach ( $divisions as $id => $division ) {
            $score = 0;
            foreach ( $division->teams as $team ) {
                $score += $club_demand[ $team->club_id ];
            }
            $scores[ $id ] = $score;
        }
        arsort( $scores );
        $ordered = [];
        foreach ( array_keys( $scores ) as $id ) {
            $ordered[ $id ] = $divisions[ $id ];
        }
        return $ordered;
    }

    /**
     * Completes the seed assignment for a division, preserving existing seeds and
     * placing two-team club derbies into week-one opponent slots where possible.
     *
     * @param array $teams Teams to seed.
     * @param int   $n Number of seed positions used by the rotation.
     * @param array $existing_seeds Pre-assigned seeds keyed by seed number.
     *
     * @return array Completed seeds keyed by seed number, or an empty array if a valid assignment cannot be made.
     */
    private function finalize_seeds( array $teams, int $n, array $existing_seeds = [] ): array {
        $seeds        = $existing_seeds;
        $club_counts  = array_count_values( array_map( static fn( Schedule_Team_DTO $t ): int => $t->club_id, $teams ) );
        $assigned_ids = [];
        foreach ( $seeds as $t ) {
            $assigned_ids[ $t->id ] = true;
        }

        // 1. Derbies (exactly two teams of one club in the division).
        $derby_club_ids = array_keys( $club_counts, 2, true );
        if ( ! empty( $derby_club_ids ) ) {
            $this->shuffle( $derby_club_ids );
            foreach ( $derby_club_ids as $derby_club_id ) {
                $derby_teams = array_values( array_filter( $teams, static fn( Schedule_Team_DTO $t ): bool => $t->club_id === $derby_club_id ) );
                $this->shuffle( $derby_teams );

                $d1_seed = null;
                $d2_seed = null;
                foreach ( $seeds as $seed => $t ) {
                    if ( $t->id === $derby_teams[0]->id ) {
                        $d1_seed = $seed;
                    }
                    if ( $t->id === $derby_teams[1]->id ) {
                        $d2_seed = $seed;
                    }
                }

                if ( null === $d1_seed && null === $d2_seed ) {
                    // Preferred week 1 pairing: seeds (1, n).
                    if ( ! isset( $seeds[1] ) && ! isset( $seeds[ $n ] ) ) {
                        $seeds[1]                            = $derby_teams[0];
                        $seeds[ $n ]                         = $derby_teams[1];
                        $assigned_ids[ $derby_teams[0]->id ] = true;
                        $assigned_ids[ $derby_teams[1]->id ] = true;
                    } else {
                        // Otherwise any free pair that meets in week 1.
                        $found_any   = false;
                        $week1_pairs = $this->get_circle_rotation( $n )[0] ?? [];
                        $this->shuffle( $week1_pairs );
                        foreach ( $week1_pairs as $pair ) {
                            if ( ! isset( $seeds[ $pair[0] ] ) && ! isset( $seeds[ $pair[1] ] ) ) {
                                $seeds[ $pair[0] ]                   = $derby_teams[0];
                                $seeds[ $pair[1] ]                   = $derby_teams[1];
                                $assigned_ids[ $derby_teams[0]->id ] = true;
                                $assigned_ids[ $derby_teams[1]->id ] = true;
                                $found_any                           = true;
                                break;
                            }
                        }
                        if ( ! $found_any ) {
                            return [];
                        }
                    }
                } elseif ( null !== $d1_seed && null === $d2_seed ) {
                    // Only one is seeded: the other must be its week 1 opponent.
                    $target = $this->get_week1_opponent( $d1_seed, $n );
                    if ( null !== $target && ! isset( $seeds[ $target ] ) ) {
                        $seeds[ $target ]                    = $derby_teams[1];
                        $assigned_ids[ $derby_teams[1]->id ] = true;
                    } else {
                        return [];
                    }
                } elseif ( null === $d1_seed && null !== $d2_seed ) {
                    $target = $this->get_week1_opponent( $d2_seed, $n );
                    if ( null !== $target && ! isset( $seeds[ $target ] ) ) {
                        $seeds[ $target ]                    = $derby_teams[0];
                        $assigned_ids[ $derby_teams[0]->id ] = true;
                    } else {
                        return [];
                    }
                }
            }
        }

        // 2. Remaining seeds at random.
        $unassigned_teams = [];
        foreach ( $teams as $t ) {
            if ( ! isset( $assigned_ids[ $t->id ] ) ) {
                $unassigned_teams[] = $t;
            }
        }
        $this->shuffle( $unassigned_teams );

        $available_seeds = [];
        $team_count      = count( $teams );
        for ( $i = 1; $i <= $team_count; $i++ ) {
            if ( ! isset( $seeds[ $i ] ) ) {
                $available_seeds[] = $i;
            }
        }
        if ( count( $unassigned_teams ) > count( $available_seeds ) ) {
            return [];
        }
        foreach ( $unassigned_teams as $idx => $team ) {
            $seeds[ $available_seeds[ $idx ] ] = $team;
        }

        return $seeds;
    }

    /**
     * Get the Week 1 opponent for a seed in a circle-rotation schedule.
     *
     * @param int $seed Seed number to look up.
     * @param int $n Total number of seeds in the rotation.
     *
     * @return int|null Opponent seed for Week 1, or null if no opponent is found.
     */
    private function get_week1_opponent( int $seed, int $n ): ?int {
        $week1 = $this->get_circle_rotation( $n )[0] ?? [];
        foreach ( $week1 as $pair ) {
            if ( $pair[0] === $seed ) {
                return $pair[1];
            }
            if ( $pair[1] === $seed ) {
                return $pair[0];
            }
        }
        return null;
    }

    /**
     * Replaces compatible bye entries in under-populated divisions with additional intra-division matches.
     *
     * Adds extra fixtures between teams that would otherwise have byes in the same week, while respecting
     * existing weekly participation, pair meeting limits, and home-game limits for repeated matchups.
     * Updates the selected schedule and home counts in place, removes the replaced away bye entries, and
     * re-sorts the schedule after processing.
     *
     * @param array $divisions Division data keyed by division ID.
     * @param array $best_schedule Schedule data modified in place.
     * @param array $best_home_counts Home match counts modified in place (scoped by division ID).
     *
     * @return void
     */
    private function add_bye_replacement_matches( array $divisions, array &$best_schedule, array &$best_home_counts ): void {
        // Meetings between pairs scoped by division: [div_id]["lowId_highId" => [ id => home count ]].
        $meeting_counts = [];
        foreach ( $best_schedule as $meeting_div_id => $div_data ) {
            foreach ( $div_data['weeks'] as $matches ) {
                foreach ( $matches as $match ) {
                    /** @var Scheduled_Match_DTO $match */
                    if ( $match->is_bye || null === $match->home_id || null === $match->away_id ) {
                        continue;
                    }
                    $key = $this->meeting_key( $match->home_id, $match->away_id );
                    if ( ! isset( $meeting_counts[ $meeting_div_id ][ $key ] ) ) {
                        $meeting_counts[ $meeting_div_id ][ $key ] = [
                            $match->home_id => 0,
                            $match->away_id => 0,
                        ];
                    }
                    ++$meeting_counts[ $meeting_div_id ][ $key ][ $match->home_id ];
                }
            }
        }

        $under_populated_div_ids = [];
        foreach ( $divisions as $div_id => $division ) {
            if ( count( $division->teams ) <= ( $this->teams_per_division - 1 ) ) {
                $under_populated_div_ids[] = $div_id;
            }
        }
        if ( empty( $under_populated_div_ids ) ) {
            return;
        }

        for ( $week = 1; $week <= $this->total_weeks; $week++ ) {
            // Identify teams already playing (scoped by division) and track occupied court resources & home teams.
            $already_playing_team_ids     = [];
            $occupied_court_resources     = [];
            $teams_playing_home_this_week = [];

            foreach ( $best_schedule as $s_div_id => $div_data ) {
                foreach ( $div_data['weeks'][ $week ] ?? [] as $match ) {
                    /** @var Scheduled_Match_DTO $match */
                    if ( ! $match->is_bye ) {
                        if ( null !== $match->home_id ) {
                            $already_playing_team_ids[ $s_div_id ][ $match->home_id ] = true;
                            $teams_playing_home_this_week[ $match->home_id ]          = true;
                        }
                        if ( null !== $match->away_id ) {
                            $already_playing_team_ids[ $s_div_id ][ $match->away_id ] = true;
                        }
                        if ( ! empty( $match->resource ) && 'N/A' !== $match->resource ) {
                            $occupied_court_resources[ $match->resource ] = true;
                        }
                    }
                }
            }

            // Teams with a bye this week in under-populated divisions.
            $teams_with_byes = [];
            foreach ( $under_populated_div_ids as $under_div_id ) {
                foreach ( $best_schedule[ $under_div_id ]['weeks'][ $week ] ?? [] as $idx => $match ) {
                    if ( $match->is_bye && null !== $match->bye_team_id && ! isset( $already_playing_team_ids[ $under_div_id ][ $match->bye_team_id ] ) ) {
                        $team_data = $divisions[ $under_div_id ]->find_team( $match->bye_team_id );
                        if ( null === $team_data ) {
                            continue;
                        }
                        $teams_with_byes[] = [
                            'div_id'    => $under_div_id,
                            'match_idx' => $idx,
                            'team_data' => $team_data,
                        ];
                    }
                }
            }

            $this->shuffle( $teams_with_byes );
            $to_process      = $teams_with_byes;
            $removed_indexes = [];
            while ( count( $to_process ) >= 2 ) {
                $t1_info = array_shift( $to_process );
                foreach ( $to_process as $i => $t2_info ) {
                    // Only pair teams from the same division.
                    if ( $t1_info['div_id'] !== $t2_info['div_id'] ) {
                        continue;
                    }

                    $div_id = $t1_info['div_id'];
                    /** @var Schedule_Team_DTO $team_a */
                    $team_a = $t1_info['team_data'];
                    /** @var Schedule_Team_DTO $team_b */
                    $team_b = $t2_info['team_data'];
                    $key    = $this->meeting_key( $team_a->id, $team_b->id );

                    $current_pair_counts = $meeting_counts[ $div_id ][ $key ] ?? [
                        $team_a->id => 0,
                        $team_b->id => 0,
                    ];
                    $total_meetings      = array_sum( $current_pair_counts );

                    // At most three meetings per pair (2+1 / 1+2).
                    if ( $total_meetings >= 3 ) {
                        continue;
                    }

                    $res_a = $this->team_resources[ $div_id ][ $team_a->id ] ?? 'N/A';
                    $res_b = $this->team_resources[ $div_id ][ $team_b->id ] ?? 'N/A';

                    // Determine hosting eligibility to prevent physically simultaneous home matches.
                    $can_a_host = ( $current_pair_counts[ $team_a->id ] < 2 )
                        && ( 'N/A' === $res_a || empty( $occupied_court_resources[ $res_a ] ) )
                        && empty( $teams_playing_home_this_week[ $team_a->id ] );

                    $can_b_host = ( $current_pair_counts[ $team_b->id ] < 2 )
                        && ( 'N/A' === $res_b || empty( $occupied_court_resources[ $res_b ] ) )
                        && empty( $teams_playing_home_this_week[ $team_b->id ] );

                    if ( ! $can_a_host && ! $can_b_host ) {
                        continue;
                    }

                    if ( $can_a_host && $can_b_host ) {
                        if ( $current_pair_counts[ $team_a->id ] <= $current_pair_counts[ $team_b->id ] ) {
                            $home     = $team_a;
                            $away     = $team_b;
                            $home_res = $res_a;
                        } else {
                            $home     = $team_b;
                            $away     = $team_a;
                            $home_res = $res_b;
                        }
                    } elseif ( $can_a_host ) {
                        $home     = $team_a;
                        $away     = $team_b;
                        $home_res = $res_a;
                    } else {
                        $home     = $team_b;
                        $away     = $team_a;
                        $home_res = $res_b;
                    }

                    array_splice( $to_process, $i, 1 );

                    $new_match = Scheduled_Match_DTO::fixture(
                        $home,
                        $away,
                        $this->match_date_for( $home, $week ),
                        $home_res,
                        'Extra Match',
                        true,
                    );

                    // Replace byes in schedule: assign match to t1 index and remove t2 bye.
                    $best_schedule[ $div_id ]['weeks'][ $week ][ $t1_info['match_idx'] ] = $new_match;
                    $removed_indexes[ $div_id ][]                                        = $t2_info['match_idx'];

                    $best_home_counts[ $div_id ][ $home->id ] = ( $best_home_counts[ $div_id ][ $home->id ] ?? 0 ) + 1;

                    if ( ! isset( $meeting_counts[ $div_id ][ $key ] ) ) {
                        $meeting_counts[ $div_id ][ $key ] = [
                            $team_a->id => 0,
                            $team_b->id => 0,
                        ];
                    }
                    ++$meeting_counts[ $div_id ][ $key ][ $home->id ];

                    // Mark both as playing in this division so we don't pick them again for this week.
                    $already_playing_team_ids[ $div_id ][ $home->id ] = true;
                    $already_playing_team_ids[ $div_id ][ $away->id ] = true;

                    // Mark court and home hosting as occupied to avoid simultaneous home matches.
                    if ( 'N/A' !== $home_res ) {
                        $occupied_court_resources[ $home_res ] = true;
                    }
                    $teams_playing_home_this_week[ $home->id ] = true;
                    break;
                }
            }

            foreach ( $removed_indexes as $div_id => $indexes ) {
                foreach ( $indexes as $idx ) {
                    unset( $best_schedule[ $div_id ]['weeks'][ $week ][ $idx ] );
                }
                $best_schedule[ $div_id ]['weeks'][ $week ] = array_values( $best_schedule[ $div_id ]['weeks'][ $week ] );
            }
        }

        $this->sort_schedule( $best_schedule );
    }

    /**
     * Sort leagues and weeks by key and matches within a week by date (nulls last).
     *
     * @param array $schedule Modified in place.
     */
    private function sort_schedule( array &$schedule ): void {
        ksort( $schedule );
        foreach ( $schedule as &$div_data ) {
            if ( ! isset( $div_data['weeks'] ) ) {
                $div_data['weeks'] = [];
            }
            ksort( $div_data['weeks'] );
            foreach ( $div_data['weeks'] as &$matches ) {
                usort(
                    $matches,
                    static fn( Scheduled_Match_DTO $a, Scheduled_Match_DTO $b ): int => strcmp( $a->date ?? '9999-99-99', $b->date ?? '9999-99-99' )
                );
            }
            unset( $matches );
        }
        unset( $div_data );
    }

    /**
     * Gets the match date for the home team in the specified week.
     *
     * @param Schedule_Team_DTO $home Home team schedule data.
     * @param int               $week Week number used when calculating a date.
     *
     * @return string|null Existing match day date or calculated match date, or null when unavailable.
     */
    private function match_date_for( Schedule_Team_DTO $home, int $week ): ?string {
        return $home->match_day_date ?? $this->calculate_match_date( $week, $home->match_day );
    }

    /**
     * Calculates the match date for a given schedule week and slot.
     *
     * @param int    $week One-based week number used to look up the week start date.
     * @param string $slot Slot description used to determine the day offset within the week.
     *
     * @return string|null Match date in Y-m-d format, or null when the week start date is missing or invalid.
     */
    private function calculate_match_date( int $week, string $slot ): ?string {
        $week_start = $this->match_dates[ $week - 1 ] ?? null;
        if ( empty( $week_start ) ) {
            return null;
        }
        $offset = 0;
        foreach ( self::DAY_OFFSETS as $day => $val ) {
            if ( false !== stripos( $slot, $day ) ) {
                $offset = $val;
                break;
            }
        }
        if ( 0 === $offset ) {
            return $week_start;
        }
        try {
            return new DateTimeImmutable( $week_start )->modify( '+' . $offset . ' days' )->format( 'Y-m-d' );
        } catch ( Exception ) {
            return null;
        }
    }

    /**
     * Build an empty schedule structure for the given divisions.
     *
     * @param array $divisions Divisions keyed by division ID.
     *
     * @return array Empty schedule keyed by division ID, including league metadata and empty weeks.
     */
    private function empty_schedule( array $divisions ): array {
        $schedule = [];
        foreach ( $divisions as $div_id => $division ) {
            $schedule[ $div_id ] = [
                'league_id'   => $div_id,
                'league_name' => $division->league_name,
                'weeks'       => [],
            ];
        }
        return $schedule;
    }

    /**
     * Initialise home-game counts for all teams across the given divisions, scoped by division/league.
     *
     * @param array $divisions Divisions containing teams to include in the count map.
     *
     * @return array Map of division IDs to team ID home-game counts.
     */
    private function zero_home_counts( array $divisions ): array {
        $counts = [];
        foreach ( $divisions as $div_id => $division ) {
            $counts[ $div_id ] = [];
            foreach ( $division->teams as $team ) {
                $counts[ $div_id ][ $team->id ] = 0;
            }
        }
        return $counts;
    }

    /**
     * Generates a consistent meeting key for two integer identifiers.
     *
     * @param int $a First identifier.
     * @param int $b Second identifier.
     *
     * @return string Normalized meeting key containing the lower identifier first.
     */
    private function meeting_key( int $a, int $b ): string {
        return min( $a, $b ) . '_' . max( $a, $b );
    }

    /**
     * Determines whether the elapsed time since the given start time exceeds the configured timeout.
     *
     * @param float $start_time Start time to compare against the current clock value.
     *
     * @return bool True if the elapsed time is greater than the configured timeout, otherwise false.
     */
    private function timed_out( float $start_time ): bool {
        return ( ( $this->clock )() - $start_time ) > $this->timeout;
    }

    /**
     * Shuffles the provided items in place using the configured shuffle callback.
     *
     * @param array $items Items to shuffle.
     *
     * @return void
     */
    private function shuffle( array &$items ): void {
        ( $this->shuffle_fn )( $items );
    }
}
