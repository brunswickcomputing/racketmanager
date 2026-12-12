<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Event;

/**
 * Reads the matches of an event.
 */
interface Event_Match_Reader_Interface {
    /**
     * Get matches for an event.
     *
     * @param Event $event      Event entity.
     * @param array $match_args Match query arguments.
     * @return array|int
     */
    public function get_matches( Event $event, array $match_args = array() ): array|int;
}
