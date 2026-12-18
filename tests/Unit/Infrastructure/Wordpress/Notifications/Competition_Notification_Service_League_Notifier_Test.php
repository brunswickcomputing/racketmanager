<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Notifications;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Infrastructure\Wordpress\Notifications\Competition_Notification_Service_League_Notifier;
use Racketmanager\Services\Competition\Competition_Notification_Service;

final class Competition_Notification_Service_League_Notifier_Test extends TestCase {

    public function test_delegates_withdrawn_team_notification(): void {
        $league  = $this->createStub( League::class );
        $service = $this->createMock( Competition_Notification_Service::class );
        $service->expects( $this->once() )->method( 'notify_withdrawn_team' )->with( $league, 50, '2026' )->willReturn( true );

        $this->assertTrue( ( new Competition_Notification_Service_League_Notifier( $service ) )->send_team_withdrawn( $league, 50, '2026' ) );
    }
}
