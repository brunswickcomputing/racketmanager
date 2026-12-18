<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\League\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a team has been withdrawn from a league and the other teams should be notified.
 */
final readonly class League_Team_Withdrawn_Event extends Abstract_Domain_Event {

    /**
     * @param int                    $league_id   League ID.
     * @param int                    $team_id     Withdrawn team ID.
     * @param string                 $season      Season.
     * @param DateTimeImmutable|null $occurred_on Timestamp when event occurred.
     */
    public function __construct(
        public int $league_id,
        public int $team_id,
        public string $season,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}
