<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Tournament\Listeners\Tournament_Partner_Removed_Listener;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Partner_Removed_Email_Handler;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\RacketManager;

final class Tournament_Partner_Removed_Listener_Test extends TestCase {
    private function create_handler(): Send_Tournament_Partner_Removed_Email_Handler {
        return new Send_Tournament_Partner_Removed_Email_Handler(
            $this->createStub( Tournament_Repository_Interface::class ),
            $this->createStub( Player_Repository_Interface::class ),
            $this->createStub( Mailer_Interface::class ),
            $this->createStub( Option_Service::class ),
            $this->createStub( RacketManager::class )
        );
    }

    public function test_listener_handles_event_synchronously_when_no_queue(): void {
        $handler = $this->create_handler();
        $event   = new Tournament_Partner_Removed_Event( 1, 2, 3, [ 'Mens Doubles' ], 10.0 );

        $listener = new Tournament_Partner_Removed_Listener( $handler );
        $listener( $event );
        $this->assertTrue( true );
    }

    public function test_listener_enqueues_event_when_queue_provided(): void {
        $handler = $this->create_handler();
        $queue   = $this->createMock( Async_Domain_Event_Queue_Interface::class );
        $event   = new Tournament_Partner_Removed_Event( 1, 2, 3, [ 'Mens Doubles' ], 10.0 );

        $queue->expects( $this->once() )
            ->method( 'enqueue' )
            ->with( $event );

        $listener = new Tournament_Partner_Removed_Listener( $handler, $queue );
        $listener( $event );
    }
}
