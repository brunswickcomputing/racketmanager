<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Ports;

use Racketmanager\Application\League\DTOs\League_View_State;

use Racketmanager\Domain\Competition\League;

/**
 * Port interface for League match query operations.
 */
interface League_Match_Query_Interface {
    /**
     * Get matches for a league.
     *
     * @param mixed $league     League object or ID.
     * @param array $query_args Query arguments.
     * @return array|int|object
     */
    public function get_matches( mixed $league, array $query_args = array() ): array|int|object;

    /**
     * Get crosstable field content.
     *
     * @param League $league      League entity.
     * @param int    $team_id     Team ID.
     * @param int    $opponent_id Opponent ID.
     * @return string
     */
    public function get_crosstable_field( League $league, int $team_id, int $opponent_id ): string;

    /**
     * Set number of matches on view state.
     *
     * @param object $league League object.
     * @param bool   $total  Whether total.
     * @return League_View_State
     */
    public function set_num_matches( object $league, bool $total = false ): League_View_State;

    /**
     * Set match day.
     *
     * @param object           $league    League object.
     * @param false|string|int $match_day Match day.
     * @return void
     */
    public function set_match_day( object $league, false|string|int $match_day = false ): void;

    /**
     * Get page links.
     *
     * @param object     $league       League object.
     * @param string     $which        Which page type.
     * @param int|null   $current_page Current page number.
     * @param array|null $query_args   Query arguments.
     * @return string
     */
    public function get_page_links( object $league, string $which = 'matches', ?int $current_page = null, ?array $query_args = null ): string;
}
