<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

use Closure;

/**
 * Conflict-minimising league scheduler (port of the 9.7.0 Admin_Competition_Scheduler).
 *
 * Algorithm:
 *  1. Map teams to physical court resources: teams of a club sharing a slot are
 *     interleaved by event and paired two per court (`{club}_{slot}_C{n}`).
 *  2. Rank divisions by aggregate club demand.
 *  3. Retry loop over random seeds. Teams sharing a court get complementary seeds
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

    private Closure $shuffle_fn;
    private Closure $rand_bool;
    private Closure $clock;
    private Resource_Court_Mapper $court_mapper;
    private Division_Seed_Assigner $seed_assigner;
    private Fixture_Conflict_Simulator $simulator;
    private Bye_Match_Replacer $bye_replacer;

    private int $teams_per_division = 0;
    private int $total_weeks        = 0;
    /** @var string[] */
    private array $match_dates = [];
    /** @var array<int, array<int, string>> league_id => [team_id => resource_id] */
    private array $team_resources = [];
    /** @var array<string, array<int, array{id: int, name: string, division: string, league: string, league_id: int}>> */
    private array $resource_pairings = [];

    /**
     * @param int                          $max_retries   Maximum number of seeding attempts.
     * @param float                        $timeout       Wall-clock budget in seconds for the retry loop.
     * @param Closure|null                 $shuffle       `fn( array &$items ): void` – defaults to shuffle().
     * @param Closure|null                 $rand_bool     `fn(): bool` – defaults to random_int( 0, 1 ).
     * @param Closure|null                 $clock         `fn(): float` – defaults to microtime( true ).
     * @param Scheduler_Collaborators|null $collaborators Optional bundle of scheduling collaborators.
     */
    public function __construct(
        private readonly int $max_retries = self::DEFAULT_MAX_RETRIES,
        private readonly float $timeout = self::DEFAULT_TIMEOUT,
        ?Closure $shuffle = null,
        ?Closure $rand_bool = null,
        ?Closure $clock = null,
        ?Scheduler_Collaborators $collaborators = null,
    ) {
        $this->shuffle_fn    = $shuffle ?? static function ( array &$items ): void {
            shuffle( $items );
        };
        $this->rand_bool     = $rand_bool ?? static fn(): bool => 1 === random_int( 0, 1 );
        $this->clock         = $clock ?? static fn(): float => microtime( true );
        $this->court_mapper  = $collaborators?->court_mapper ?? new Resource_Court_Mapper();
        $this->seed_assigner = $collaborators?->seed_assigner ?? new Division_Seed_Assigner( $this->shuffle_fn, $this->rand_bool );
        $this->simulator     = $collaborators?->simulator ?? new Fixture_Conflict_Simulator(
            $this->seed_assigner,
            $this->clock,
            $this->max_retries,
            $this->timeout
        );
        $this->bye_replacer  = $collaborators?->bye_replacer ?? new Bye_Match_Replacer( $this->simulator, $this->shuffle_fn );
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
        $start_time = ( $this->clock )();
        $divisions  = $this->init_request_state( $request );

        if ( empty( $divisions ) ) {
            return new Schedule_Result_DTO(
                retry: 0,
                is_valid: true,
                total_weeks: $this->total_weeks,
            );
        }

        $validation_error = $this->validate_divisions( $divisions );
        if ( null !== $validation_error ) {
            return $validation_error;
        }

        // 1. Global resource mapping.
        $mapped_resources        = $this->court_mapper->map_physical_courts( $divisions );
        $this->team_resources    = $mapped_resources['team_resources'];
        $this->resource_pairings = $mapped_resources['resource_pairings'];
        $ranked_divisions        = $this->court_mapper->rank_divisions( $divisions );
        $rotation                = $this->get_circle_rotation( $this->teams_per_division );

        // 2. Retry loop for seed assignment and fixture generation.
        $simulation_context = new Simulation_Context(
            $divisions,
            $ranked_divisions,
            $rotation,
            $this->teams_per_division,
            $this->total_weeks,
            $this->match_dates,
            $mapped_resources,
        );
        [ $retry, $best_valid, $best_schedule, $best_conflicts, $best_home_counts ] = $this->simulator->run_scheduling_retries(
            $simulation_context,
            $start_time,
        );

        $best_conflicts ??= [];
        $this->sort_schedule( $best_schedule );

        // 5. Bye-replacement matches for under-populated divisions.
        $this->bye_replacer->add_bye_replacement_matches(
            $divisions,
            $best_schedule,
            $best_home_counts,
            $this->total_weeks,
            $this->teams_per_division,
            $this->team_resources,
            $this->match_dates
        );
        $this->sort_schedule( $best_schedule );

        // 6. Equity compromise detection.
        $alerts = $this->detect_equity_compromises( $divisions, $best_home_counts );

        return new Schedule_Result_DTO(
            retry: $retry,
            is_valid: $best_valid,
            total_weeks: $this->total_weeks,
            schedule: $best_schedule,
            conflicts: $best_conflicts,
            alerts: $alerts,
            resource_pairings: $this->resource_pairings,
        );
    }

    /**
     * Initialises request-level internal state and indexes divisions by league ID.
     *
     * @param Schedule_Request_DTO $request Scheduling request DTO.
     *
     * @return array<int, Schedule_Division_DTO> Divisions keyed by league ID.
     */
    private function init_request_state( Schedule_Request_DTO $request ): array {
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

        return $divisions;
    }

    /**
     * Validates that no duplicate team IDs exist within any division/league.
     *
     * @param array<int, Schedule_Division_DTO> $divisions Divisions keyed by league ID.
     *
     * @return Schedule_Result_DTO|null Returns an invalid Schedule_Result_DTO if duplicates are found, or null if valid.
     */
    private function validate_divisions( array $divisions ): ?Schedule_Result_DTO {
        foreach ( $divisions as $division ) {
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
                                'type'     => 'duplicate_team',
                                'team_id'  => $tid,
                                'division' => $division->league_name,
                                'league'   => $division->league_name,
                                'message'  => "League '$division->league_name' contains duplicate team ID '$tid'",
                            ],
                        ],
                    );
                }
                $seen_team_ids[ $tid ] = true;
            }
        }

        return null;
    }

    /**
     * Detects equity compromises where teams are scheduled for more home matches than permitted.
     *
     * @param array<int, Schedule_Division_DTO> $divisions   Divisions keyed by league ID.
     * @param array<int, array<int, int>>       $home_counts Home match counts keyed by league ID and team ID.
     *
     * @return array<int, array<string, mixed>> List of alert records describing equity compromises.
     */
    private function detect_equity_compromises( array $divisions, array $home_counts ): array {
        $alerts = [];

        foreach ( $divisions as $div_id => $division ) {
            $max_allowed_home = count( $division->teams ) - 1;
            foreach ( $division->teams as $team ) {
                $count = $home_counts[ $div_id ][ $team->id ] ?? 0;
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

        return $alerts;
    }

    /**
     * Generate round-robin fixture rotations using the circle method.
     *
     * @param int $n Number of teams or positions to schedule; odd values are rounded up to include a bye.
     *
     * @return array List of rounds, each containing home/away fixture pairs.
     */
    public function get_circle_rotation( int $n ): array {
        return $this->simulator->get_circle_rotation( $n );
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
}
