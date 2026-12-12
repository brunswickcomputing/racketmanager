<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Event;

/**
 * Reads the leagues of an event.
 */
interface Event_League_Reader_Interface {
    /**
     * Get leagues for an event.
     *
     * @param Event $event Event entity.
     * @param array $args  Query arguments.
     * @return array|int
     */
    public function get_leagues( Event $event, array $args = array() ): array|int;
}
