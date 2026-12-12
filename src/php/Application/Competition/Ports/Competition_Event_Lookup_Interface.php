<?php
/**
 * Competition_Event_Lookup_Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Event;

/**
 * Resolve the league, event and competition chain of a fixture.
 */
interface Competition_Event_Lookup_Interface {
    /**
     * Get competition by ID.
     *
     * @param int|string|null $competition_id Competition ID.
     * @return Competition
     */
    public function get_by_id( null|string|int $competition_id ): Competition;

    /**
     * Get an event by identifier.
     *
     * @param int|string|null $event_id Event ID.
     * @return Event
     */
    public function get_event_by_id( null|string|int $event_id ): Event;

    /**
     * Find a league by its id.
     *
     * @param int $league_id League id.
     * @return League|null
     */
    public function find_league_by_id( int $league_id ): ?League;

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
}
