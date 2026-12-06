<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Events;

use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Shared\Serialized_Column;

// phpcs:disable WordPress.WP.CapitalPDangit.MisspelledClassName -- Existing class name kept for backward compatibility.
/**
 * WordPress background queue adapter using Action Scheduler or WP-Cron.
 */
final class Wordpress_Async_Domain_Event_Queue implements Async_Domain_Event_Queue_Interface {
    public const string ACTION_HOOK = 'racketmanager_async_domain_event';

    /**
     * Dedicated event handlers mapped by domain event class name.
     *
     * @var array<class-string<Domain_Event_Interface>, callable(Domain_Event_Interface): void>
     */
    private array $handlers = [];

    /**
     * @param Domain_Event_Dispatcher_Interface $dispatcher Synchronous dispatcher used when executing unmapped queued events.
     */
    public function __construct(
        private readonly Domain_Event_Dispatcher_Interface $dispatcher
    ) {}

    /**
     * Register a dedicated handler callable for an event class when processed asynchronously or via sync fallback.
     *
     * @param string   $event_class The event class name.
     * @param callable $handler     The handler callable receiving the domain event.
     * @return void
     */
    public function register_async_handler( string $event_class, callable $handler ): void {
        $this->handlers[ $event_class ] = $handler;
    }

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
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- PHP serialization required to preserve polymorphic Domain_Event_Interface instances across background runners.
        $serialized = serialize( $event );

        if ( $this->enqueue_via_action_scheduler( $serialized, $delay ) ) {
            return true;
        }

        if ( $this->enqueue_via_wp_cron( $serialized, $delay ) ) {
            return true;
        }

        // Fallback: If no background queue runtime is active, execute directly via registered handler or dispatcher.
        $this->execute_event( $event );
        return true;
    }

    /**
     * Attempt to schedule the event using Action Scheduler.
     *
     * @param string $serialized Serialized domain event.
     * @param int    $delay      Delay in seconds.
     * @return bool True if scheduled, false if Action Scheduler is unavailable or scheduling failed.
     */
    private function enqueue_via_action_scheduler( string $serialized, int $delay ): bool {
        if ( ! function_exists( 'as_enqueue_async_action' ) ) {
            return false;
        }

        $args = [ $serialized ];

        if ( $delay > 0 && function_exists( 'as_schedule_single_action' ) ) {
            $action_id = as_schedule_single_action( time() + $delay, self::ACTION_HOOK, $args );
        } else {
            $action_id = as_enqueue_async_action( self::ACTION_HOOK, $args );
        }

        return ! empty( $action_id );
    }

    /**
     * Attempt to schedule the event using WP-Cron.
     *
     * @param string $serialized Serialized domain event.
     * @param int    $delay      Delay in seconds.
     * @return bool True if scheduled, false if WP-Cron is unavailable or scheduling failed.
     */
    private function enqueue_via_wp_cron( string $serialized, int $delay ): bool {
        if ( ! function_exists( 'wp_schedule_single_event' ) ) {
            return false;
        }

        $timestamp = time() + max( 0, $delay );
        $result    = wp_schedule_single_event( $timestamp, self::ACTION_HOOK, [ $serialized ] );

        return false !== $result && ! is_wp_error( $result );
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

        // Safe deserialization of domain events from queue payloads without error suppression notices.
        $event = Serialized_Column::unserialize_safe( $serialized, true );

        if ( $event instanceof Domain_Event_Interface ) {
            $this->execute_event( $event );
        }
    }

    /**
     * Execute an event either by invoking its registered direct async handler or by delegating to the dispatcher.
     *
     * @param Domain_Event_Interface $event The domain event to execute.
     * @return void
     */
    private function execute_event( Domain_Event_Interface $event ): void {
        $event_class = $event::class;

        if ( isset( $this->handlers[ $event_class ] ) ) {
            ( $this->handlers[ $event_class ] )( $event );
            return;
        }

        $this->dispatcher->dispatch( $event );
    }
}
