<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when both teams of a fixture are known (numeric ids) so the next-fixture notification can be sent.
 */
final readonly class Fixture_Teams_Determined_Event extends Abstract_Domain_Event {

    /**
     * @param int                    $fixture_id  Fixture ID.
     * @param DateTimeImmutable|null $occurred_on Timestamp when event occurred.
     */
    public function __construct(
        public int $fixture_id,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}
