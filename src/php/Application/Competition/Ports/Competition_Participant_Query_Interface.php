<?php
/**
 * Competition Participant Query Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Competition;

/**
 * Competition Participant Query Interface.
 */
interface Competition_Participant_Query_Interface {
    /**
     * Get teams for a competition.
     *
     * @param int|null $competition_id Competition ID.
     * @param int|null $season         Season identifier.
     * @param int      $min_fixtures   Minimum fixtures count.
     * @return array
     */
    public function get_teams_for_competition( ?int $competition_id, ?int $season, int $min_fixtures = 1 ): array;

    /**
     * Get matches for a competition using query arguments.
     *
     * @param Competition|int|string $competition Competition or ID.
     * @param array                  $args        Query arguments.
     * @return array
     */
    public function get_matches_for_competition( Competition|int|string $competition, array $args = array() ): array;

    /**
     * Get teams for a competition using query arguments.
     *
     * @param Competition|int|string $competition Competition or ID.
     * @param array                  $args        Query arguments.
     * @return array
     */
    public function get_teams_by_query( Competition|int|string $competition, array $args = array() ): array;

    /**
     * Get players for a competition using query arguments.
     *
     * @param Competition|int|string $competition Competition or ID.
     * @param array                  $args        Query arguments.
     * @return array
     */
    public function get_players_for_competition_query( Competition|int|string $competition, array $args = array() ): array;
}
