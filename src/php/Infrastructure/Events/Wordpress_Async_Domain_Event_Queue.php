<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Events;

use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Events\Domain_Event_Serializer_Interface;
use Throwable;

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

    private readonly Domain_Event_Serializer_Interface $serializer;

    /**
     * @param Domain_Event_Dispatcher_Interface      $dispatcher Synchronous dispatcher used when executing unmapped queued events.
     * @param Domain_Event_Serializer_Interface|null $serializer Serializer used to encode/decode events to/from JSON.
     */
    public function __construct(
        private readonly Domain_Event_Dispatcher_Interface $dispatcher,
        ?Domain_Event_Serializer_Interface $serializer = null,
    ) {
        $this->serializer = $serializer ?? new Json_Domain_Event_Serializer();
    }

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
        try {
            $serialized = $this->serializer->serialize( $event );
        } catch ( Throwable $e ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational logging when event serialization fails.
            error_log( sprintf( 'Async domain event serialization failed for "%s": %s', $this->sanitize_log_event_class( $event::class ), $e->getMessage() ) );
            // Fallback: execute synchronously so the event is not lost.
            $this->execute_event( $event );
            return true;
        }

        if ( $this->try_schedule( fn(): bool => $this->enqueue_via_action_scheduler( $serialized, $delay ), $event ) ) {
            return true;
        }

        if ( $this->try_schedule( fn(): bool => $this->enqueue_via_wp_cron( $serialized, $delay ), $event ) ) {
            return true;
        }

        // Fallback: If no background queue runtime is active, execute directly via registered handler or dispatcher.
        $this->execute_event( $event );
        return true;
    }

    /**
     * Run a scheduling attempt, treating exceptions (e.g. oversized args) as a failed attempt.
     *
     * @param callable               $attempt Scheduling attempt.
     * @param Domain_Event_Interface $event   Event being queued.
     * @return bool True if scheduled.
     */
    private function try_schedule( callable $attempt, Domain_Event_Interface $event ): bool {
        try {
            return (bool) $attempt();
        } catch ( Throwable $e ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational logging when scheduling fails.
            error_log( sprintf( 'Async domain event scheduling failed for "%s": %s', $this->sanitize_log_event_class( $event::class ), $e->getMessage() ) );
            return false;
        }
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
     * @param mixed $payload Serialized event JSON string or args array containing JSON.
     * @return void
     */
    public function process_async_event( mixed $payload ): void {
        $data = is_array( $payload ) && isset( $payload['event'] ) ? $payload['event'] : $payload;

        if ( is_array( $data ) && isset( $data['event_class'] ) ) {
            $event = $this->serializer->deserialize( $data );
            if ( $event instanceof Domain_Event_Interface ) {
                $this->execute_event( $event );
            } else {
                $event_class = is_string( $data['event_class'] ) ? $this->sanitize_log_event_class( $data['event_class'] ) : 'unknown';
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational logging for unmapped async events.
                error_log( sprintf( 'Async domain event execution failed: could not deserialize payload for event class "%s".', $event_class ) );
            }
            return;
        }

        if ( ! is_string( $data ) ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational logging for rejected payloads.
            error_log( sprintf( 'Async domain event rejected: unexpected payload type "%s".', get_debug_type( $data ) ) );
            return;
        }

        $trimmed = trim( $data );
        if ( '' === $trimmed ) {
            return;
        }

        if ( ! str_starts_with( $trimmed, '{' ) ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational logging for non-JSON payloads.
            error_log( 'Async domain event rejected: payload is not a valid JSON string envelope.' );
            return;
        }

        $event = $this->serializer->deserialize( $trimmed );
        if ( $event instanceof Domain_Event_Interface ) {
            $this->execute_event( $event );
            return;
        }

        // Could not deserialize into domain event - safely extract event_class if present without logging raw payload.
        $event_class = 'unknown';
        $decoded     = json_decode( $trimmed, true );
        if ( is_array( $decoded ) && isset( $decoded['event_class'] ) && is_string( $decoded['event_class'] ) ) {
            $event_class = $this->sanitize_log_event_class( $decoded['event_class'] );
        }

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational logging for deserialization failure.
        error_log( sprintf( 'Async domain event execution failed: could not deserialize JSON envelope for event class "%s".', $event_class ) );
    }

    /**
     * Sanitize and truncate untrusted event class strings before writing to logs.
     *
     * @param string $event_class Untrusted event class name.
     * @return string Sanitized and truncated class name.
     */
    private function sanitize_log_event_class( string $event_class ): string {
        $sanitized = preg_replace( '/[^A-Za-z0-9_\\\\]/', '', $event_class ) ?? '';
        return substr( $sanitized, 0, 120 );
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
