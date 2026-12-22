<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Finance;

use DateTimeImmutable;
use DomainException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Finance\Invoice_Hydration_DTO;
use Racketmanager\Domain\Enums\Invoice_Status;
use Racketmanager\Domain\Finance\Events\Invoice_Cancelled_Event;
use Racketmanager\Domain\Finance\Invoice;

final class Invoice_Cancellation_Test extends TestCase {
    private function invoice( string $status ): Invoice {
        return new Invoice(
            new Invoice_Hydration_DTO( id: 5, invoice_number: 12, billable_id: 7, billable_type: 'player', status: $status, amount: '10.00' )
        );
    }

    public function test_cancel_sets_status_reason_and_records_event(): void {
        $invoice = $this->invoice( 'issued' );
        $invoice->cancel( ' Entry withdrawn ', new DateTimeImmutable( '2026-12-22' ) );

        self::assertTrue( $invoice->is_cancelled() );
        self::assertSame( 'Entry withdrawn', $invoice->get_status_reason() );
        $events = $invoice->pull_domain_events();
        self::assertCount( 1, $events );
        self::assertInstanceOf( Invoice_Cancelled_Event::class, $events[0] );
        self::assertSame( 7, $events[0]->billable_id );
    }

    public function test_cancel_rejects_paid_invoice(): void {
        $invoice = $this->invoice( 'paid' );
        $this->expectException( DomainException::class );
        $invoice->cancel( 'Mistake', new DateTimeImmutable( '2026-12-22' ) );
    }

    public function test_cancel_rejects_already_cancelled_invoice(): void {
        $this->expectException( DomainException::class );
        $this->invoice( 'cancelled' )->cancel( 'Again', new DateTimeImmutable( '2026-12-22' ) );
    }

    public function test_cancel_requires_reason(): void {
        $this->expectException( DomainException::class );
        $this->invoice( 'issued' )->cancel( '  ', new DateTimeImmutable( '2026-12-22' ) );
    }

    public function test_change_status_records_reason(): void {
        $invoice = $this->invoice( 'draft' );
        $invoice->change_status( Invoice_Status::SENT, 'Sent by post' );
        self::assertSame( 'sent', $invoice->get_status() );
        self::assertSame( 'Sent by post', $invoice->get_status_reason() );
    }

    public function test_change_status_rejects_cancelled_target_and_missing_reason_and_final_states(): void {
        foreach ( array(
            array( $this->invoice( 'draft' ), Invoice_Status::CANCELLED, 'x' ),
            array( $this->invoice( 'draft' ), Invoice_Status::SENT, '' ),
            array( $this->invoice( 'paid' ), Invoice_Status::SENT, 'x' ),
            array( $this->invoice( 'cancelled' ), Invoice_Status::SENT, 'x' ),
        ) as [ $invoice, $status, $reason ] ) {
            try {
                $invoice->change_status( $status, $reason );
                self::fail( 'Expected DomainException' );
            } catch ( DomainException ) {
                self::assertTrue( true );
            }
        }
    }
}
