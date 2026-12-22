<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Finance\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when an invoice is cancelled by an administrator.
 */
final readonly class Invoice_Cancelled_Event extends Abstract_Domain_Event {
    /**
     * @param int               $invoice_id     Invoice identifier.
     * @param int|null          $invoice_number Invoice number.
     * @param int               $billable_id    Billable recipient identifier.
     * @param string            $billable_type  Billable recipient type ('club' or 'player').
     * @param string            $reason         Reason given for the cancellation.
     * @param DateTimeImmutable $occurred_on    Timestamp when the event occurred.
     */
    public function __construct(
        public int $invoice_id,
        public ?int $invoice_number,
        public int $billable_id,
        public string $billable_type,
        public string $reason,
        DateTimeImmutable $occurred_on,
    ) {
        parent::__construct( $occurred_on );
    }
}
