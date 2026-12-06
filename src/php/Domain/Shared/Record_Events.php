<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Shared;

use Racketmanager\Domain\Events\Domain_Event_Interface;

/**
 * Adds domain event recording capabilities to an object.
 *
 * The trait keeps an internal in-memory buffer of recorded events until they are pulled, at which point the buffer is cleared.
 */
trait Record_Events {

    /**
     * Recorded domain events pending dispatch.
     *
     * @var array<int, Domain_Event_Interface>
     */
    private array $domain_events = array();

    /**
     * Record a domain event.
     *
     * @param Domain_Event_Interface $event Event to record.
     */
    public function record_event( Domain_Event_Interface $event ): void {
        $this->domain_events[] = $event;
    }

    /**
     * Pull all recorded domain events and clear the internal buffer.
     *
     * @return array<int, Domain_Event_Interface>
     */
    public function pull_domain_events(): array {
        $events              = $this->domain_events;
        $this->domain_events = array();
        return $events;
    }

    /**
     * Check whether there are any recorded domain events.
     *
     * @return bool
     */
    public function has_domain_events(): bool {
        return ! empty( $this->domain_events );
    }
}
