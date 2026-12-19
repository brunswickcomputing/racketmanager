<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition;

/**
 * Maps an event type to the club team type that plays it.
 */
final class Event_Team_Type {
    /**
     * Club team type for an event type; 'LD' events use 'XD' club teams.
     *
     * @param string $event_type Event type code.
     *
     * @return string Club team type code.
     */
    public static function for_event( string $event_type ): string {
        return 'LD' === $event_type ? 'XD' : $event_type;
    }
}
