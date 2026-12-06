<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Shared;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Shared\Record_Events;

final class Record_Events_Test extends TestCase {

	private function create_event( string $name = 'test.event' ): Domain_Event_Interface {
		return new class( $name ) implements Domain_Event_Interface {
			public function __construct( private readonly string $name ) {}

			public function get_occurred_on(): DateTimeImmutable {
				return new DateTimeImmutable();
			}

			public function get_event_name(): string {
				return $this->name;
			}
		};
	}

	private function create_record_events_instance(): object {
		return new class() {
			use Record_Events;
		};
	}

	public function test_initial_state_has_no_events(): void {
		$instance = $this->create_record_events_instance();

		$this->assertFalse( $instance->has_domain_events() );
		$this->assertSame( array(), $instance->pull_domain_events() );
	}

	public function test_record_single_event_and_pull(): void {
		$instance = $this->create_record_events_instance();
		$event    = $this->create_event( 'event.one' );

		$instance->record_event( $event );

		$this->assertTrue( $instance->has_domain_events() );

		$events = $instance->pull_domain_events();
		$this->assertCount( 1, $events );
		$this->assertSame( $event, $events[0] );

		$this->assertFalse( $instance->has_domain_events() );
		$this->assertSame( array(), $instance->pull_domain_events() );
	}

	public function test_record_multiple_events_preserves_fifo_order(): void {
		$instance = $this->create_record_events_instance();
		$event1   = $this->create_event( 'event.one' );
		$event2   = $this->create_event( 'event.two' );
		$event3   = $this->create_event( 'event.three' );

		$instance->record_event( $event1 );
		$instance->record_event( $event2 );
		$instance->record_event( $event3 );

		$this->assertTrue( $instance->has_domain_events() );

		$events = $instance->pull_domain_events();
		$this->assertCount( 3, $events );
		$this->assertSame( array( $event1, $event2, $event3 ), $events );
		$this->assertSame( $event1, $events[0] );
		$this->assertSame( $event2, $events[1] );
		$this->assertSame( $event3, $events[2] );

		$this->assertFalse( $instance->has_domain_events() );
	}

	public function test_buffer_reuse_after_pull(): void {
		$instance = $this->create_record_events_instance();
		$event1   = $this->create_event( 'event.first' );
		$event2   = $this->create_event( 'event.second' );

		$instance->record_event( $event1 );
		$this->assertTrue( $instance->has_domain_events() );

		$pulled1 = $instance->pull_domain_events();
		$this->assertSame( array( $event1 ), $pulled1 );
		$this->assertFalse( $instance->has_domain_events() );

		$instance->record_event( $event2 );
		$this->assertTrue( $instance->has_domain_events() );

		$pulled2 = $instance->pull_domain_events();
		$this->assertSame( array( $event2 ), $pulled2 );
		$this->assertFalse( $instance->has_domain_events() );
	}
}
