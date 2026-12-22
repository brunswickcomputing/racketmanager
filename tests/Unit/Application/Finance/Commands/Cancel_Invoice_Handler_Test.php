<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Finance\Commands;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Finance\Commands\Cancel_Invoice_Command;
use Racketmanager\Application\Finance\Commands\Cancel_Invoice_Handler;
use Racketmanager\Application\Finance\Commands\Set_Invoice_Status_Command;
use Racketmanager\Application\Finance\Commands\Set_Invoice_Status_Handler;
use Racketmanager\Application\Finance\Exceptions\Stripe_API_Exception;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Application\Payment\Ports\Payment_Intent_Result;
use Racketmanager\Domain\DTO\Finance\Invoice_Hydration_DTO;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Cancelled_Event;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Updated_Exception;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Tests\Support\Passthrough_Transaction_Manager;

#[AllowMockObjectsWithoutExpectations]
final class Cancel_Invoice_Handler_Test extends TestCase {
    private Invoice_Repository_Interface $repo;
    private Payment_Gateway_Interface $gateway;
    private Domain_Event_Dispatcher_Interface $dispatcher;
    private Clock_Interface $clock;
    private Cancel_Invoice_Handler $handler;

    protected function setUp(): void {
        $this->repo       = $this->createMock( Invoice_Repository_Interface::class );
        $this->gateway    = $this->createMock( Payment_Gateway_Interface::class );
        $this->dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $this->clock      = $this->createMock( Clock_Interface::class );
        $this->clock->method( 'now' )->willReturn( new DateTimeImmutable( '2026-12-22' ) );
        $this->handler = new Cancel_Invoice_Handler(
            $this->repo,
            $this->gateway,
            new Passthrough_Transaction_Manager(),
            $this->clock,
            $this->dispatcher
        );
    }

    private function invoice( string $status, ?string $reference = 'pi_1' ): Invoice {
        return new Invoice(
            new Invoice_Hydration_DTO( id: 5, invoice_number: 12, billable_id: 7, billable_type: 'player', status: $status, payment_reference: $reference )
        );
    }

    private function intent( string $status ): Payment_Intent_Result {
        return new Payment_Intent_Result( 'pi_1', 'secret', $status, 1000, 'gbp' );
    }

    public function test_cancels_intent_then_invoice_and_dispatches_after_commit(): void {
        $invoice = $this->invoice( 'issued' );
        $spy     = new class() implements \Racketmanager\Application\Ports\Transaction_Manager_Interface {
            public int $depth      = 0;
            public bool $committed = false;

            public function run( callable $work ): mixed {
                ++$this->depth;
                try {
                    $result = $work();
                } finally {
                    --$this->depth;
                }
                $this->committed = true;
                return $result;
            }
        };
        $handler = new Cancel_Invoice_Handler( $this->repo, $this->gateway, $spy, $this->clock, $this->dispatcher );
        $this->repo->method( 'find_by_id' )->willReturn( $invoice );
        $this->gateway->expects( self::once() )->method( 'cancel_payment_intent' )->with( 'pi_1' )->willReturn( $this->intent( 'canceled' ) );
        $this->repo->expects( self::once() )->method( 'save' )->with(
            self::callback(
                function ( Invoice $saved ) use ( $spy ): bool {
                    return 1 === $spy->depth && false === $saved->has_domain_events();
                }
            )
        )->willReturn( true );
        $this->dispatcher->expects( self::once() )->method( 'dispatch_all' )->with(
            self::callback(
                function ( array $events ) use ( $spy ): bool {
                    return 0 === $spy->depth && $spy->committed && 1 === count( $events ) && $events[0] instanceof Invoice_Cancelled_Event && 5 === $events[0]->invoice_id && 'Entry withdrawn' === $events[0]->reason;
                }
            )
        );

        $handler->handle( new Cancel_Invoice_Command( 5, 'Entry withdrawn' ) );

        self::assertSame( 'cancelled', $invoice->get_status() );
        self::assertSame( 'Entry withdrawn', $invoice->get_status_reason() );
    }

    public function test_commit_failure_maps_to_invoice_not_updated_and_dispatches_nothing(): void {
        $invoice = $this->invoice( 'issued', null );
        $this->repo->method( 'find_by_id' )->willReturn( $invoice );
        $this->repo->method( 'save' )->willReturn( true );
        $this->dispatcher->expects( self::never() )->method( 'dispatch_all' );

        $failing_tx = new class() implements \Racketmanager\Application\Ports\Transaction_Manager_Interface {
            public function run( callable $work ): mixed {
                $work();
                throw new \RuntimeException( 'Simulated DB commit failure' );
            }
        };

        $handler = new Cancel_Invoice_Handler( $this->repo, $this->gateway, $failing_tx, $this->clock, $this->dispatcher );

        try {
            $handler->handle( new Cancel_Invoice_Command( 5, 'Reason' ) );
            self::fail( 'Expected exception' );
        } catch ( Invoice_Not_Updated_Exception $e ) {
            self::assertSame( 'Invoice not cancelled', $e->getMessage() );
            self::assertInstanceOf( \RuntimeException::class, $e->getPrevious() );
        }
    }

