<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Commands;

/**
 * Command DTO for creating a tournament entry payment intent.
 */
readonly class Create_Tournament_Payment_Command {
    public function __construct(
        public ?int $invoice_id,
        public ?int $tournament_id,
        public ?int $player_id
    ) {
    }
}
