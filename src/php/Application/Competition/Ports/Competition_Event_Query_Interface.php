<?php
/**
 * Competition Event Query Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;

/**
 * Competition Event Query Interface.
 */
interface Competition_Event_Query_Interface {
    /**
     * Get events for a competition.
     *
     * @param int|string|null $competition_id Competition ID.
     * @param int|string|null $season         Season identifier.
     * @return array
     */
    public function get_events_for_competition( null|int|string $competition_id, null|int|string $season = null ): array;

    /**
     * Get all events of a competition entity.
     *
     * @param Competition $competition Competition entity.
     * @return array
     */
    public function get_competition_events( Competition $competition ): array;

    /**
     * Resolve a competition event by identifier or object.
     *
     * @param Competition       $competition      Competition entity.
     * @param int|string|object $event_identifier Event identifier or object.
     * @param string|null       $season           Season name.
     * @return Event|null
     */
    public function resolve_competition_event( Competition $competition, int|string|object $event_identifier, ?string $season = null ): ?Event;

    /**
     * Get entry events for a competition season.
     *
     * @param Competition     $competition Competition entity.
     * @param int|string|null $season      Season identifier.
     * @return array
     */
    public function get_entry_events( Competition $competition, int|string|null $season = null ): array;

    /**
     * Get frontend events for a competition season.
     *
     * @param Competition     $competition Competition entity.
     * @param int|string|null $season      Season identifier.
     * @return array
     */
    public function get_frontend_events( Competition $competition, int|string|null $season = null ): array;

    /**
     * Get events with details for a competition.
     *
     * @param mixed $competition_id Competition ID.
     * @param mixed $season         Season identifier.
     * @param mixed $min_fixtures   Minimum fixtures count.
     * @return array
     */
    public function get_events_with_details_for_competition( mixed $competition_id, mixed $season, mixed $min_fixtures = 1 ): array;

    /**
     * Get events for a competition using query arguments.
     *
     * @param Competition|int|string $competition Competition or ID.
     * @param array                  $args        Query arguments.
     * @return array
     */
    public function get_events_by_query( Competition|int|string $competition, array $args = array() ): array;
}
