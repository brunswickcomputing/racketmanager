<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Finance\Commands;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Finance\Listeners\Invoice_Cancelled_Listener;
use Racketmanager\Application\Finance\Notifications\Send_Invoice_Cancelled_Email_Handler;
use Racketmanager\Application\Ports\Event_Dispatcher_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Tournament\Notifications\Tournament_Mail_Request;
use Racketmanager\Application\Tournament\Notifications\Tournament_Mail_Subject;
use Racketmanager\Application\Tournament\Ports\Tournament_Notification_Mailer_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Cancelled_Event;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;

final class Invoice_Cancelled_Notification_Test extends TestCase {
    private function event( string $type = 'player' ): Invoice_Cancelled_Event {
        return new Invoice_Cancelled_Event( 5, 12, 7, $type, 'Entry withdrawn', new DateTimeImmutable( '2026-12-22' ) );
    }

    private function handler( ?Player $player, Tournament_Notification_Mailer_Interface $mailer ): Send_Invoice_Cancelled_Email_Handler {
        $players = $this->createStub( Player_Repository_Interface::class );
        $players->method( 'find_by_id' )->willReturn( $player );
        $site = $this->createStub( Site_Info_Interface::class );
        $site->method( 'get_site_name' )->willReturn( 'Club' );
        $site->method( 'get_confirmation_email' )->willReturn( 'sec@example.com' );
        return new Send_Invoice_Cancelled_Email_Handler( $players, $site, $mailer );
    }

    public function test_emails_player_with_reason(): void {
        $player = $this->createStub( Player::class );
        $player->method( 'get_email' )->willReturn( 'p@example.com' );
        $player->method( 'get_fullname' )->willReturn( 'Pat Player' );
        $mailer = $this->createMock( Tournament_Notification_Mailer_Interface::class );
        $mailer->expects( self::once() )->method( 'send' )->with(
            self::callback(
                static fn( Tournament_Mail_Request $r ): bool => Tournament_Mail_Subject::INVOICE_CANCELLED === $r->subject
                    && 'invoice-cancelled' === $r->template
                    && 'Entry withdrawn' === $r->template_args['reason']
                    && str_contains( $r->recipient, 'p@example.com' )
            )
        )->willReturn( true );

        self::assertTrue( $this->handler( $player, $mailer )->handle( $this->event() ) );
    }

    public function test_skips_club_invoices_and_players_without_email(): void {
        $mailer = $this->createMock( Tournament_Notification_Mailer_Interface::class );
        $mailer->expects( self::never() )->method( 'send' );
        self::assertFalse( $this->handler( null, $mailer )->handle( $this->event( 'club' ) ) );
        self::assertFalse( $this->handler( null, $mailer )->handle( $this->event() ) );
    }

    public function test_listener_sends_email_and_fires_action(): void {
        $mailer = $this->createStub( Tournament_Notification_Mailer_Interface::class );
        $events = $this->createMock( Event_Dispatcher_Interface::class );
        $events->expects( self::once() )->method( 'dispatch_action' )->with( 'racketmanager_invoice_cancelled', 5, 12, 7, 'player', 'Entry withdrawn' );
        $listener = new Invoice_Cancelled_Listener( $events, $this->handler( null, $mailer ) );
        $listener( $this->event() );
    }
}
