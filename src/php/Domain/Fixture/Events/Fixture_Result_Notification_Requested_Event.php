<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when result notification emails should be sent for a fixture.
 */
final readonly class Fixture_Result_Notification_Requested_Event extends Abstract_Domain_Event {

    /**
     * @param int                    $fixture_id  Fixture ID.
     * @param string                 $status      Result status code.
     * @param string                 $message     Status message.
     * @param string                 $actioned_by Actioning side (home/away) or empty string when not applicable.
     * @param DateTimeImmutable|null $occurred_on Timestamp when event occurred.
     */
    public function __construct(
        public int $fixture_id,
        public string $status,
        public string $message = '',
        public string $actioned_by = '',
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}
