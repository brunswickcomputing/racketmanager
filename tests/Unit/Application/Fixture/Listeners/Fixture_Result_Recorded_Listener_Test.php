<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Listeners;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Listeners\Fixture_Result_Recorded_Listener;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Notifier_Interface;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;

#[CoversClass( Fixture_Result_Recorded_Listener::class )]
final class Fixture_Result_Recorded_Listener_Test extends TestCase {

    private array $actions = [];

    protected function setUp(): void {
        parent::setUp();
        $this->actions = [];
        $GLOBALS['wp_stubs_do_action_callback'] = function ( string $hook, ...$args ): void {
            $this->actions[ $hook ][] = $args;
        };
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_do_action_callback'] );
        parent::tearDown();
    }

    public function test_listener_fires_racketmanager_fixture_result_recorded_action(): void {
        $listener = new Fixture_Result_Recorded_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $event    = new Fixture_Result_Recorded_Event(
            fixture_id: 401,
            league_id: 8,
            season: '2026',
            home_points: 6.0,
            away_points: 2.0,
            winner_id: 15,
            loser_id: 16,
            is_walkover: false,
            sets: [ [ 'home' => 6, 'away' => 4 ] ],
            home_team_id: null,
            away_team_id: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );

        $this->assertArrayHasKey( 'racketmanager_fixture_result_recorded', $this->actions );
        $this->assertCount( 1, $this->actions['racketmanager_fixture_result_recorded'] );
        $this->assertSame(
            [ 401, 8, '2026', 6.0, 2.0, 15, 16, false, [ [ 'home' => 6, 'away' => 4 ] ] ],
            $this->actions['racketmanager_fixture_result_recorded'][0]
        );
    }

    public function test_listener_invoked_via_dispatcher(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $listener   = new Fixture_Result_Recorded_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $dispatcher->subscribe( Fixture_Result_Recorded_Event::class, $listener );

        $dispatcher->dispatch(
            new Fixture_Result_Recorded_Event(
                fixture_id: 403,
                league_id: 9,
                season: '2026',
                home_points: 4.0,
                away_points: 4.0,
                winner_id: null,
                loser_id: null,
                is_walkover: false,
                sets: [],
                home_team_id: null,
                away_team_id: null,
                occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
            )
        );

        $this->assertArrayHasKey( 'racketmanager_fixture_result_recorded', $this->actions );
        $this->assertSame(
            [ 403, 9, '2026', 4.0, 4.0, null, null, false, [] ],
            $this->actions['racketmanager_fixture_result_recorded'][0]
        );
    }

    public function test_listener_notifies_favourites_when_collaborators_present(): void {
        $fixture_data = (object) [
            'id'        => 404,
            'home_team' => 10,
            'away_team' => 20,
        ];
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 404 )
            ->willReturn( $fixture );

        $notifier->expects( $this->once() )
            ->method( 'notify_favourites' )
            ->with( $fixture );

