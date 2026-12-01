<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Commands;

/**
 * Command DTO for generating and sending invoices for a charge.
 */
readonly class Generate_Charge_Invoices_Command {
    public function __construct(
        public int $charge_id,
        public bool $send_email = true
    ) {
    }
}
