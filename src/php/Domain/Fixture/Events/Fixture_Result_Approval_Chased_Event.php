<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when approval of a submitted match result is chased.
 */
final readonly class Fixture_Result_Approval_Chased_Event extends Abstract_Domain_Event {

    /**
     * @param int               $fixture_id  Fixture ID.
     * @param string            $from_email  Sender (admin) email address.
     * @param string|null       $time_period Time period, or null when not set.
     * @param string|null       $timeout     Timeout.
     * @param string|null       $penalty     Penalty.
     * @param bool              $override    Whether the result will be completed regardless.
     * @param DateTimeImmutable $occurred_on Timestamp when event occurred.
     */
    public function __construct(
        public int $fixture_id,
        public string $from_email,
        public ?string $time_period,
        public ?string $timeout,
        public ?string $penalty,
        public bool $override,
        DateTimeImmutable $occurred_on,
    ) {
        parent::__construct( $occurred_on );
    }
}
