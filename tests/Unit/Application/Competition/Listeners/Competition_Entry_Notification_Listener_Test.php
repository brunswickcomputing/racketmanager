<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Listeners\Competition_Entry_Notification_Listener;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\Logger_Interface;
use Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Infrastructure\Events\Json_Domain_Event_Serializer;

final class Competition_Entry_Notification_Listener_Test extends TestCase {

    private function event( string $recipient = 'A <a@b.c>' ): Competition_Entry_Submitted_Event {
        return new Competition_Entry_Submitted_Event( $recipient, 'Subject', '<p>Body</p>', array( 'From: x@y.z' ), new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }

    public function test_handle_sends_the_rendered_message_with_same_recipient_subject_and_headers(): void {
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->with( 'A <a@b.c>', 'Subject', '<p>Body</p>', array( 'From: x@y.z' ) )
            ->willReturn( true );
        $logger = $this->createMock( Logger_Interface::class );
        $logger->expects( $this->never() )->method( 'error' );
        ( new Competition_Entry_Notification_Listener( $mailer, $logger ) )->handle( $this->event() );
    }

    public function test_handle_logs_safe_context_when_send_fails(): void {
        $mailer = $this->createStub( Mailer_Interface::class );
        $mailer->method( 'send' )->willReturn( false );
        $logger = $this->createMock( Logger_Interface::class );
        $logger->expects( $this->once() )
            ->method( 'error' )
            ->with(
                'Competition entry email not sent',
                $this->callback(
                    static fn( array $c ): bool => 'Subject' === $c['subject']
                        && false === $c['recipient_empty']
                        && true === $c['recipient_has_address']
                        && ! str_contains( wp_json_encode( $c ), 'a@b.c' )
                )
            );
        ( new Competition_Entry_Notification_Listener( $mailer, $logger ) )->handle( $this->event() );
    }

    public function test_handle_logs_recipient_without_email_address(): void {
        $mailer = $this->createStub( Mailer_Interface::class );
        $mailer->method( 'send' )->willReturn( false );
        $logger = $this->createMock( Logger_Interface::class );
        $logger->expects( $this->once() )
            ->method( 'error' )
            ->with(
                'Competition entry email not sent',
                $this->callback(
                    static fn( array $c ): bool => false === $c['recipient_empty']
                        && false === $c['recipient_has_address']
                )
            );
        ( new Competition_Entry_Notification_Listener( $mailer, $logger ) )->handle( $this->event( 'A <>' ) );
    }

    public function test_invoke_without_queue_sends_synchronously(): void {
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->once() )->method( 'send' )->willReturn( true );
        ( new Competition_Entry_Notification_Listener( $mailer, $this->createStub( Logger_Interface::class ) ) )( $this->event() );
    }

    public function test_invoke_with_queue_enqueues_instead_of_sending(): void {
        $event  = $this->event();
        $queue  = $this->createMock( Async_Domain_Event_Queue_Interface::class );
        $queue->expects( $this->once() )->method( 'enqueue' )->with( $event );
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->never() )->method( 'send' );
        ( new Competition_Entry_Notification_Listener( $mailer, $this->createStub( Logger_Interface::class ), $queue ) )( $event );
    }

    public function test_event_round_trips_through_json_serializer(): void {
        $serializer = new Json_Domain_Event_Serializer();
        $event      = $this->event();
        $copy       = $serializer->deserialize( $serializer->serialize( $event ) );
        $this->assertEquals( $event, $copy );
    }
}
