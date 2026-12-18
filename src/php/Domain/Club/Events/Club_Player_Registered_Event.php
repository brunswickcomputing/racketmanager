<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Club\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a player is registered or added to a club.
 */
final readonly class Club_Player_Registered_Event extends Abstract_Domain_Event {
    /**
     * Create the event.
     *
     * @param int               $club_id               Club id.
     * @param int               $player_id             Player id.
     * @param int|null          $registered_by_user_id User id of registrant.
     * @param string            $status                Registration status.
     * @param DateTimeImmutable $occurred_on           When the event occurred.
     */
    public function __construct(
        public int $club_id,
        public int $player_id,
        public ?int $registered_by_user_id,
        public string $status,
        DateTimeImmutable $occurred_on,
    ) {
        parent::__construct( $occurred_on );
    }
}
