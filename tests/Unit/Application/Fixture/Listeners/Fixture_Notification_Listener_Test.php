<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Listeners\Fixture_Notification_Listener;
use Racketmanager\Application\Fixture\Ports\Fixture_Notifier_Interface;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Date_Changed_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Approval_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Teams_Determined_Event;
use Racketmanager\Domain\Fixture\Events\Team_Withdrawn_From_Fixture_Event;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Infrastructure\Events\Json_Domain_Event_Serializer;

final class Fixture_Notification_Listener_Test extends TestCase {

    private function listener( Fixture_Notifier_Interface $notifier, ?Fixture $fixture, ?Async_Domain_Event_Queue_Interface $queue = null ): Fixture_Notification_Listener {
        $repo = $this->createStub( Fixture_Repository_Interface::class );
        $repo->method( 'find_by_id' )->willReturn( $fixture );
        return new Fixture_Notification_Listener( $notifier, $repo, $queue );
    }

    public function test_teams_determined_sends_next_fixture(): void {
        $fixture  = $this->createStub( Fixture::class );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_next_fixture' )->with( $fixture );
        $this->listener( $notifier, $fixture )( new Fixture_Teams_Determined_Event( 5, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_date_changed_sends_date_change(): void {
        $fixture  = $this->createStub( Fixture::class );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_date_change' )->with( $fixture );
        $this->listener( $notifier, $fixture )( new Fixture_Date_Changed_Event( 5, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_result_chased_passes_legacy_args(): void {
        $fixture  = $this->createStub( Fixture::class );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_chase_result' )->with(
            $fixture,
            array(
                'time_period' => '2 days',
                'timeout'     => '5',
                'penalty'     => '1',
                'from_email'  => 'a@b.c',
            )
        );
        $this->listener( $notifier, $fixture )( new Fixture_Result_Chased_Event( 5, 'a@b.c', '2 days', '5', '1', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_result_chased_without_time_period_uses_false(): void {
        $fixture  = $this->createStub( Fixture::class );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_chase_result' )->with(
            $fixture,
            $this->callback( fn( array $a ) => false === $a['time_period'] )
        );
        $this->listener( $notifier, $fixture )( new Fixture_Result_Chased_Event( 5, 'a@b.c', null, null, null, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_approval_chased_override_sets_msg_end(): void {
        $fixture  = $this->createStub( Fixture::class );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_chase_approval' )->with(
            $fixture,
            $this->callback( fn( array $a ) => 'complete' === ( $a['msg_end'] ?? null ) && 'a@b.c' === $a['from_email'] )
        );
        $this->listener( $notifier, $fixture )( new Fixture_Result_Approval_Chased_Event( 5, 'a@b.c', null, null, null, true, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_approval_chased_without_override_has_no_msg_end(): void {
        $fixture  = $this->createStub( Fixture::class );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_chase_approval' )->with(
            $fixture,
            $this->callback( fn( array $a ) => ! array_key_exists( 'msg_end', $a ) )
        );
        $this->listener( $notifier, $fixture )( new Fixture_Result_Approval_Chased_Event( 5, 'a@b.c', null, null, null, false, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_missing_fixture_sends_nothing(): void {
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->never() )->method( $this->anything() );
        $this->listener( $notifier, null )( new Fixture_Date_Changed_Event( 5, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_invoke_enqueues_when_queue_available_and_does_not_send(): void {
        $event    = new Fixture_Date_Changed_Event( 5, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $queue    = $this->createMock( Async_Domain_Event_Queue_Interface::class );
        $queue->expects( $this->once() )->method( 'enqueue' )->with( $event );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->never() )->method( $this->anything() );
        $this->listener( $notifier, $this->createStub( Fixture::class ), $queue )( $event );
    }

    public function test_team_withdrawn_sends_team_withdrawal_with_team_id(): void {
        $fixture  = $this->createStub( Fixture::class );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_team_withdrawal' )->with( $fixture, 77 );
        $this->listener( $notifier, $fixture )( new Team_Withdrawn_From_Fixture_Event( 5, 77, '', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_team_withdrawn_passes_actor_name_to_notifier(): void {
        $fixture  = $this->createStub( Fixture::class );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_team_withdrawal' )->with( $fixture, 77, 'Jane Admin' );
        $this->listener( $notifier, $fixture )( new Team_Withdrawn_From_Fixture_Event( 5, 77, 'Jane Admin', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_team_withdrawn_for_missing_fixture_sends_nothing(): void {
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->never() )->method( $this->anything() );
        $this->listener( $notifier, null )( new Team_Withdrawn_From_Fixture_Event( 5, 77, '', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_events_round_trip_through_json_serializer(): void {
        $serializer = new Json_Domain_Event_Serializer();
        $events     = array(
            new Fixture_Teams_Determined_Event( 7, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ),
            new Fixture_Date_Changed_Event( 8, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ),
            new Fixture_Result_Chased_Event( 9, 'a@b.c', '2 days', '3', '4', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ),
            new Fixture_Result_Chased_Event( 9, 'a@b.c', null, null, null, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ),
            new Fixture_Result_Approval_Chased_Event( 10, 'a@b.c', null, null, '1', true, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ),
            new Team_Withdrawn_From_Fixture_Event( 11, 12, '', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ),
        );
        foreach ( $events as $event ) {
            $copy = $serializer->deserialize( $serializer->serialize( $event ) );
            $this->assertInstanceOf( $event::class, $copy );
            $this->assertEquals( $event, $copy );
        }
    }
}
