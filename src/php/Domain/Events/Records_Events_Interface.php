<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Events;

/**
 * Contract for entities and aggregates that record domain events.
 */
interface Records_Events_Interface {

    /**
     * Pull all recorded domain events and clear the internal buffer.
     *
     * @return array<int, Domain_Event_Interface>
     */
    public function pull_domain_events(): array;

    /**
     * Check whether there are any recorded domain events.
     *
     * @return bool
     */
    public function has_domain_events(): bool;
}
