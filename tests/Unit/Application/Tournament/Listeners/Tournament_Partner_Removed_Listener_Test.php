<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Application\Tournament\Listeners\Tournament_Partner_Removed_Listener;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Partner_Removed_Email_Handler;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;

final class Tournament_Partner_Removed_Listener_Test extends TestCase {
    private function create_handler( ?Player_Repository_Interface $player_repository = null ): Send_Tournament_Partner_Removed_Email_Handler {
        return new Send_Tournament_Partner_Removed_Email_Handler(
            $this->createStub( Tournament_Repository_Interface::class ),
            $player_repository ?? $this->createStub( Player_Repository_Interface::class ),
            $this->createStub( Mailer_Interface::class ),
            $this->createStub( Site_Info_Interface::class ),
            $this->createStub( Template_Renderer_Interface::class )
        );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_do_action_callback'] );
        parent::tearDown();
    }

    public function test_listener_handles_event_synchronously_when_no_queue(): void {
        $player_repository = $this->createMock( Player_Repository_Interface::class );
        $player_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 3 )
            ->willReturn( null );
        $handler = $this->create_handler( $player_repository );
        $event   = new Tournament_Partner_Removed_Event( 1, 2, 3, [ 'Mens Doubles' ], 10.0, array(), null, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        $action_fired = false;
        $GLOBALS['wp_stubs_do_action_callback'] = function ( string $hook, ...$args ) use ( &$action_fired ): void {
            if ( 'racketmanager_tournament_partner_removed' === $hook ) {
                $action_fired = true;
                $this->assertSame( [ 1, 2, 3, [ 'Mens Doubles' ], 10.0 ], $args );
            }
        };

        $listener = new Tournament_Partner_Removed_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher(), $handler );
        $listener( $event );
        $this->assertTrue( $action_fired );
    }

    public function test_listener_enqueues_event_when_queue_provided_and_skips_email_handler(): void {
        $player_repository = $this->createMock( Player_Repository_Interface::class );
        $player_repository->expects( $this->never() )
            ->method( 'find_by_id' );
        $handler = $this->create_handler( $player_repository );
        $queue   = $this->createMock( Async_Domain_Event_Queue_Interface::class );
        $event   = new Tournament_Partner_Removed_Event( 1, 2, 3, [ 'Mens Doubles' ], 10.0, array(), null, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        $queue->expects( $this->once() )
            ->method( 'enqueue' )
            ->with( $event );

        $action_count = 0;
        $GLOBALS['wp_stubs_do_action_callback'] = function ( string $hook ) use ( &$action_count ): void {
            if ( 'racketmanager_tournament_partner_removed' === $hook ) {
                ++$action_count;
            }
        };

        $listener = new Tournament_Partner_Removed_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher(), $handler, $queue );
        $listener( $event );

        $this->assertSame( 1, $action_count );
    }
}
