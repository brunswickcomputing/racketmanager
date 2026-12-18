<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Listeners\Fixture_Scheduled_Listener;
use Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;

/**
 * @covers \Racketmanager\Application\Fixture\Listeners\Fixture_Scheduled_Listener
 */
final class Fixture_Scheduled_Listener_Test extends TestCase {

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

    public function test_listener_fires_racketmanager_fixture_scheduled_action(): void {
        $listener = new Fixture_Scheduled_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $event    = new Fixture_Scheduled_Event(
            fixture_id: 301,
            league_id: 5,
            home_team_id: 11,
            away_team_id: 12,
            match_date: '2026-11-28',
            match_time: '14:00',
            location: 'Court 1',
            match_day: 3,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );

        $this->assertArrayHasKey( 'racketmanager_fixture_scheduled', $this->actions );
        $this->assertCount( 1, $this->actions['racketmanager_fixture_scheduled'] );
        $this->assertSame(
            [ 301, 5, 11, 12, '2026-11-28', '14:00', 'Court 1', 3 ],
            $this->actions['racketmanager_fixture_scheduled'][0]
        );
    }

    public function test_listener_invoked_via_dispatcher(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $listener   = new Fixture_Scheduled_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $dispatcher->subscribe( Fixture_Scheduled_Event::class, $listener );

        $dispatcher->dispatch(
            new Fixture_Scheduled_Event(
                fixture_id: 302,
                league_id: null,
                home_team_id: 20,
                away_team_id: 21,
                match_date: '2026-12-01',
                match_time: null,
                location: null,
                match_day: null,
                occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
            )
        );

        $this->assertArrayHasKey( 'racketmanager_fixture_scheduled', $this->actions );
        $this->assertSame(
            [ 302, null, 20, 21, '2026-12-01', null, null, null ],
            $this->actions['racketmanager_fixture_scheduled'][0]
        );
    }
}
