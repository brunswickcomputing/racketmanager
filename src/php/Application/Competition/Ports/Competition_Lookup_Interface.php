<?php
/**
 * Competition Lookup Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\League;

/**
 * Competition Lookup Interface.
 */
interface Competition_Lookup_Interface {
    /**
     * Get competition by identifier, name, or object.
     *
     * @param object|int|string|null $competition_id Competition ID, name, or object.
     * @param string|null            $search_term    Search term column ('id' or 'name').
     * @return Competition
     */
    public function get_competition( object|int|string|null $competition_id = null, ?string $search_term = 'id' ): Competition;

    /**
     * Get competition by ID.
     *
     * @param int|string|null $competition_id Competition ID.
     * @return Competition
     */
    public function get_by_id( null|string|int $competition_id ): Competition;

    /**
     * Get competition by season.
     *
     * @param int|null $competition_id Competition ID.
     * @param int|null $season         Season year.
     * @return Competition
     */
    public function get_competition_by_season( null|int $competition_id, ?int $season ): Competition;

    /**
     * Find a league by its id.
     *
     * @param int $league_id League id.
     * @return League|null
     */
    public function find_league_by_id( int $league_id ): ?League;
}
