<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a result checker error has been penalised and notification emails should be sent.
 */
final readonly class Result_Error_Detected_Event extends Abstract_Domain_Event {

    /**
     * @param int                    $checker_id  Results checker ID.
     * @param int                    $fixture_id  Fixture ID.
     * @param float                  $penalty     Penalty points applied.
     * @param DateTimeImmutable|null $occurred_on Timestamp when event occurred.
     */
    public function __construct(
        public int $checker_id,
        public int $fixture_id,
        public float $penalty,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}
