<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Events;

/**
 * Contract for queuing domain events for asynchronous / background processing.
 */
interface Async_Domain_Event_Queue_Interface {
    /**
     * Enqueue a domain event to be dispatched asynchronously.
     *
     * @param Domain_Event_Interface $event The domain event to queue.
     * @param int                    $delay Optional delay in seconds before execution.
     * @return bool True if successfully enqueued, false otherwise.
     */
    public function enqueue( Domain_Event_Interface $event, int $delay = 0 ): bool;
}
