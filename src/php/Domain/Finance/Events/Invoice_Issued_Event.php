<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Finance\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;
use Racketmanager\Domain\Tournament\Currency;

/**
 * Dispatched when an invoice is issued.
 */
final readonly class Invoice_Issued_Event extends Abstract_Domain_Event {
    public ?string $currency;

    /**
     * @param int                    $invoice_id     Invoice identifier.
     * @param int|null               $invoice_number Invoice number.
     * @param int                    $billable_id    Billable recipient identifier.
     * @param string                 $billable_type  Billable recipient type ('club' or 'player').
     * @param string|null            $amount         Formatted invoice amount.
     * @param Currency|string|null   $currency       Currency code/enum.
     * @param DateTimeImmutable|null $occurred_on    Timestamp when the event occurred.
     */
    public function __construct(
        public int $invoice_id,
        public ?int $invoice_number,
        public int $billable_id,
        public string $billable_type,
        public ?string $amount = null,
        Currency|string|null $currency = null,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
        $this->currency = $currency instanceof Currency ? $currency->value : $currency;
    }
}
