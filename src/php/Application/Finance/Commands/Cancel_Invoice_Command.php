<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Commands;

/**
 * Command DTO for cancelling an invoice with a reason.
 */
readonly class Cancel_Invoice_Command {
    /**
     * @param int    $invoice_id Invoice id.
     * @param string $reason     Reason for cancelling.
     */
    public function __construct(
        public int $invoice_id,
        public string $reason,
    ) {
    }
}
