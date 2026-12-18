<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Notifications;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Result\Results_Checker;
use Racketmanager\Infrastructure\Wordpress\Notifications\Notification_Service_Fixture_Notifier;
use Racketmanager\Services\Notification\Notification_Service;

final class Notification_Service_Fixture_Notifier_Test extends TestCase {

    public function test_send_result_delegates_with_all_arguments(): void {
        $fixture = $this->createStub( Fixture::class );
        $service = $this->createMock( Notification_Service::class );
        $service->expects( $this->once() )->method( 'send_result_notification' )->with( $fixture, 'C', 'msg', false );
        ( new Notification_Service_Fixture_Notifier( $service ) )->send_result( $fixture, 'C', 'msg', false );
    }

    public function test_send_result_passes_actioned_by(): void {
        $fixture = $this->createStub( Fixture::class );
        $service = $this->createMock( Notification_Service::class );
        $service->expects( $this->once() )->method( 'send_result_notification' )->with( $fixture, 'A', 'm', 'away' );
        ( new Notification_Service_Fixture_Notifier( $service ) )->send_result( $fixture, 'A', 'm', 'away' );
    }

    public function test_send_result_error_delegates(): void {
        $fixture = $this->createStub( Fixture::class );
        $checker = $this->createStub( Results_Checker::class );
        $service = $this->createMock( Notification_Service::class );
        $service->expects( $this->once() )->method( 'send_result_error_notification' )->with( $checker, $fixture, 2.0 );
        ( new Notification_Service_Fixture_Notifier( $service ) )->send_result_error( $checker, $fixture, 2.0 );
    }
}
