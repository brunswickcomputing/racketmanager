<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Event;

/**
 * Reads the players of an event.
 */
interface Event_Player_Reader_Interface {
    /**
     * Get players for an event.
     *
     * @param Event        $event Event entity.
     * @param array|string $args  Query arguments.
     * @return array|int
     */
    public function get_players( Event $event, array|string $args = array() ): array|int;
}
