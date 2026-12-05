<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Events;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Infrastructure\Events\Wordpress_Async_Domain_Event_Queue;

final class Wordpress_Async_Domain_Event_Queue_Test extends TestCase {
    public function test_enqueue_schedules_wp_event(): void {
        $event = $this->createMock( Domain_Event_Interface::class );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $result = $queue->enqueue( $event, 60 );

        $this->assertTrue( $result );
    }

    public function test_process_async_event_dispatches_unserialized_event(): void {
        $event = $this->createMock( Domain_Event_Interface::class );
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( $this->once() )
            ->method( 'dispatch' )
            ->with( $this->isInstanceOf( Domain_Event_Interface::class ) );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $queue->process_async_event( [ 'event' => serialize( $event ) ] );
    }

    public function test_process_async_event_ignores_invalid_payload(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( $this->never() )->method( 'dispatch' );

        $queue = new Wordpress_Async_Domain_Event_Queue( $dispatcher );
        $queue->process_async_event( [ 'event' => 'invalid_serialized_string' ] );
        $queue->process_async_event( null );
    }
}
