<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Events;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use WP_Error;
use Racketmanager\Domain\Events\Abstract_Domain_Event;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Domain_Event_Serializer_Interface;
use Racketmanager\Infrastructure\Events\Json_Domain_Event_Serializer;
use Racketmanager\Infrastructure\Events\Wordpress_Async_Domain_Event_Queue;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;

require_once __DIR__ . '/../../../wp-stubs.php';

// phpcs:disable WordPress.WP.CapitalPDangit.MisspelledClassName -- Existing class name kept for backward compatibility.
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test helper event declared alongside test case.
// phpcs:disable WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Testing that queue rejects legacy serialized payloads.
// phpcs:disable WordPress.WP.AlternativeFunctions.json_encode_json_encode,WordPress.PHP.IniSet.Risky,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
/**
 * Concrete domain event implementation for testing async queue serialization and execution.
 */
final readonly class Test_Async_Domain_Event extends Abstract_Domain_Event {
    /**
     * @param string                  $id          Event ID.
     * @param int                     $value       Event value.
     * @param \DateTimeImmutable|null $occurred_on Timestamp.
     */
    public function __construct(
        public string $id,
        public int $value,
        ?\DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on ?? new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }
}

/**
 * Malicious object simulator to prove unserialize is never called.
 */
class Malicious_Probe_Object {
    public static bool $was_woken = false;

    public function __wakeup(): void {
        self::$was_woken = true;
    }
}

