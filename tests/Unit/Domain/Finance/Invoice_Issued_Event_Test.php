<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Finance;

use DateTimeImmutable;
use Error;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Issued_Event;
use Racketmanager\Domain\Tournament\Currency;

/**
 * Unit tests for Invoice_Issued_Event.
 */
final class Invoice_Issued_Event_Test extends TestCase {

    public function test_invoice_issued_event_implements_interface(): void {
        $event = new Invoice_Issued_Event(
            invoice_id: 10,
            invoice_number: 1001,
            billable_id: 25,
            billable_type: 'club',
            amount: '150.00',
            currency: 'GBP',
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $this->assertInstanceOf( Domain_Event_Interface::class, $event );
        $this->assertSame( Invoice_Issued_Event::class, $event->get_event_name() );
        $this->assertInstanceOf( DateTimeImmutable::class, $event->get_occurred_on() );
        $this->assertSame( 10, $event->invoice_id );
        $this->assertSame( 1001, $event->invoice_number );
        $this->assertSame( 25, $event->billable_id );
        $this->assertSame( 'club', $event->billable_type );
        $this->assertSame( '150.00', $event->amount );
        $this->assertSame( 'GBP', $event->currency );
    }

    public function test_invoice_issued_event_with_currency_enum_and_custom_timestamp(): void {
        $occurred = new DateTimeImmutable( '2026-11-26 14:00:00' );
        $event    = new Invoice_Issued_Event(
            invoice_id: 20,
            invoice_number: null,
            billable_id: 33,
            billable_type: 'player',
            amount: '25.00',
            currency: Currency::EUR,
            occurred_on: $occurred,
        );

        $this->assertSame( 20, $event->invoice_id );
        $this->assertNull( $event->invoice_number );
        $this->assertSame( 33, $event->billable_id );
        $this->assertSame( 'player', $event->billable_type );
        $this->assertSame( '25.00', $event->amount );
        $this->assertSame( 'EUR', $event->currency );
        $this->assertSame( $occurred, $event->get_occurred_on() );
    }

    public function test_invoice_issued_event_with_null_amount_and_currency(): void {
        $event = new Invoice_Issued_Event(
            invoice_id: 30,
            invoice_number: null,
            billable_id: 44,
            billable_type: 'club',
            amount: null,
            currency: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $this->assertSame( 30, $event->invoice_id );
        $this->assertNull( $event->invoice_number );
        $this->assertNull( $event->amount );
        $this->assertNull( $event->currency );
    }

    public function test_invoice_issued_event_is_immutable(): void {
        $event = new Invoice_Issued_Event(
            invoice_id: 10,
            invoice_number: 1001,
            billable_id: 25,
            billable_type: 'club',
            amount: null,
            currency: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $this->expectException( Error::class );
        $this->expectExceptionMessageMatches( '/Cannot modify readonly property/' );

        // @phpstan-ignore-next-line
        $event->invoice_id = 999;
    }
}
