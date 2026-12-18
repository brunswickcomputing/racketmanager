<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\League\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\League\Listeners\League_Team_Withdrawn_Listener;
use Racketmanager\Application\League\Ports\League_Notifier_Interface;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\League\Events\League_Team_Withdrawn_Event;

final class League_Team_Withdrawn_Listener_Test extends TestCase {

    public function test_sends_withdrawn_notification(): void {
        $league  = $this->createStub( League::class );
        $leagues = $this->createMock( League_Repository_Interface::class );
        $leagues->expects( $this->once() )->method( 'find_by_id' )->with( 5 )->willReturn( $league );
        $notifier = $this->createMock( League_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'send_team_withdrawn' )->with( $league, 50, '2026' );

        ( new League_Team_Withdrawn_Listener( $notifier, $leagues ) )( new League_Team_Withdrawn_Event( 5, 50, '2026', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_sends_nothing_when_league_missing(): void {
        $leagues = $this->createStub( League_Repository_Interface::class );
        $leagues->method( 'find_by_id' )->willReturn( null );
        $notifier = $this->createMock( League_Notifier_Interface::class );
        $notifier->expects( $this->never() )->method( 'send_team_withdrawn' );

        ( new League_Team_Withdrawn_Listener( $notifier, $leagues ) )( new League_Team_Withdrawn_Event( 5, 50, '2026', new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }
}
