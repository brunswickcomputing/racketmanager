<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Tournament\Listeners\Tournament_Entry_Accepted_Listener;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;

/**
 * @covers \Racketmanager\Application\Tournament\Listeners\Tournament_Entry_Accepted_Listener
 */
final class Tournament_Entry_Accepted_Listener_Test extends TestCase {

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

    public function test_listener_fires_racketmanager_tournament_entry_accepted_action(): void {
        $listener = new Tournament_Entry_Accepted_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $event    = new Tournament_Entry_Accepted_Event(
            entry_id: 501,
            tournament_id: 10,
            player_id: 42,
            club_id: 7,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );

        $this->assertArrayHasKey( 'racketmanager_tournament_entry_accepted', $this->actions );
        $this->assertCount( 1, $this->actions['racketmanager_tournament_entry_accepted'] );
        $this->assertSame(
            [ 501, 10, 42, 7 ],
            $this->actions['racketmanager_tournament_entry_accepted'][0]
        );
    }

    public function test_listener_invoked_via_dispatcher(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $listener   = new Tournament_Entry_Accepted_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $dispatcher->subscribe( Tournament_Entry_Accepted_Event::class, $listener );

        $dispatcher->dispatch(
            new Tournament_Entry_Accepted_Event(
                entry_id: 502,
                tournament_id: 12,
                player_id: 88,
                club_id: null,
                occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
            )
        );

        $this->assertArrayHasKey( 'racketmanager_tournament_entry_accepted', $this->actions );
        $this->assertSame(
            [ 502, 12, 88, null ],
            $this->actions['racketmanager_tournament_entry_accepted'][0]
        );
    }
}
