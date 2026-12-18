<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Listeners;

use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Listeners\Update_League_Standings_Listener;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;

/**
 * @covers \Racketmanager\Application\Fixture\Listeners\Update_League_Standings_Listener
 */
#[AllowMockObjectsWithoutExpectations]
final class Update_League_Standings_Listener_Test extends TestCase {

    public function test_listener_updates_standings_when_requested_with_event_league(): void {
        $standings_service = $this->createMock( Standings_Service_Interface::class );
        $league            = $this->createMock( League::class );

        $standings_service->expects( $this->once() )
            ->method( 'update_standings' )
            ->with( $league, '2026' );

        $listener = new Update_League_Standings_Listener( $standings_service );
        $event    = new Fixture_Result_Finalized_Event(
            fixture_id: 101,
            league_id: 5,
            season: '2026',
            competition_type: null,
            standings_update_requested: true,
            league: $league,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );
    }

    public function test_listener_updates_standings_when_requested_with_repository_lookup(): void {
        $standings_service = $this->createMock( Standings_Service_Interface::class );
        $league_repository = $this->createMock( League_Repository_Interface::class );
        $league            = $this->createMock( League::class );

        $league_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 5 )
            ->willReturn( $league );

        $standings_service->expects( $this->once() )
            ->method( 'update_standings' )
            ->with( $league, '2026' );

        $listener = new Update_League_Standings_Listener( $standings_service, $league_repository );
        $event    = new Fixture_Result_Finalized_Event(
            fixture_id: 102,
            league_id: 5,
            season: '2026',
            competition_type: null,
            standings_update_requested: true,
            league: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );
    }

    public function test_listener_skips_when_standings_update_not_requested(): void {
        $standings_service = $this->createMock( Standings_Service_Interface::class );
        $standings_service->expects( $this->never() )
            ->method( 'update_standings' );

        $listener = new Update_League_Standings_Listener( $standings_service );
        $event    = new Fixture_Result_Finalized_Event(
            fixture_id: 103,
            league_id: 5,
            season: '2026',
            competition_type: null,
            standings_update_requested: false,
            league: $this->createMock( League::class ),
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );
    }

    public function test_listener_throws_logic_exception_when_standings_service_missing_and_requested(): void {
        $listener = new Update_League_Standings_Listener( null );
        $event    = new Fixture_Result_Finalized_Event(
            fixture_id: 104,
            league_id: 5,
            season: '2026',
            competition_type: null,
            standings_update_requested: true,
            league: $this->createMock( League::class ),
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $this->expectException( LogicException::class );
        $this->expectExceptionMessage( 'Standings_Service has not been configured.' );

        $listener( $event );
    }

    public function test_listener_skips_when_league_cannot_be_resolved(): void {
        $standings_service = $this->createMock( Standings_Service_Interface::class );
        $standings_service->expects( $this->never() )
            ->method( 'update_standings' );

        $league_repository = $this->createMock( League_Repository_Interface::class );
        $league_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 999 )
            ->willReturn( null );

        $listener = new Update_League_Standings_Listener( $standings_service, $league_repository );
        $event    = new Fixture_Result_Finalized_Event(
            fixture_id: 105,
            league_id: 999,
            season: '2026',
            competition_type: null,
            standings_update_requested: true,
            league: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );
    }
}
