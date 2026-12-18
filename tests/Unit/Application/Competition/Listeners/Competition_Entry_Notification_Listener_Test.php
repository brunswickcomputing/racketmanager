<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Listeners\Competition_Entry_Notification_Listener;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Infrastructure\Events\Json_Domain_Event_Serializer;

final class Competition_Entry_Notification_Listener_Test extends TestCase {

    private function event(): Competition_Entry_Submitted_Event {
        return new Competition_Entry_Submitted_Event( 'A <a@b.c>', 'Subject', '<p>Body</p>', array( 'From: x@y.z' ), new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }

    public function test_handle_sends_the_rendered_message_with_same_recipient_subject_and_headers(): void {
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->once() )
            ->method( 'send' )
            ->with( 'A <a@b.c>', 'Subject', '<p>Body</p>', array( 'From: x@y.z' ) );
        ( new Competition_Entry_Notification_Listener( $mailer ) )->handle( $this->event() );
    }

    public function test_invoke_without_queue_sends_synchronously(): void {
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->once() )->method( 'send' );
        ( new Competition_Entry_Notification_Listener( $mailer ) )( $this->event() );
    }

    public function test_invoke_with_queue_enqueues_instead_of_sending(): void {
        $event  = $this->event();
        $queue  = $this->createMock( Async_Domain_Event_Queue_Interface::class );
        $queue->expects( $this->once() )->method( 'enqueue' )->with( $event );
        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( $this->never() )->method( 'send' );
        ( new Competition_Entry_Notification_Listener( $mailer, $queue ) )( $event );
    }

    public function test_event_round_trips_through_json_serializer(): void {
        $serializer = new Json_Domain_Event_Serializer();
        $event      = $this->event();
        $copy       = $serializer->deserialize( $serializer->serialize( $event ) );
        $this->assertEquals( $event, $copy );
    }
}
