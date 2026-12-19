<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Ports;

use Racketmanager\Application\League\DTOs\League_View_State;

/**
 * Port interface for League team and player query operations.
 */
interface League_Team_Query_Interface {
    /**
     * Get league teams.
     *
     * @param object $league     League object.
     * @param array  $query_args Query arguments.
     * @return array|int
     */
    public function get_league_teams( object $league, array $query_args = array() ): array|int;

    /**
     * Get team details in a league.
     *
     * @param object      $league  League object.
     * @param int         $team_id Team ID.
     * @param string|null $season  Season name.
     * @return object|false
     */
    public function get_team_dtls( object $league, int $team_id, ?string $season = null ): object|false;

    /**
     * Get league team object.
     *
     * @param object $league  League object.
     * @param int    $team_id Team ID.
     * @return object|false
     */
    public function get_league_team( object $league, int $team_id ): object|false;

    /**
     * Get players in a league.
     *
     * @param object $league League object.
     * @param array  $args   Query arguments.
     * @return array|int
     */
    public function get_players( object $league, array $args = array() ): array|int;

    /**
     * Get rank of a team in a league season.
     *
     * @param object $league  League object.
     * @param int    $team_id Team ID.
     * @param string $season  Season name.
     * @return int|null
     */
    public function get_rank( object $league, int $team_id, string $season ): ?int;

    /**
     * Get status of a team in a league season.
     *
     * @param object $league  League object.
     * @param int    $team_id Team ID.
     * @param string $season  Season name.
     * @return string|null
     */
    public function get_status( object $league, int $team_id, string $season ): ?string;

    /**
     * Get number of teams.
     *
     * @param object      $league League object.
     * @param string|null $status Status filter.
     * @param bool        $latest Whether latest season.
     * @return int
     */
    public function get_num_teams( object $league, ?string $status = null, bool $latest = false ): int;

    /**
     * Set number of teams on view state.
     *
     * @param object $league League object.
     * @param bool   $total  Whether total.
     * @return League_View_State
     */
    public function set_num_teams( object $league, bool $total = false ): League_View_State;

    /**
     * Add team to a league.
     *
     * @param object      $league  League object.
     * @param int|string  $team_id Team ID.
     * @param string      $season  Season name.
     * @param string|null $rank    Rank.
     * @param string|null $status  Status.
     * @param int|string  $profile Profile.
     * @return bool|int
     */
    public function add_team( object $league, int|string $team_id, string $season, ?string $rank = null, ?string $status = null, int|string $profile = 1 ): bool|int;
}
