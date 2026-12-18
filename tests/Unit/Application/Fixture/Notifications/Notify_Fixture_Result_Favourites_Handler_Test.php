<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Notifications;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Notifications\Notify_Fixture_Result_Favourites_Handler;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Notifier_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;

#[CoversClass( Notify_Fixture_Result_Favourites_Handler::class )]
final class Notify_Fixture_Result_Favourites_Handler_Test extends TestCase {

    public function test_handle_notifies_favourites_when_fixture_valid(): void {
        $fixture_data = (object) [
            'id'        => 601,
            'home_team' => 10,
            'away_team' => 20,
        ];
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 601 )
            ->willReturn( $fixture );

        $notifier->expects( $this->once() )
            ->method( 'notify_favourites' )
            ->with( $fixture );

        $handler = new Notify_Fixture_Result_Favourites_Handler( $notifier, $fixture_repo );
        $event   = new Fixture_Result_Recorded_Event(
            fixture_id: 601,
            league_id: 5,
            season: '2026',
            home_points: 6.0,
            away_points: 2.0,
            winner_id: 10,
            loser_id: 20,
            is_walkover: false,
            sets: [],
            home_team_id: 10,
            away_team_id: 20,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $result = $handler->handle( $event );
        $this->assertTrue( $result );
    }

    public function test_handle_notifies_favourites_on_walkover(): void {
        $fixture_data = (object) [
            'id'        => 602,
            'home_team' => 10,
            'away_team' => 20,
        ];
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 602 )
            ->willReturn( $fixture );

        $notifier->expects( $this->once() )
            ->method( 'notify_favourites' )
            ->with( $fixture );

        $handler = new Notify_Fixture_Result_Favourites_Handler( $notifier, $fixture_repo );
        $event   = new Fixture_Result_Recorded_Event(
            fixture_id: 602,
            league_id: 5,
            season: '2026',
            home_points: 6.0,
            away_points: 0.0,
            winner_id: 10,
            loser_id: 20,
            is_walkover: true,
            sets: [],
            home_team_id: 10,
            away_team_id: 20,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $result = $handler->handle( $event );
        $this->assertTrue( $result );
    }

    public function test_handle_returns_false_when_home_team_is_bye(): void {
        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );
        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $handler = new Notify_Fixture_Result_Favourites_Handler( $notifier, $fixture_repo );
        $event   = new Fixture_Result_Recorded_Event(
            fixture_id: 603,
            league_id: 5,
            season: '2026',
            home_points: 6.0,
            away_points: 0.0,
            winner_id: -1,
            loser_id: 20,
            is_walkover: false,
            sets: [],
            home_team_id: -1,
            away_team_id: 20,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $result = $handler->handle( $event );
        $this->assertFalse( $result );
    }

    public function test_handle_returns_false_when_away_team_is_bye(): void {
        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );
        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $handler = new Notify_Fixture_Result_Favourites_Handler( $notifier, $fixture_repo );
        $event   = new Fixture_Result_Recorded_Event(
            fixture_id: 604,
            league_id: 5,
            season: '2026',
            home_points: 6.0,
            away_points: 0.0,
            winner_id: 10,
            loser_id: -1,
            is_walkover: false,
            sets: [],
            home_team_id: 10,
            away_team_id: -1,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $result = $handler->handle( $event );
        $this->assertFalse( $result );
    }

    public function test_handle_returns_false_when_fixture_not_found(): void {
        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 605 )
            ->willReturn( null );

        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $handler = new Notify_Fixture_Result_Favourites_Handler( $notifier, $fixture_repo );
        $event   = new Fixture_Result_Recorded_Event(
            fixture_id: 605,
            league_id: 5,
            season: '2026',
            home_points: 4.0,
            away_points: 4.0,
            winner_id: null,
            loser_id: null,
            is_walkover: false,
            sets: [],
            home_team_id: 10,
            away_team_id: 20,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $result = $handler->handle( $event );
        $this->assertFalse( $result );
    }

    public function test_handle_returns_false_when_persisted_fixture_has_bye_team(): void {
        $fixture_data = (object) [
            'id'        => 606,
            'home_team' => -1,
            'away_team' => 20,
        ];
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 606 )
            ->willReturn( $fixture );

        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $handler = new Notify_Fixture_Result_Favourites_Handler( $notifier, $fixture_repo );
        $event   = new Fixture_Result_Recorded_Event(
            fixture_id: 606,
            league_id: 5,
            season: '2026',
            home_points: 4.0,
            away_points: 4.0,
            winner_id: null,
            loser_id: null,
            is_walkover: false,
            sets: [],
            home_team_id: 10,
            away_team_id: 20,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $result = $handler->handle( $event );
        $this->assertFalse( $result );
    }
}
