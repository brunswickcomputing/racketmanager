<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Commands;

/**
 * Command DTO for setting a purchase order on an invoice.
 */
readonly class Set_Purchase_Order_Command {
    public function __construct(
        public ?int $invoice_id,
        public ?string $purchase_order,
        public ?string $modal = null
    ) {
    }
}
