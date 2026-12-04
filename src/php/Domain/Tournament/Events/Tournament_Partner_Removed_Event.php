<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Tournament\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a doubles partner is removed from one or more tournament events.
 */
final readonly class Tournament_Partner_Removed_Event extends Abstract_Domain_Event {
    /**
     * @param int                    $tournament_id    Tournament identifier.
     * @param int                    $player_id        Removing player identifier.
     * @param int                    $partner_id       Removed partner identifier.
     * @param array<int, string>     $event_names      Names of events from which partner was removed.
     * @param float                  $refund_amount    Calculated refund amount due, if any.
     * @param array<int, mixed>      $remaining_events Remaining events the partner is still entered in.
     * @param int|null               $entry_id         Partner's tournament entry identifier if known.
     * @param DateTimeImmutable|null $occurred_on      Timestamp when the event occurred.
     */
    public function __construct(
        public int $tournament_id,
        public int $player_id,
        public int $partner_id,
        public array $event_names,
        public float $refund_amount = 0.0,
        public array $remaining_events = array(),
        public ?int $entry_id = null,
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}
