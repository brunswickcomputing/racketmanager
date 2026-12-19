<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Ports;

use Racketmanager\Application\League\DTOs\League_View_State;


/**
 * Port interface for League view state and requested-parameter resolution.
 */
interface League_View_State_Interface {
    /**
     * Set season for league query.
     *
     * @param object       $league          League object.
     * @param false|string $season          Season name or false.
     * @param bool         $force_overwrite Whether to force overwrite.
     * @param string|null  $final           Final round key.
     * @return void
     */
    public function set_season( object $league, false|string $season = false, bool $force_overwrite = false, ?string $final = null ): void; // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.finalFound

    /**
     * Set tab.
     *
     * @param object   $league     League object.
     * @param bool     $is_archive Whether archive.
     * @param int|null $tab        Tab index.
     * @return League_View_State
     */
    public function set_tab( object $league, bool $is_archive = false, ?int $tab = null ): League_View_State;

    /**
     * Resolve requested season.
     *
     * @param object $league League object.
     * @return false|string
     */
    public function resolve_requested_season( object $league ): false|string;

    /**
     * Resolve requested final round.
     *
     * @return string|null
     */
    public function resolve_requested_final(): ?string;

    /**
     * Resolve requested match day.
     *
     * @param object $league League object.
     * @return false|string|int
     */
    public function resolve_requested_match_day( object $league ): false|string|int;

    /**
     * Resolve requested page.
     *
     * @param object $league League object.
     * @param string $which  Which page type.
     * @return int
     */
    public function resolve_requested_page( object $league, string $which = 'matches' ): int;

    /**
     * Resolve requested tab.
     *
     * @param object $league League object.
     * @return int|null
     */
    public function resolve_requested_tab( object $league ): ?int;
}
