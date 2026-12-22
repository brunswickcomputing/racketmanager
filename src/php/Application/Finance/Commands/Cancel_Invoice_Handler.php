<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Commands;

use DomainException;
use Racketmanager\Application\Finance\Exceptions\Stripe_API_Exception;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Application\Ports\Transaction_Manager_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Updated_Exception;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;

/**
 * Cancels an invoice with a reason, cancelling any in-flight payment intent first.
 *
 * The cancellation event (and so the notification) is dispatched after the transaction commits successfully.
 */
readonly class Cancel_Invoice_Handler {
    /**
     * @param Invoice_Repository_Interface      $invoices     Invoice repository.
     * @param Payment_Gateway_Interface         $gateway      Payment gateway.
     * @param Transaction_Manager_Interface     $transactions Transaction manager.
     * @param Clock_Interface                   $clock        Clock.
     * @param Domain_Event_Dispatcher_Interface $dispatcher   Domain event dispatcher.
     */
    public function __construct(
        private Invoice_Repository_Interface $invoices,
        private Payment_Gateway_Interface $gateway,
        private Transaction_Manager_Interface $transactions,
        private Clock_Interface $clock,
        private Domain_Event_Dispatcher_Interface $dispatcher,
    ) {
    }

    /**
     * Handle the command.
     *
     * @param Cancel_Invoice_Command $command Command.
     * @return void
     * @throws Invoice_Not_Found_Exception If the invoice does not exist.
     * @throws Invoice_Not_Updated_Exception If the invoice cannot be cancelled.
     */
    public function handle( Cancel_Invoice_Command $command ): void {
        $invoice = $this->invoices->find_by_id( $command->invoice_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( 'Invoice not found' );
        }
        if ( $invoice->is_paid() ) {
            throw new Invoice_Not_Updated_Exception( 'A paid invoice cannot be cancelled' );
        }
        if ( $invoice->is_cancelled() ) {
            throw new Invoice_Not_Updated_Exception( 'The invoice is already cancelled' );
        }
        if ( ! empty( $invoice->get_payment_reference() ) ) {
            try {
                $result = $this->gateway->cancel_payment_intent( (string) $invoice->get_payment_reference() );
            } catch ( Stripe_API_Exception ) {
                throw new Invoice_Not_Updated_Exception( 'The pending payment could not be cancelled' );
            }
            if ( 'canceled' !== $result->status ) {
                throw new Invoice_Not_Updated_Exception( 'A payment has been made or is being processed, so the invoice cannot be cancelled' );
            }
        }
        try {
            /** @var list<\Racketmanager\Domain\Events\Domain_Event_Interface> $events */
            $events = $this->transactions->run(
                function () use ( $invoice, $command ): array {
                    try {
                        $invoice->cancel( $command->reason, $this->clock->now() );
                    } catch ( DomainException $e ) {
                        throw new Invoice_Not_Updated_Exception( $e->getMessage(), 0, $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                    }
                    $events = $invoice->pull_domain_events();
                    if ( false === $this->invoices->save( $invoice ) ) {
                        throw new Invoice_Not_Updated_Exception( 'Invoice not cancelled' );
                    }
                    return $events;
                }
            );
        } catch ( Invoice_Not_Updated_Exception $e ) {
            throw $e;
        } catch ( \RuntimeException $e ) {
            throw new Invoice_Not_Updated_Exception( 'Invoice not cancelled', 0, $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        if ( ! empty( $events ) ) {
            $this->dispatcher->dispatch_all( $events );
        }
    }
}
