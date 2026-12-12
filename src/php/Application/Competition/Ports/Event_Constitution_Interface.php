<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Event;

/**
 * Reads and builds an event constitution.
 */
interface Event_Constitution_Interface {
    /**
     * Build constitution for an event.
     *
     * @param Event        $event Event entity.
     * @param array|string $args  Query arguments.
     * @return array
     */
    public function build_constitution( Event $event, array|string $args = array() ): array;

    /**
     * Get constitution for an event.
     *
     * @param Event $event Event entity.
     * @param array $args  Query arguments.
     * @return array|int
     */
    public function get_constitution( Event $event, array $args = array() ): array|int;
}
