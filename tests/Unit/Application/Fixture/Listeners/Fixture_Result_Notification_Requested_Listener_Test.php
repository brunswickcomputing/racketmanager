<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Listeners\Fixture_Result_Notification_Requested_Listener;
use Racketmanager\Application\Fixture\Ports\Fixture_Notifier_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Notification_Requested_Event;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;

final class Fixture_Result_Notification_Requested_Listener_Test extends TestCase {

    private function listener( Fixture_Notifier_Interface $notifier, ?Fixture $fixture ): Fixture_Result_Notification_Requested_Listener {
        $repo = $this->createStub( Fixture_Repository_Interface::class );
        $repo->method( 'find_by_id' )->willReturn( $fixture );
        return new Fixture_Result_Notification_Requested_Listener( $notifier, $repo );
    }

    public function test_sends_result_with_actioned_by(): void {
        $fixture  = $this->createStub( Fixture::class );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_result' )->with( $fixture, 'A', 'msg', 'home' );
        $this->listener( $notifier, $fixture )( new Fixture_Result_Notification_Requested_Event( 5, 'A', 'msg', 'home', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_empty_actioned_by_maps_to_false(): void {
        $fixture  = $this->createStub( Fixture::class );
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_result' )->with( $fixture, 'P', '', false );
        $this->listener( $notifier, $fixture )( new Fixture_Result_Notification_Requested_Event( 5, 'P', '', '', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_unknown_fixture_sends_nothing(): void {
        $notifier = $this->createMock( Fixture_Notifier_Interface::class );
        $notifier->expects( $this->never() )->method( 'send_result' );
        $this->listener( $notifier, null )( new Fixture_Result_Notification_Requested_Event( 5, 'P', '', '', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }
}