    public function test_event_is_not_dispatched_when_save_fails(): void {
        $invoice = $this->invoice( 'issued', null );
        $this->repo->method( 'find_by_id' )->willReturn( $invoice );
        $this->repo->method( 'save' )->willReturn( false );
        $this->dispatcher->expects( self::never() )->method( 'dispatch_all' );

        $this->expectException( Invoice_Not_Updated_Exception::class );
        $this->handler->handle( new Cancel_Invoice_Command( 5, 'Reason' ) );
    }


    public function test_skips_gateway_without_payment_reference(): void {
        $this->repo->method( 'find_by_id' )->willReturn( $this->invoice( 'issued', null ) );
        $this->gateway->expects( self::never() )->method( 'cancel_payment_intent' );
        $this->repo->expects( self::once() )->method( 'save' )->willReturn( true );
        $this->handler->handle( new Cancel_Invoice_Command( 5, 'Reason' ) );
    }

    #[DataProvider( 'uncancellable_statuses' )]
    public function test_refuses_when_payment_succeeded_or_processing( string $status ): void {
        $invoice = $this->invoice( 'issued' );
        $this->repo->method( 'find_by_id' )->willReturn( $invoice );
        $this->gateway->method( 'cancel_payment_intent' )->willReturn( $this->intent( $status ) );
        $this->repo->expects( self::never() )->method( 'save' );

        try {
            $this->handler->handle( new Cancel_Invoice_Command( 5, 'Reason' ) );
            self::fail( 'Expected exception' );
        } catch ( Invoice_Not_Updated_Exception ) {
            self::assertSame( 'issued', $invoice->get_status() );
            self::assertFalse( $invoice->has_domain_events() );
        }
    }

    public static function uncancellable_statuses(): array {
        return array( 'succeeded' => array( 'succeeded' ), 'processing' => array( 'processing' ) );
    }

    public function test_gateway_failure_leaves_invoice_untouched(): void {
        $invoice = $this->invoice( 'issued' );
        $this->repo->method( 'find_by_id' )->willReturn( $invoice );
        $this->gateway->method( 'cancel_payment_intent' )->willThrowException( new Stripe_API_Exception( 'boom' ) );
        $this->repo->expects( self::never() )->method( 'save' );
        $this->expectException( Invoice_Not_Updated_Exception::class );
        $this->handler->handle( new Cancel_Invoice_Command( 5, 'Reason' ) );
    }

    public function test_rejects_paid_invoice_without_calling_gateway(): void {
        $this->repo->method( 'find_by_id' )->willReturn( $this->invoice( 'paid' ) );
        $this->gateway->expects( self::never() )->method( 'cancel_payment_intent' );
        $this->expectException( Invoice_Not_Updated_Exception::class );
        $this->handler->handle( new Cancel_Invoice_Command( 5, 'Reason' ) );
    }

    public function test_save_failure_throws(): void {
        $this->repo->method( 'find_by_id' )->willReturn( $this->invoice( 'issued', null ) );
        $this->repo->method( 'save' )->willReturn( false );
        $this->expectException( Invoice_Not_Updated_Exception::class );
        $this->handler->handle( new Cancel_Invoice_Command( 5, 'Reason' ) );
    }

    public function test_missing_invoice(): void {
        $this->repo->method( 'find_by_id' )->willReturn( null );
        $this->expectException( Invoice_Not_Found_Exception::class );
        $this->handler->handle( new Cancel_Invoice_Command( 5, 'Reason' ) );
    }

    public function test_set_status_with_reason_saves_and_cancelled_delegates(): void {
        $invoice = $this->invoice( 'draft', null );
        $this->repo->method( 'find_by_id' )->willReturn( $invoice );
        $this->repo->expects( self::exactly( 2 ) )->method( 'save' )->willReturn( true );
        $status_handler = new Set_Invoice_Status_Handler( $this->repo, $this->handler );

        $status_handler->handle( new Set_Invoice_Status_Command( 5, 'sent', 'Posted' ) );
        self::assertSame( 'sent', $invoice->get_status() );
        self::assertSame( 'Posted', $invoice->get_status_reason() );

        $status_handler->handle( new Set_Invoice_Status_Command( 5, 'cancelled', 'Duplicate' ) );
        self::assertTrue( $invoice->is_cancelled() );
    }

    public function test_set_status_rejects_unknown_status_and_blank_reason(): void {
        $invoice = $this->invoice( 'draft', null );
        $this->repo->method( 'find_by_id' )->willReturn( $invoice );
        $this->repo->expects( self::never() )->method( 'save' );
        $status_handler = new Set_Invoice_Status_Handler( $this->repo, $this->handler );
        foreach ( array( array( 'bogus', 'x' ), array( 'sent', ' ' ) ) as [ $status, $reason ] ) {
            try {
                $status_handler->handle( new Set_Invoice_Status_Command( 5, $status, $reason ) );
                self::fail( 'Expected exception' );
            } catch ( Invoice_Not_Updated_Exception ) {
                self::assertSame( 'draft', $invoice->get_status() );
            }
        }
    }
}
