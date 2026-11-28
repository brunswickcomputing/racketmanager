<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Tournament\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a tournament entry is accepted or confirmed.
 */
final readonly class Tournament_Entry_Accepted_Event extends Abstract_Domain_Event {
    /**
     * @param int                    $entry_id      Entry identifier.
     * @param int                    $tournament_id Tournament identifier.
     * @param int                    $player_id     Player identifier.
     * @param int|null               $club_id       Club identifier.
     * @param DateTimeImmutable|null $occurred_on   Timestamp when the event occurred.
     */
    public function __construct(
        public int $entry_id,
        public int $tournament_id,
        public int $player_id,
        public ?int $club_id = null,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}
