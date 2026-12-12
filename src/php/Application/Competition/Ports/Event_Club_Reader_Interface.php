<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Event;

/**
 * Reads the clubs of an event.
 */
interface Event_Club_Reader_Interface {
    /**
     * Get club info within an event context.
     *
     * @param Event  $event Event entity.
     * @param object $club  Club object.
     * @return object
     */
    public function get_club( Event $event, object $club ): object;

    /**
     * Get clubs for an event.
     *
     * @param Event        $event Event entity.
     * @param array|string $args  Query arguments.
     * @return array|int
     */
    public function get_clubs( Event $event, array|string $args = array() ): array|int;
}