        $listener = new Fixture_Result_Recorded_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher(), $notifier, $fixture_repo );
        $event    = new Fixture_Result_Recorded_Event(
            fixture_id: 404,
            league_id: 9,
            season: '2026',
            home_points: 6.0,
            away_points: 2.0,
            home_team_id: 10,
            away_team_id: 20,
            winner_id: null,
            loser_id: null,
            is_walkover: false,
            sets: array(),
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );
    }

    public function test_listener_suppresses_notifications_when_event_team_is_bye(): void {
        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );
        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $listener = new Fixture_Result_Recorded_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher(), $notifier, $fixture_repo );
        $event    = new Fixture_Result_Recorded_Event(
            fixture_id: 405,
            league_id: 9,
            season: '2026',
            home_points: 6.0,
            away_points: 0.0,
            home_team_id: 10,
            away_team_id: -1,
            winner_id: null,
            loser_id: null,
            is_walkover: false,
            sets: array(),
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );
    }

    public function test_listener_suppresses_notifications_when_fixture_team_is_bye(): void {
        $fixture_data = (object) [
            'id'        => 406,
            'home_team' => '-1',
            'away_team' => 20,
        ];
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 406 )
            ->willReturn( $fixture );

        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $listener = new Fixture_Result_Recorded_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher(), $notifier, $fixture_repo );
        $event    = new Fixture_Result_Recorded_Event(
            fixture_id: 406,
            league_id: 9,
            season: '2026',
            home_points: 0.0,
            away_points: 6.0,
            home_team_id: null,
            away_team_id: 20,
            winner_id: null,
            loser_id: null,
            is_walkover: false,
            sets: array(),
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );
    }

    public function test_listener_does_nothing_when_fixture_not_found(): void {
        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 407 )
            ->willReturn( null );

        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $listener = new Fixture_Result_Recorded_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher(), $notifier, $fixture_repo );
        $event    = new Fixture_Result_Recorded_Event(
            fixture_id: 407,
            league_id: 9,
            season: '2026',
            home_points: 4.0,
            away_points: 4.0,
            home_team_id: 10,
            away_team_id: 20,
            winner_id: null,
            loser_id: null,
            is_walkover: false,
            sets: array(),
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );
    }

    public function test_listener_enqueues_event_when_queue_provided(): void {
        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $queue        = $this->createMock( Async_Domain_Event_Queue_Interface::class );

        $event = new Fixture_Result_Recorded_Event(
            fixture_id: 408,
            league_id: 9,
            season: '2026',
            home_points: 6.0,
            away_points: 2.0,
            home_team_id: 10,
            away_team_id: 20,
            winner_id: null,
            loser_id: null,
            is_walkover: false,
            sets: array(),
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $queue->expects( $this->once() )
            ->method( 'enqueue' )
            ->with( $event )
            ->willReturn( true );

        // When enqueued, fixture is NOT loaded from repo and notifier is NOT invoked directly.
        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );
        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $listener = new Fixture_Result_Recorded_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher(), $notifier, $fixture_repo, $queue );
        $listener( $event );

        $this->assertArrayHasKey( 'racketmanager_fixture_result_recorded', $this->actions );
        $this->assertCount( 1, $this->actions['racketmanager_fixture_result_recorded'] );
    }

    public function test_listener_notifies_favourites_on_walkover_when_no_queue(): void {
        $fixture_data = (object) [
            'id'        => 405,
            'home_team' => 10,
            'away_team' => 20,
        ];
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );

        $fixture_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 405 )
            ->willReturn( $fixture );

        $notifier->expects( $this->once() )
            ->method( 'notify_favourites' )
            ->with( $fixture );

        $listener = new Fixture_Result_Recorded_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher(), $notifier, $fixture_repo );
        $event    = new Fixture_Result_Recorded_Event(
            fixture_id: 405,
            league_id: 9,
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

        $listener( $event );

        $this->assertArrayHasKey( 'racketmanager_fixture_result_recorded', $this->actions );
        $this->assertCount( 1, $this->actions['racketmanager_fixture_result_recorded'] );
    }

    public function test_listener_enqueues_event_on_walkover_when_queue_provided(): void {
        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $queue        = $this->createMock( Async_Domain_Event_Queue_Interface::class );

        $event = new Fixture_Result_Recorded_Event(
            fixture_id: 409,
            league_id: 9,
            season: '2026',
            home_points: 6.0,
            away_points: 0.0,
            is_walkover: true,
            home_team_id: 10,
            away_team_id: 20,
            winner_id: null,
            loser_id: null,
            sets: array(),
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $queue->expects( $this->once() )
            ->method( 'enqueue' )
            ->with( $event )
            ->willReturn( true );
        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );
        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $listener = new Fixture_Result_Recorded_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher(), $notifier, $fixture_repo, $queue );
        $listener( $event );

        $this->assertArrayHasKey( 'racketmanager_fixture_result_recorded', $this->actions );
        $this->assertCount( 1, $this->actions['racketmanager_fixture_result_recorded'] );
    }

    public function test_listener_does_not_enqueue_when_team_is_bye_even_if_queue_provided(): void {
        $notifier     = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $queue        = $this->createMock( Async_Domain_Event_Queue_Interface::class );

        $event = new Fixture_Result_Recorded_Event(
            fixture_id: 410,
            league_id: 9,
            season: '2026',
            home_points: 6.0,
            away_points: 0.0,
            home_team_id: -1,
            away_team_id: 20,
            winner_id: null,
            loser_id: null,
            is_walkover: false,
            sets: array(),
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $queue->expects( $this->never() )->method( 'enqueue' );
        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );
        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $listener = new Fixture_Result_Recorded_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher(), $notifier, $fixture_repo, $queue );
        $listener( $event );

        $this->assertArrayHasKey( 'racketmanager_fixture_result_recorded', $this->actions );
        $this->assertCount( 1, $this->actions['racketmanager_fixture_result_recorded'] );
    }
}
