<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

/**
 * Command to manage league matches.
 */
final readonly class Manage_League_Matches_Command {
    /**
     * Constructor.
     *
     * @param string         $mode Mode.
     * @param array          $match Matches.
     * @param string|null    $season Season.
     * @param string|null    $final Final round.
     * @param string|null    $league_id League id.
     * @param int|null       $num_rubbers Number of rubbers.
     * @param array|int|null $match_day Match day.
     * @param array          $home_team Home teams.
     * @param array          $away_team Away teams.
     * @param array          $host Hosts.
     * @param array          $location Locations.
     * @param array          $date_picker Dates.
     * @param array          $begin_hour Hours.
     * @param array          $begin_minutes Minutes.
     * @param array          $year Years.
     * @param array          $month Months.
     * @param array          $day Days.
     */
    public function __construct(
        public string $mode,
        public array $match,
        public ?string $season,
        public ?string $final, // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.finalFound
        public ?string $league_id,
        public ?int $num_rubbers,
        public array|int|null $match_day,
        public array $home_team,
        public array $away_team,
        public array $host,
        public array $location,
        public array $date_picker,
        public array $begin_hour,
        public array $begin_minutes,
        public array $year,
        public array $month,
        public array $day
    ) {
        Command_Validation::column( $this->match, 'match' );
        if ( 'add' !== $this->mode ) {
            Command_Validation::ids( $this->match, 'match' );
        }
        Command_Validation::column( $this->match_day, 'match_day' );
        Command_Validation::column( $this->home_team, 'home_team' );
        Command_Validation::column( $this->away_team, 'away_team' );
        Command_Validation::column( $this->host, 'host' );
        Command_Validation::column( $this->location, 'location' );
        Command_Validation::column( $this->date_picker, 'date_picker' );
        Command_Validation::column( $this->begin_hour, 'begin_hour' );
        Command_Validation::column( $this->begin_minutes, 'begin_minutes' );
        Command_Validation::column( $this->year, 'year' );
        Command_Validation::column( $this->month, 'month' );
        Command_Validation::column( $this->day, 'day' );
    }
}
