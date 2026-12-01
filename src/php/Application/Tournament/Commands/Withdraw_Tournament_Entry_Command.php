<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Commands;

/**
 * Command DTO for confirming a tournament withdrawal.
 */
readonly class Withdraw_Tournament_Entry_Command {
    public function __construct(
        public ?int $tournament_id,
        public ?int $player_id
    ) {
    }
}
