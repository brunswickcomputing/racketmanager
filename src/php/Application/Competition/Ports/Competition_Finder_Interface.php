<?php
/**
 * Competition Finder Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

/**
 * Competition Finder Interface.
 */
interface Competition_Finder_Interface {
    /**
     * Get all competitions.
     *
     * @return array
     */
    public function get_all(): array;

    /**
     * Get competitions matching criteria.
     *
     * @param array $criteria Search criteria.
     * @return array
     */
    public function get_by_criteria( array $criteria ): array;

    /**
     * Get league competitions.
     *
     * @return array
     */
    public function get_league_competitions(): array;

    /**
     * Get tournament competitions.
     *
     * @return array
     */
    public function get_tournament_competitions(): array;

    /**
     * Find competitions with summary by age group and type.
     *
     * @param string|null $age_group Age group.
     * @param string|null $type      Competition type.
     * @return array
     */
    public function find_competitions_with_summary( ?string $age_group = null, ?string $type = null ): array;
}
