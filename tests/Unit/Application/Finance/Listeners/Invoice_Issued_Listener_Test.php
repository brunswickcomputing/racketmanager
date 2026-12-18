<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Finance\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Finance\Listeners\Invoice_Issued_Listener;
use Racketmanager\Domain\Finance\Events\Invoice_Issued_Event;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;

/**
 * @covers \Racketmanager\Application\Finance\Listeners\Invoice_Issued_Listener
 */
final class Invoice_Issued_Listener_Test extends TestCase {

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

    public function test_listener_fires_racketmanager_invoice_issued_action(): void {
        $listener = new Invoice_Issued_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $event    = new Invoice_Issued_Event(
            invoice_id: 101,
            invoice_number: 2026001,
            billable_id: 15,
            billable_type: 'club',
            amount: '125.50',
            currency: 'GBP',
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );

        $this->assertArrayHasKey( 'racketmanager_invoice_issued', $this->actions );
        $this->assertCount( 1, $this->actions['racketmanager_invoice_issued'] );
        $this->assertSame(
            [ 101, 2026001, 15, 'club', '125.50', 'GBP' ],
            $this->actions['racketmanager_invoice_issued'][0]
        );
    }

    public function test_listener_invoked_via_dispatcher(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $listener   = new Invoice_Issued_Listener( new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $dispatcher->subscribe( Invoice_Issued_Event::class, $listener );

        $dispatcher->dispatch(
            new Invoice_Issued_Event(
                invoice_id: 202,
                invoice_number: null,
                billable_id: 25,
                billable_type: 'player',
                amount: '40.00',
                currency: 'USD',
                occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
            )
        );

        $this->assertArrayHasKey( 'racketmanager_invoice_issued', $this->actions );
        $this->assertSame(
            [ 202, null, 25, 'player', '40.00', 'USD' ],
            $this->actions['racketmanager_invoice_issued'][0]
        );
    }
}
