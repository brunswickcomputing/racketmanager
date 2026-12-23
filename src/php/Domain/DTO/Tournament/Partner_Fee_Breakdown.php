<?php
declare( strict_types=1 );
/**
 * Partner_Fee_Breakdown API: Partner_Fee_Breakdown class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain/DTO
 */

namespace Racketmanager\Domain\DTO\Tournament;

/**
 * Value object holding the recalculated tournament fee figures for a removed partner
 */
final class Partner_Fee_Breakdown {
    /**
     * Partner_Fee_Breakdown constructor.
     *
     * @param float $event_fee Fee per event.
     * @param float $competition_fee Competition fee (zero when no events remain).
     * @param float $new_fee Recalculated total fee.
     * @param float $amount_paid Amount already paid by the partner.
     * @param float $fee_due New fee less amount paid.
     */
    public function __construct(
        public readonly float $event_fee,
        public readonly float $competition_fee,
        public readonly float $new_fee,
        public readonly float $amount_paid,
        public readonly float $fee_due,
    ) {
    }
}
