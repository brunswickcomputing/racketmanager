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

    /**
     * Register a dedicated handler callable for an event class when processed asynchronously or via sync fallback.
     * If no handler is registered for an event class, the queue will default to dispatching the event through the registered event dispatcher.
     *
     * @param string   $event_class The event class name.
     * @param callable $handler     The handler callable receiving the domain event.
     * @return void
     */
    public function register_async_handler( string $event_class, callable $handler ): void;
}
