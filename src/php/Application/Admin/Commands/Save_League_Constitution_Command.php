<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

/**
 * Command object for saving a league constitution update.
 *
 * Captures the requested constitution action, optional latest season context,
 * JavaScript submission state, and the column-aligned constitution data needed
 * to persist table, team, league, rank, status, and profile values.
 */
final readonly class Save_League_Constitution_Command {
    /**
     * Initialises the command configuration and validates column definitions.
     *
     * @param bool        $js_active Whether JavaScript-dependent behavior is active.
     * @param string|null $latest_season The latest season identifier, or null when unavailable.
     * @param string      $constitution_action The constitution action to perform.
     * @param array       $table_id Table ID column configuration.
     * @param array       $team_id Team ID column configuration.
     * @param array       $league_id League ID column configuration.
     * @param array       $rank Rank column configuration.
     * @param array       $status Status column configuration.
     * @param array       $profile Profile column configuration.
     * @param array       $captain Captain column configuration.
     * @param array       $match_day Match day column configuration.
     * @param array       $match_time Match time column configuration.
     *
     * @return void
     */
    public function __construct(
        public bool $js_active,
        public ?string $latest_season,
        public string $constitution_action,
        public array $table_id,
        public array $team_id,
        public array $league_id,
        public array $rank,
        public array $status,
        public array $profile,
        public array $captain = array(),
        public array $match_day = array(),
        public array $match_time = array()
    ) {
        Command_Validation::column( $this->table_id, 'table_id' );
        Command_Validation::column( $this->team_id, 'team_id' );
        Command_Validation::column( $this->league_id, 'league_id' );
        Command_Validation::column( $this->rank, 'rank' );
        Command_Validation::column( $this->status, 'status' );
        Command_Validation::column( $this->profile, 'profile' );
        Command_Validation::column( $this->captain, 'captain' );
        Command_Validation::column( $this->match_day, 'match_day' );
        Command_Validation::column( $this->match_time, 'match_time' );
    }
}
