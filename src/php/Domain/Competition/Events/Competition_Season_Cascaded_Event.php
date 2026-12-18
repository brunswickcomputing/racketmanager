<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a competition season has been cascaded to events.
 */
final readonly class Competition_Season_Cascaded_Event extends Abstract_Domain_Event {
    /**
     * Create the event.
     *
     * @param int               $competition_id Competition id.
     * @param string            $season_name    Season name.
     * @param DateTimeImmutable $occurred_on    When the event occurred.
     */
    public function __construct(
        public int $competition_id,
        public string $season_name,
        DateTimeImmutable $occurred_on,
    ) {
        parent::__construct( $occurred_on );
    }
}
