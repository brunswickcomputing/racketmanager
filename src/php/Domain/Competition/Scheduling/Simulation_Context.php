<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

/**
 * Context parameters required for fixture conflict simulation across retries.
 */
readonly class Simulation_Context {

    /** @var array<int, array<int, string>> league_id => [team_id => resource_id] */
    public array $team_resources;

    /** @var array<string, array<int, array{id: int, name: string, division: string, league: string, league_id: int}>> Resource pairings map */
    public array $resource_pairings;

    /**
     * @param array<int, Schedule_Division_DTO>                                                                                                                                                     $divisions          Divisions keyed by league ID.
     * @param array<int, Schedule_Division_DTO>                                                                                                                                                     $ranked_divisions   Ranked divisions keyed by league ID.
     * @param array<int, array<int, array{0: int, 1: int}>>                                                                                                                                         $rotation           Circle rotation rounds.
     * @param int                                                                                                                                                                                   $teams_per_division Number of teams per division.
     * @param int                                                                                                                                                                                   $total_weeks        Total weeks in the season.
     * @param string[]                                                                                                                                                                              $match_dates        Start dates for each week.
     * @param array{team_resources?: array<int, array<int, string>>, resource_pairings?: array<string, array<int, array{id: int, name: string, division: string, league: string, league_id: int}>>} $resource_mapping   Mapped resources containing team_resources and resource_pairings.
     */
    public function __construct(
        public array $divisions,
        public array $ranked_divisions,
        public array $rotation,
        public int $teams_per_division,
        public int $total_weeks,
        public array $match_dates,
        array $resource_mapping,
    ) {
        $this->team_resources    = $resource_mapping['team_resources'] ?? [];
        $this->resource_pairings = $resource_mapping['resource_pairings'] ?? [];
    }
}
