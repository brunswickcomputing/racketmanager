<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Commands;

/**
 * Command DTO for changing an invoice status with a reason.
 */
readonly class Set_Invoice_Status_Command {
    /**
     * @param int    $invoice_id Invoice id.
     * @param string $status     Target status.
     * @param string $reason     Reason for the change.
     */
    public function __construct(
        public int $invoice_id,
        public string $status,
        public string $reason,
    ) {
    }
}
