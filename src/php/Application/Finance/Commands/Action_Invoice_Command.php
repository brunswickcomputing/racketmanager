<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Commands;

/**
 * Command DTO for performing an action or status update on an invoice.
 */
readonly class Action_Invoice_Command {
    public function __construct(
        public int $invoice_id,
        public string $action
    ) {
    }
}
