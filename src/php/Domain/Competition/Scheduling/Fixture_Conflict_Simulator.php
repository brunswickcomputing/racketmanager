<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

use Closure;
use DateTimeImmutable;
use Exception;

/**
 * Simulates round-robin fixtures using circle rotation, minimising same-week same-court conflicts.
 */
final class Fixture_Conflict_Simulator {

    private const array DAY_OFFSETS = [
        'Monday'    => 0,
        'Tuesday'   => 1,
        'Wednesday' => 2,
        'Thursday'  => 3,
        'Friday'    => 4,
        'Saturday'  => 5,
        'Sunday'    => 6,
    ];

    private Closure $clock;

    /**
     * @param Division_Seed_Assigner $seed_assigner Collaborator responsible for seed assignments.
     * @param Closure|null           $clock         `fn(): float` – defaults to microtime( true ).
     * @param int                    $max_retries   Maximum number of seeding attempts.
     * @param float                  $timeout       Wall-clock budget in seconds for the retry loop.
     */
    public function __construct(
        private readonly Division_Seed_Assigner $seed_assigner,
        ?Closure $clock = null,
        private readonly int $max_retries = Competition_Scheduler::DEFAULT_MAX_RETRIES,
        private readonly float $timeout = Competition_Scheduler::DEFAULT_TIMEOUT,
    ) {
        $this->clock = $clock ?? static fn(): float => microtime( true );
    }

