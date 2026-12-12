<?php
/**
 * Competition Event Reader Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Event;

/**
 * Competition Event Reader Interface.
 */
interface Competition_Event_Reader_Interface {
    /**
     * Get an event by identifier.
     *
     * @param int|string|null $event_id Event ID.
     * @return Event
     */
    public function get_event_by_id( null|string|int $event_id ): Event;

    /**
     * Get leagues for an event.
     *
     * @param int|null $event_id Event ID.
     * @param int|null $season   Season year.
     * @return array
     */
    public function get_leagues_for_event( ?int $event_id, ?int $season = null ): array;

    /**
     * Get teams for an event.
     *
     * @param int|null $event_id Event ID.
     * @param int|null $season   Season year.
     * @param int|null $club_id  Club ID filter.
     * @return array
     */
    public function get_teams_for_event( ?int $event_id, ?int $season = null, ?int $club_id = null ): array;
}
