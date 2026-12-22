<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Commands;

use DomainException;
use Racketmanager\Domain\Enums\Invoice_Status;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Updated_Exception;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;

/**
 * Changes an invoice status, recording the reason (audit).
 */
readonly class Set_Invoice_Status_Handler {
    /**
     * @param Invoice_Repository_Interface $invoices Invoice repository.
     * @param Cancel_Invoice_Handler       $cancel   Cancel handler used when the target status is cancelled.
     */
    public function __construct(
        private Invoice_Repository_Interface $invoices,
        private Cancel_Invoice_Handler $cancel,
    ) {
    }

    /**
     * Handle the command.
     *
     * @param Set_Invoice_Status_Command $command Command.
     * @return void
     * @throws Invoice_Not_Found_Exception If the invoice does not exist.
     * @throws Invoice_Not_Updated_Exception If the change is not allowed or not saved.
     */
    public function handle( Set_Invoice_Status_Command $command ): void {
        $status = Invoice_Status::try_from_value( $command->status );
        if ( null === $status ) {
            throw new Invoice_Not_Updated_Exception( 'Invalid invoice status' );
        }
        if ( Invoice_Status::CANCELLED === $status ) {
            $this->cancel->handle( new Cancel_Invoice_Command( $command->invoice_id, $command->reason ) );
            return;
        }
        $invoice = $this->invoices->find_by_id( $command->invoice_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( 'Invoice not found' );
        }
        try {
            $invoice->change_status( $status, $command->reason );
        } catch ( DomainException $e ) {
            throw new Invoice_Not_Updated_Exception( $e->getMessage(), 0, $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        if ( false === $this->invoices->save( $invoice ) ) {
            throw new Invoice_Not_Updated_Exception( 'Invoice status not updated' );
        }
    }
}
