<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a team withdraws from a championship fixture.
 */
final readonly class Team_Withdrawn_From_Fixture_Event extends Abstract_Domain_Event {

    /**
     * @param int                    $fixture_id  Fixture ID.
     * @param int                    $team_id     Withdrawing team ID.
     * @param string                 $actor_name  Display name of the user who triggered the withdrawal.
     * @param DateTimeImmutable|null $occurred_on Timestamp when event occurred.
     */
    public function __construct(
        public int $fixture_id,
        public int $team_id,
        public string $actor_name = '',
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}
