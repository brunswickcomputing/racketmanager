<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Events;

use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Domain_Event_Interface;

/**
 * WordPress background queue adapter using Action Scheduler or WP-Cron.
 */
final class Wordpress_Async_Domain_Event_Queue implements Async_Domain_Event_Queue_Interface {
    public const string ACTION_HOOK = 'racketmanager_async_domain_event';

    /**
     * @param Domain_Event_Dispatcher_Interface $dispatcher Synchronous dispatcher used when executing queued events.
     */
    public function __construct(
        private readonly Domain_Event_Dispatcher_Interface $dispatcher
    ) {}

    /**
     * Register the WordPress action hook for async event execution.
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( self::ACTION_HOOK, [ $this, 'process_async_event' ], 10, 1 );
    }

    /**
     * Enqueue a domain event to be dispatched asynchronously.
     *
     * @param Domain_Event_Interface $event The domain event to queue.
     * @param int                    $delay Delay in seconds.
     * @return bool True if enqueued, false otherwise.
     */
    public function enqueue( Domain_Event_Interface $event, int $delay = 0 ): bool {
        $serialized = serialize( $event );

        if ( function_exists( 'as_enqueue_async_action' ) ) {
            if ( $delay > 0 && function_exists( 'as_schedule_single_action' ) ) {
                as_schedule_single_action( time() + $delay, self::ACTION_HOOK, [ 'event' => $serialized ] );
            } else {
                as_enqueue_async_action( self::ACTION_HOOK, [ 'event' => $serialized ] );
            }
            return true;
        }

        if ( function_exists( 'wp_schedule_single_event' ) ) {
            $timestamp = time() + max( 0, $delay );
            wp_schedule_single_event( $timestamp, self::ACTION_HOOK, [ 'event' => $serialized ] );
            return true;
        }

        // Fallback: If no background queue runtime is active, execute synchronously.
        $this->dispatcher->dispatch( $event );
        return true;
    }

    /**
     * Process an async event dispatched by Action Scheduler or WP-Cron.
     *
     * @param string|array<string, mixed> $payload Serialized event or args array.
     * @return void
     */
    public function process_async_event( mixed $payload ): void {
        $serialized = is_array( $payload ) && isset( $payload['event'] ) ? $payload['event'] : $payload;

        if ( ! is_string( $serialized ) ) {
            return;
        }

        $event = @unserialize( $serialized, [ 'allowed_classes' => true ] );

        if ( $event instanceof Domain_Event_Interface ) {
            $this->dispatcher->dispatch( $event );
        }
    }
}
