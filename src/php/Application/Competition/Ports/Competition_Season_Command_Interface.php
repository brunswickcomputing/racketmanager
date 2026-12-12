<?php
/**
 * Competition_Season_Command_Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Competition;

/**
 * Competition season maintenance use case.
 */
interface Competition_Season_Command_Interface {
    /**
     * Get competition by identifier, name, or object.
     *
     * @param object|int|string|null $competition_id Competition ID, name, or object.
     * @param string|null            $search_term    Search term column ('id' or 'name').
     * @return Competition
     */
    public function get_competition( object|int|string|null $competition_id = null, ?string $search_term = 'id' ): Competition;

    /**
     * Get events for a competition.
     *
     * @param int|string|null $competition_id Competition ID.
     * @param int|string|null $season         Season identifier.
     * @return array
     */
    public function get_events_for_competition( null|int|string $competition_id, null|int|string $season = null ): array;

    /**
     * Add a season to a competition.
     *
     * @param Competition $competition Competition entity.
     * @param object      $season      Season object.
     * @return bool
     */
    public function add_season( Competition $competition, object $season ): bool;

    /**
     * Update a season of a competition.
     *
     * @param Competition $competition Competition entity.
     * @param array       $season      Season data.
     * @return bool
     */
    public function update_season( Competition $competition, array $season ): bool;
}
