<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Event;

/**
 * Resolves the primary league of an event.
 */
interface Event_Primary_League_Interface {
    /**
     * Get primary league ID for an event.
     *
     * @param Event $event Event entity.
     * @return int|null
     */
    public function get_primary_league_id( Event $event ): ?int;
}
