<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Events;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use WP_Error;
use Racketmanager\Domain\Events\Abstract_Domain_Event;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Infrastructure\Events\Wordpress_Async_Domain_Event_Queue;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;

require_once __DIR__ . '/../../../wp-stubs.php';

/**
 * Concrete domain event implementation for testing async queue serialization and execution.
 */
final readonly class Test_Async_Domain_Event extends Abstract_Domain_Event {
    /**
     * @param string $id Event ID.
     * @param int    $value Event value.
     */
    public function __construct(
        public string $id,
        public int $value
    ) {
        parent::__construct();
    }
}

// phpcs:disable WordPress.WP.CapitalPDangit.MisspelledClassName -- Existing class name kept for backward compatibility.
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test helper event declared alongside test case.
#[AllowMockObjectsWithoutExpectations]
final class Wordpress_Async_Domain_Event_Queue_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_stubs_added_actions']     = [];
        $GLOBALS['wp_scheduled_events']         = [];
        $GLOBALS['as_enqueued_async_actions']   = [];
        $GLOBALS['as_scheduled_single_actions'] = [];
        unset(
            $GLOBALS['wp_stubs_as_enqueue_async_action_callback'],
            $GLOBALS['wp_stubs_as_schedule_single_action_callback'],
            $GLOBALS['wp_stubs_schedule_single_event_callback']
        );
    }

    protected function tearDown(): void {
        unset(
            $GLOBALS['wp_stubs_as_enqueue_async_action_callback'],
            $GLOBALS['wp_stubs_as_schedule_single_action_callback'],
            $GLOBALS['wp_stubs_schedule_single_event_callback'],
            $GLOBALS['as_enqueued_async_actions'],
            $GLOBALS['as_scheduled_single_actions']
        );
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_implements_async_domain_event_queue_interface(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $queue      = new Wordpress_Async_Domain_Event_Queue( $dispatcher );

        self::assertInstanceOf( Async_Domain_Event_Queue_Interface::class, $queue );
    }

    public function test_register_hooks_registers_action_scheduler_or_cron_action(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $queue      = new Wordpress_Async_Domain_Event_Queue( $dispatcher );

        $queue->register_hooks();

        self::assertArrayHasKey( Wordpress_Async_Domain_Event_Queue::ACTION_HOOK, $GLOBALS['wp_stubs_added_actions'] );
        $registered = $GLOBALS['wp_stubs_added_actions'][ Wordpress_Async_Domain_Event_Queue::ACTION_HOOK ];
        self::assertCount( 1, $registered );
        self::assertSame( [ $queue, 'process_async_event' ], $registered[0]['callback'] );
        self::assertSame( 10, $registered[0]['priority'] );
        self::assertSame( 1, $registered[0]['accepted_args'] );
    }

    public function test_enqueue_via_action_scheduler_without_delay(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $event = new Test_Async_Domain_Event( 'evt-123', 42 );

        $result = $queue->enqueue( $event, 0 );

        self::assertTrue( $result );
        self::assertCount( 1, $GLOBALS['as_enqueued_async_actions'] );
        self::assertEmpty( $GLOBALS['as_scheduled_single_actions'] ?? [] );
        self::assertEmpty( $GLOBALS['wp_scheduled_events'] );

        $enqueued = $GLOBALS['as_enqueued_async_actions'][0];
        self::assertSame( Wordpress_Async_Domain_Event_Queue::ACTION_HOOK, $enqueued['hook'] );
        self::assertIsArray( $enqueued['args'] );
        self::assertCount( 1, $enqueued['args'] );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
        self::assertEquals( $event, unserialize( $enqueued['args'][0] ) );
    }

    public function test_enqueue_via_action_scheduler_with_delay(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $event = new Test_Async_Domain_Event( 'evt-delayed', 99 );

        $before = time();
        $result = $queue->enqueue( $event, 300 );
        $after  = time();

        self::assertTrue( $result );
        self::assertEmpty( $GLOBALS['as_enqueued_async_actions'] ?? [] );
        self::assertCount( 1, $GLOBALS['as_scheduled_single_actions'] );
        self::assertEmpty( $GLOBALS['wp_scheduled_events'] );

        $scheduled = $GLOBALS['as_scheduled_single_actions'][0];
        self::assertSame( Wordpress_Async_Domain_Event_Queue::ACTION_HOOK, $scheduled['hook'] );
        self::assertGreaterThanOrEqual( $before + 300, $scheduled['timestamp'] );
        self::assertLessThanOrEqual( $after + 300, $scheduled['timestamp'] );
        self::assertCount( 1, $scheduled['args'] );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
        self::assertEquals( $event, unserialize( $scheduled['args'][0] ) );
    }

    public function test_enqueue_falls_back_to_wp_cron_when_action_scheduler_fails(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $GLOBALS['wp_stubs_as_enqueue_async_action_callback'] = static fn(): int => 0;

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $event = new Test_Async_Domain_Event( 'evt-as-failure', 88 );

        $result = $queue->enqueue( $event, 0 );

        self::assertTrue( $result );
        self::assertCount( 1, $GLOBALS['wp_scheduled_events'] );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
        self::assertEquals( $event, unserialize( $GLOBALS['wp_scheduled_events'][0]['args'][0] ) );
    }

    public function test_enqueue_falls_back_to_wp_cron_when_delayed_action_scheduler_scheduling_fails(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $GLOBALS['wp_stubs_as_schedule_single_action_callback'] = static fn(): int => 0;

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $event = new Test_Async_Domain_Event( 'evt-delayed-as-failure', 89 );

        $result = $queue->enqueue( $event, 300 );

        self::assertTrue( $result );
        self::assertEmpty( $GLOBALS['as_enqueued_async_actions'] );
        self::assertEmpty( $GLOBALS['as_scheduled_single_actions'] );
        self::assertCount( 1, $GLOBALS['wp_scheduled_events'] );
        self::assertSame( Wordpress_Async_Domain_Event_Queue::ACTION_HOOK, $GLOBALS['wp_scheduled_events'][0]['hook'] );
        self::assertCount( 1, $GLOBALS['wp_scheduled_events'][0]['args'] );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
        self::assertEquals( $event, unserialize( $GLOBALS['wp_scheduled_events'][0]['args'][0] ) );
    }

    public function test_enqueue_falls_back_to_sync_dispatch_when_wp_cron_fails(): void {
        $event      = new Test_Async_Domain_Event( 'evt-cron-failure', 72 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $GLOBALS['wp_stubs_as_enqueue_async_action_callback'] = static fn(): int => 0;
        $GLOBALS['wp_stubs_schedule_single_event_callback'] = static fn(): bool => false;

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );

        $result = $queue->enqueue( $event, 0 );

        self::assertTrue( $result );
        self::assertEmpty( $GLOBALS['wp_scheduled_events'] );
    }

    public function test_enqueue_falls_back_to_sync_dispatch_when_wp_cron_returns_wp_error(): void {
        $event      = new Test_Async_Domain_Event( 'evt-cron-wp-error', 73 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $GLOBALS['wp_stubs_as_enqueue_async_action_callback'] = static fn(): int => 0;
        $GLOBALS['wp_stubs_schedule_single_event_callback'] = static fn(): WP_Error => new WP_Error( 'schedule_failed', 'Unable to schedule event.' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );

        $result = $queue->enqueue( $event, 0 );

        self::assertTrue( $result );
        self::assertEmpty( $GLOBALS['wp_scheduled_events'] );
    }

    public function test_round_trip_scheduled_via_action_scheduler_and_dispatched_via_hook_semantics(): void {
        $event      = new Test_Async_Domain_Event( 'evt-roundtrip-as', 101 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $queue->enqueue( $event, 0 );

        self::assertCount( 1, $GLOBALS['as_enqueued_async_actions'] );
        $captured_args = $GLOBALS['as_enqueued_async_actions'][0]['args'];

        // Action Scheduler dispatches via do_action_ref_array($hook, array_values($args)).
        call_user_func_array( [ $queue, 'process_async_event' ], array_values( $captured_args ) );
    }

    public function test_round_trip_scheduled_via_wp_cron_and_dispatched_via_hook_semantics(): void {
        $event      = new Test_Async_Domain_Event( 'evt-roundtrip-cron', 202 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $GLOBALS['wp_stubs_as_schedule_single_action_callback'] = static fn(): int => 0;

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $queue->enqueue( $event, 60 );

        self::assertCount( 1, $GLOBALS['wp_scheduled_events'] );
        $captured_args = $GLOBALS['wp_scheduled_events'][0]['args'];

        // WP-Cron passes $v['args'] directly to do_action_ref_array.
        // If $args was associative, PHP 8 would treat string keys as named parameters and fatal.
        // With positional args, this invokes smoothly without named-parameter mismatches.
        call_user_func_array( [ $queue, 'process_async_event' ], $captured_args );
    }

    public function test_enqueue_falls_back_to_synchronous_dispatch_when_no_background_runtime_available(): void {
        $event      = new Test_Async_Domain_Event( 'evt-sync-fallback', 77 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $GLOBALS['wp_stubs_as_enqueue_async_action_callback'] = static fn(): int => 0;
        $GLOBALS['wp_stubs_schedule_single_event_callback'] = static fn(): bool => false;

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );

        $result = $queue->enqueue( $event, 0 );

        self::assertTrue( $result );
        self::assertEmpty( $GLOBALS['as_enqueued_async_actions'] ?? [] );
        self::assertEmpty( $GLOBALS['as_scheduled_single_actions'] ?? [] );
        self::assertEmpty( $GLOBALS['wp_scheduled_events'] );
    }

    public function test_process_async_event_with_array_payload_dispatches_event(): void {
        $event      = new Test_Async_Domain_Event( 'evt-process-array', 10 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $queue->process_async_event( [ 'event' => serialize( $event ) ] );
    }

    public function test_process_async_event_with_raw_string_payload_dispatches_event(): void {
        $event      = new Test_Async_Domain_Event( 'evt-process-string', 20 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $queue->process_async_event( serialize( $event ) );
    }

    public function test_process_async_event_ignores_invalid_payload_types(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );

        $queue->process_async_event( null );
        $queue->process_async_event( 12345 );
        $queue->process_async_event( false );
        $queue->process_async_event( new stdClass() );
        $queue->process_async_event( [ 'other_key' => 'not_event' ] );
    }

    public function test_process_async_event_ignores_non_domain_event_serialized_payloads(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $queue->process_async_event( [ 'event' => serialize( new stdClass() ) ] );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $queue->process_async_event( [ 'event' => serialize( [ 'key' => 'value' ] ) ] );
        $queue->process_async_event( [ 'event' => 'not-valid-serialized-string' ] );
    }

    public function test_registered_async_handler_is_invoked_directly_on_process_async_event(): void {
        $event      = new Test_Async_Domain_Event( 'evt-direct-handler', 300 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue           = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $handled_events  = [];
        $queue->register_async_handler(
            Test_Async_Domain_Event::class,
            function ( Test_Async_Domain_Event $e ) use ( &$handled_events ): void {
                $handled_events[] = $e;
            }
        );

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $queue->process_async_event( serialize( $event ) );

        self::assertCount( 1, $handled_events );
        self::assertSame( 'evt-direct-handler', $handled_events[0]->id );
        self::assertSame( 300, $handled_events[0]->value );
    }

    public function test_registered_async_handler_is_invoked_directly_on_synchronous_fallback(): void {
        $event      = new Test_Async_Domain_Event( 'evt-fallback-direct', 400 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $GLOBALS['wp_stubs_as_enqueue_async_action_callback'] = static fn(): int => 0;
        $GLOBALS['wp_stubs_schedule_single_event_callback']   = static fn(): bool => false;

        $queue          = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $handled_events = [];
        $queue->register_async_handler(
            Test_Async_Domain_Event::class,
            function ( Test_Async_Domain_Event $e ) use ( &$handled_events ): void {
                $handled_events[] = $e;
            }
        );

        $result = $queue->enqueue( $event, 0 );

        self::assertTrue( $result );
        self::assertCount( 1, $handled_events );
        self::assertSame( 'evt-fallback-direct', $handled_events[0]->id );
        self::assertSame( 400, $handled_events[0]->value );
    }
}