#[AllowMockObjectsWithoutExpectations]
final class Wordpress_Async_Domain_Event_Queue_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Json_Domain_Event_Serializer $serializer;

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

        $this->serializer = new Json_Domain_Event_Serializer(
            [
                Test_Async_Domain_Event::class => Test_Async_Domain_Event::class,
            ]
        );
        Malicious_Probe_Object::$was_woken = false;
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
        $queue      = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );

        self::assertInstanceOf( Async_Domain_Event_Queue_Interface::class, $queue );
    }

    public function test_register_hooks_registers_action_scheduler_or_cron_action(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $queue      = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );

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

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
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

        $arg = $enqueued['args'][0];
        self::assertIsString( $arg );
        self::assertStringStartsWith( '{', $arg );
        self::assertStringNotContainsString( 'O:56:"Racketmanager', $arg );

        $reconstituted = $this->serializer->deserialize( $arg );
        self::assertInstanceOf( Test_Async_Domain_Event::class, $reconstituted );
        self::assertEquals( $event, $reconstituted );
    }

    public function test_enqueue_via_action_scheduler_with_delay(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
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

        $reconstituted = $this->serializer->deserialize( $scheduled['args'][0] );
        self::assertInstanceOf( Test_Async_Domain_Event::class, $reconstituted );
        self::assertEquals( $event, $reconstituted );
    }

    public function test_enqueue_falls_back_to_wp_cron_when_action_scheduler_fails(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $GLOBALS['wp_stubs_as_enqueue_async_action_callback'] = static fn(): int => 0;

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
        $event = new Test_Async_Domain_Event( 'evt-as-failure', 88 );

        $result = $queue->enqueue( $event, 0 );

        self::assertTrue( $result );
        self::assertCount( 1, $GLOBALS['wp_scheduled_events'] );

        $cron_arg = $GLOBALS['wp_scheduled_events'][0]['args'][0];
        self::assertIsString( $cron_arg );
        self::assertStringStartsWith( '{', $cron_arg );

        $reconstituted = $this->serializer->deserialize( $cron_arg );
        self::assertInstanceOf( Test_Async_Domain_Event::class, $reconstituted );
        self::assertEquals( $event, $reconstituted );
    }

    public function test_enqueue_falls_back_to_wp_cron_when_action_scheduler_throws(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $GLOBALS['wp_stubs_as_enqueue_async_action_callback'] = static function (): int {
            throw new \RuntimeException( 'args too long' );
        };

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );

        self::assertTrue( $queue->enqueue( new Test_Async_Domain_Event( 'evt-as-throws', 90 ), 0 ) );
        self::assertCount( 1, $GLOBALS['wp_scheduled_events'] );
    }

    public function test_enqueue_falls_back_to_wp_cron_when_delayed_action_scheduler_scheduling_fails(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $GLOBALS['wp_stubs_as_schedule_single_action_callback'] = static fn(): int => 0;

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
        $event = new Test_Async_Domain_Event( 'evt-delayed-as-failure', 89 );

        $result = $queue->enqueue( $event, 300 );

        self::assertTrue( $result );
        self::assertEmpty( $GLOBALS['as_enqueued_async_actions'] );
        self::assertEmpty( $GLOBALS['as_scheduled_single_actions'] );
        self::assertCount( 1, $GLOBALS['wp_scheduled_events'] );
        self::assertSame( Wordpress_Async_Domain_Event_Queue::ACTION_HOOK, $GLOBALS['wp_scheduled_events'][0]['hook'] );
        self::assertCount( 1, $GLOBALS['wp_scheduled_events'][0]['args'] );

        $reconstituted = $this->serializer->deserialize( $GLOBALS['wp_scheduled_events'][0]['args'][0] );
        self::assertInstanceOf( Test_Async_Domain_Event::class, $reconstituted );
        self::assertEquals( $event, $reconstituted );
    }

    public function test_enqueue_falls_back_to_sync_dispatch_when_wp_cron_fails(): void {
        $event      = new Test_Async_Domain_Event( 'evt-cron-failure', 72 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $GLOBALS['wp_stubs_as_enqueue_async_action_callback'] = static fn(): int => 0;
        $GLOBALS['wp_stubs_schedule_single_event_callback']   = static fn(): bool => false;

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );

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
        $GLOBALS['wp_stubs_schedule_single_event_callback']   = static fn(): WP_Error => new WP_Error( 'schedule_failed', 'Unable to schedule event.' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );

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

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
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

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
        $queue->enqueue( $event, 60 );

        self::assertCount( 1, $GLOBALS['wp_scheduled_events'] );
        $captured_args = $GLOBALS['wp_scheduled_events'][0]['args'];

        // WP-Cron passes $v['args'] directly to do_action_ref_array.
        call_user_func_array( [ $queue, 'process_async_event' ], $captured_args );
    }

    public function test_enqueue_falls_back_to_synchronous_dispatch_when_no_background_runtime_available(): void {
        $event      = new Test_Async_Domain_Event( 'evt-sync-fallback', 77 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $GLOBALS['wp_stubs_as_enqueue_async_action_callback'] = static fn(): int => 0;
        $GLOBALS['wp_stubs_schedule_single_event_callback']   = static fn(): bool => false;

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );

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

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
        $json  = $this->serializer->serialize( $event );

        $queue->process_async_event( [ 'event' => $json ] );
    }

    public function test_process_async_event_with_raw_string_payload_dispatches_event(): void {
        $event      = new Test_Async_Domain_Event( 'evt-process-string', 20 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
        $json  = $this->serializer->serialize( $event );

        $queue->process_async_event( $json );
    }

    public function test_process_async_event_with_parsed_payload_array_dispatches_event(): void {
        $event      = new Test_Async_Domain_Event( 'evt-parsed-arr', 25 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
        $json  = $this->serializer->serialize( $event );
        $array = json_decode( $json, true );

        $queue->process_async_event( $array );
    }

    public function test_process_async_event_ignores_invalid_payload_types(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );

        $queue->process_async_event( null );
        $queue->process_async_event( 12345 );
        $queue->process_async_event( false );
        $queue->process_async_event( new stdClass() );
        $queue->process_async_event( [ 'other_key' => 'not_event' ] );
    }

    public function test_process_async_event_ignores_and_does_not_unserialize_php_serialized_payloads(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );

        // Malicious object simulation: must never trigger __wakeup
        $serialized_probe = serialize( new Malicious_Probe_Object() );
        $queue->process_async_event( $serialized_probe );
        $queue->process_async_event( [ 'event' => $serialized_probe ] );

        self::assertFalse( Malicious_Probe_Object::$was_woken, 'Legacy serialized object should not be unserialized by queue.' );

        // Other non-JSON serialized structures
        $queue->process_async_event( [ 'event' => serialize( new stdClass() ) ] );
        $queue->process_async_event( [ 'event' => serialize( [ 'key' => 'value' ] ) ] );
        $queue->process_async_event( [ 'event' => 'not-valid-serialized-string' ] );
    }

    public function test_process_async_event_ignores_unregistered_event_json_envelope(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );

        $unregistered_json = json_encode(
            [
                'event_class'   => 'Some\\Unregistered\\Event',
                'event_version' => 1,
                'occurred_on'   => '2026-12-09T10:00:00+00:00',
                'payload'       => [],
            ]
        );

        $queue->process_async_event( $unregistered_json );
    }

    public function test_registered_async_handler_is_invoked_directly_on_process_async_event(): void {
        $event      = new Test_Async_Domain_Event( 'evt-direct-handler', 300 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue           = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
        $handled_events  = [];
        $queue->register_async_handler(
            Test_Async_Domain_Event::class,
            function ( Test_Async_Domain_Event $e ) use ( &$handled_events ): void {
                $handled_events[] = $e;
            }
        );

        $json = $this->serializer->serialize( $event );
        $queue->process_async_event( $json );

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

        $queue          = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );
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

    public function test_enqueue_falls_back_to_sync_dispatch_and_logs_when_serialization_fails(): void {
        $event      = new Test_Async_Domain_Event( 'evt-encode-fail', 500 );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::once() )
            ->method( 'dispatch' )
            ->with( self::equalTo( $event ) );

        $failing_serializer = $this->createMock( Domain_Event_Serializer_Interface::class );
        $failing_serializer->expects( self::once() )
            ->method( 'serialize' )
            ->willThrowException( new \JsonException( 'Inf and NaN cannot be JSON encoded' ) );

        $log_file = tempnam( sys_get_temp_dir(), 'rm_error_log_' );
        $old_log  = ini_get( 'error_log' );
        ini_set( 'error_log', $log_file );

        try {
            $queue  = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $failing_serializer );
            $result = $queue->enqueue( $event, 0 );

            self::assertTrue( $result );

            $log_contents = file_get_contents( $log_file );
            self::assertStringContainsString( 'Async domain event serialization failed for "Racketmanager\Tests\Unit\Infrastructure\Events\Test_Async_Domain_Event"', $log_contents );
            self::assertStringContainsString( 'Inf and NaN cannot be JSON encoded', $log_contents );
        } finally {
            ini_set( 'error_log', $old_log );
            @unlink( $log_file );
        }
    }

    public function test_process_async_event_sanitizes_event_class_in_logs_and_never_logs_raw_payload(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( self::never() )->method( 'dispatch' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher, $this->serializer );

        $log_file = tempnam( sys_get_temp_dir(), 'rm_error_log_' );
        $old_log  = ini_get( 'error_log' );
        ini_set( 'error_log', $log_file );

        try {
            // Envelope with unsanitized/forged event class containing control characters, newlines, and malicious payload
            $malicious_event_class = "Forged\\Event\r\n[CRITICAL_LOG_INJECTION]\x00;drop table;";
            $secret_payload        = 'VERY_SECRET_CREDIT_CARD_12345';
            $envelope              = json_encode(
                [
                    'event_class'   => $malicious_event_class,
                    'event_version' => 1,
                    'occurred_on'   => '2026-12-09T10:00:00+00:00',
                    'payload'       => [ 'card' => $secret_payload ],
                ]
            );

            $queue->process_async_event( $envelope );

            $log_contents = file_get_contents( $log_file );
            self::assertNotEmpty( $log_contents );

            // Verify event_class was sanitized (only [A-Za-z0-9_\] allowed)
            self::assertStringContainsString( 'Forged\\EventCRITICAL_LOG_INJECTIONdrop_table', str_replace( 'droptable', 'drop_table', $log_contents ) );
            self::assertStringNotContainsString( "\r", $log_contents );
            self::assertStringNotContainsString( "\n[CRITICAL", $log_contents );
            self::assertStringNotContainsString( ';', $log_contents );

            // Verify raw payload was NEVER logged
            self::assertStringNotContainsString( $secret_payload, $log_contents );
        } finally {
            ini_set( 'error_log', $old_log );
            @unlink( $log_file );
        }
    }
}