    /**
     * Executes the retry loop to find a valid, minimal-conflict schedule.
     *
     * @param Simulation_Context $context    Simulation configuration and context data.
     * @param float              $start_time Microtime timestamp of scheduling start.
     *
     * @return array{0: int, 1: bool, 2: array, 3: ?array, 4: array} Tuple of [retry_index, is_valid, schedule, conflicts, home_counts].
     */
    public function run_scheduling_retries(
        Simulation_Context $context,
        float $start_time,
    ): array {
        $half             = intdiv( $context->teams_per_division, 2 );
        $best_schedule    = $this->empty_schedule( $context->divisions );
        $best_home_counts = $this->zero_home_counts( $context->divisions );
        $best_conflicts   = null;
        $best_valid       = false;

        for ( $retry = 0; $retry < $this->max_retries; $retry++ ) {
            $division_seeds = $this->seed_assigner->attempt_seed_assignment(
                $context->divisions,
                $context->ranked_divisions,
                $context->teams_per_division,
                $half,
                $context->resource_pairings
            );
            if ( null === $division_seeds ) {
                if ( $this->timed_out( $start_time ) ) {
                    break;
                }
                continue;
            }

            $court_usage                      = [];
            $current_retry_home_counts        = $this->zero_home_counts( $context->divisions );
            [ $current_schedule, $conflicts ] = $this->build_retry_fixtures(
                $context,
                $division_seeds,
                $court_usage,
                $current_retry_home_counts,
            );

            // Keep the best schedule so far (fewest conflicts; ties go to the latest attempt).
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

        return [ $retry + 1, $best_valid, $best_schedule, $best_conflicts, $best_home_counts ];
    }

    /**
     * Builds fixtures and byes for all weeks and divisions in a single retry attempt, tracking court conflicts and home counts.
     *
     * @param Simulation_Context                                             $context              Simulation context.
     * @param array<int, array<int, Schedule_Team_DTO>>                      $division_seeds       Division seeds keyed by league ID.
     * @param array<string, array<int, array{name: string, league: string}>> &$court_usage        Court usage map modified in place.
     * @param array<int, array<int, int>>                                    &$current_home_counts Home counts map modified in place.
     *
     * @return array{0: array, 1: array} Tuple of [current_schedule, conflicts].
     */
    public function build_retry_fixtures(
        Simulation_Context $context,
        array $division_seeds,
        array &$court_usage,
        array &$current_home_counts,
    ): array {
        $half_weeks       = $context->teams_per_division - 1;
        $current_schedule = $this->empty_schedule( $context->divisions );
        $conflicts        = [];

        for ( $week = 1; $week <= $context->total_weeks; $week++ ) {
            $week_in_rotation = ( $week - 1 ) % $half_weeks;
            $is_second_half   = $week > $half_weeks;

            foreach ( $context->divisions as $div_id => $division ) {
                $seeds = $division_seeds[ $div_id ] ?? [];
                if ( empty( $seeds ) ) {
                    continue;
                }
                $current_schedule[ $div_id ]['weeks'][ $week ] ??= [];
                $round_state                                     = [
                    'division'       => $division,
                    'seeds'          => $seeds,
                    'round_pairs'    => $context->rotation[ $week_in_rotation ],
                    'is_second_half' => $is_second_half,
                    'week'           => $week,
                ];
                $this->schedule_division_round(
                    $round_state,
                    $context,
                    $court_usage,
                    $current_home_counts[ $div_id ],
                    $current_schedule[ $div_id ]['weeks'][ $week ],
                    $conflicts
                );
            }
        }

        return [ $current_schedule, $conflicts ];
    }

    /**
     * Schedules a single division round for a given week.
     *
     * @param array{division: Schedule_Division_DTO, seeds: array<int, Schedule_Team_DTO>, round_pairs: array<int, array{0: int, 1: int}>, is_second_half: bool, week: int} $round_state         State information for this round.
     * @param Simulation_Context                                                                                                                                            $context             Simulation context.
     * @param array<string, array<int, array{name: string, league: string}>>                                                                                                &$court_usage        Court usage map modified in place.
     * @param array<int, int>                                                                                                                                               &$div_home_counts    Division home counts modified in place.
     * @param Scheduled_Match_DTO[]                                                                                                                                         &$week_matches       Match list for the division week.
     * @param array<int, array<string, mixed>>                                                                                                                              &$conflicts          Conflicts list modified in place.
     */
    private function schedule_division_round(
        array $round_state,
        Simulation_Context $context,
        array &$court_usage,
        array &$div_home_counts,
        array &$week_matches,
        array &$conflicts
    ): void {
        $division           = $round_state['division'];
        $seeds              = $round_state['seeds'];
        $round_pairs        = $round_state['round_pairs'];
        $is_second_half     = $round_state['is_second_half'];
        $week               = $round_state['week'];
        $week_date          = $context->match_dates[ $week - 1 ] ?? null;
        $div_team_resources = $context->team_resources[ $division->league_id ] ?? [];

        foreach ( $round_pairs as $pair ) {
            [ $p1, $p2 ] = $is_second_half ? [ $pair[1], $pair[0] ] : [ $pair[0], $pair[1] ];
            $t1          = $seeds[ $p1 ] ?? null;
            $t2          = $seeds[ $p2 ] ?? null;

            if ( null === $t1 || null === $t2 ) {
                $real = $t1 ?? $t2;
                if ( null !== $real ) {
                    $week_matches[] = Scheduled_Match_DTO::bye( $real, $week_date );
                }
                continue;
            }

            $home = $t1;
            $away = $t2;
            $res  = $div_team_resources[ $home->id ] ?? 'N/A';

            $this->record_court_usage( $res, $week, $home->name, $division->league_name, $court_usage, $conflicts );

            $div_home_counts[ $home->id ] = ( $div_home_counts[ $home->id ] ?? 0 ) + 1;
            $week_matches[]               = Scheduled_Match_DTO::fixture(
                $home,
                $away,
                $this->match_date_for( $home, $week, $context->match_dates ),
                $res
            );
        }
    }

    /**
     * Records court usage and identifies any same-week conflicts.
     *
     * @param string                                                         $res          Court resource identifier.
     * @param int                                                            $week         Week number.
     * @param string                                                         $team_name    Home team name.
     * @param string                                                         $league_name  League name.
     * @param array<string, array<int, array{name: string, league: string}>> &$court_usage Court usage map modified in place.
     * @param array<int, array<string, mixed>>                               &$conflicts   Conflicts list modified in place.
     */
    private function record_court_usage(
        string $res,
        int $week,
        string $team_name,
        string $league_name,
        array &$court_usage,
        array &$conflicts
    ): void {
        if ( isset( $court_usage[ $res ][ $week ] ) ) {
            $prev        = $court_usage[ $res ][ $week ];
            $conflicts[] = [
                'week'        => $week,
                'division'    => $league_name,
                'court'       => $res,
                'home'        => $team_name,
                'with'        => $prev['name'],
                'league'      => $league_name,
                'with_league' => $prev['league'],
            ];
            return;
        }

        $court_usage[ $res ][ $week ] = [
            'name'   => $team_name,
            'league' => $league_name,
        ];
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
     * Gets the match date for the home team in the specified week.
     *
     * @param Schedule_Team_DTO $home        Home team schedule data.
     * @param int               $week        Week number used when calculating a date.
     * @param string[]          $match_dates All week start dates.
     *
     * @return string|null Existing match day date or calculated match date, or null when unavailable.
     */
    public function match_date_for( Schedule_Team_DTO $home, int $week, array $match_dates ): ?string {
        return $home->match_day_date ?? $this->calculate_match_date( $week, $home->match_day, $match_dates );
    }

    /**
     * Calculates the match date for a given schedule week and slot.
     *
     * @param int      $week        One-based week number used to look up the week start date.
     * @param string   $slot        Slot description used to determine the day offset within the week.
     * @param string[] $match_dates All week start dates.
     *
     * @return string|null Match date in Y-m-d format, or null when the week start date is missing or invalid.
     */
    public function calculate_match_date( int $week, string $slot, array $match_dates ): ?string {
        $week_start = $match_dates[ $week - 1 ] ?? null;
        if ( empty( $week_start ) ) {
            return null;
        }

        $offset = $this->determine_slot_offset( $slot );
        $result = $week_start;
        if ( 0 !== $offset ) {
            try {
                $result = new DateTimeImmutable( $week_start )->modify( '+' . $offset . ' days' )->format( 'Y-m-d' );
            } catch ( Exception ) {
                $result = null;
            }
        }

        return $result;
    }

    /**
     * Determines the day offset for a given slot string.
     *
     * @param string $slot Slot string.
     *
     * @return int Day offset.
     */
    private function determine_slot_offset( string $slot ): int {
        foreach ( self::DAY_OFFSETS as $day => $val ) {
            if ( false !== stripos( $slot, $day ) ) {
                return $val;
            }
        }
        return 0;
    }

    /**
     * Build an empty schedule structure for the given divisions.
     *
     * @param array<int, Schedule_Division_DTO> $divisions Divisions keyed by division ID.
     *
     * @return array<int, array{league_id: int, league_name: string, weeks: array<int, array>}> Empty schedule.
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
     * @param array<int, Schedule_Division_DTO> $divisions Divisions containing teams to include in the count map.
     *
     * @return array<int, array<int, int>> Map of division IDs to team ID home-game counts.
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
     * Determines whether the elapsed time since the given start time exceeds the configured timeout.
     *
     * @param float $start_time Start time to compare against the current clock value.
     *
     * @return bool True if the elapsed time is greater than the configured timeout, otherwise false.
     */
    private function timed_out( float $start_time ): bool {
        return ( ( $this->clock )() - $start_time ) > $this->timeout;
    }
}
