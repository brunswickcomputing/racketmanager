<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\Commands;

/**
 * Command DTO for removing club player registrations.
 */
readonly class Club_Players_Remove_Command {
    /**
     * Initialises the object with the provided club player identifiers and user identifier.
     *
     * @param array $club_player_ids Club player identifiers to be removed.
     * @param int   $user_id Identifier of the user performing the removal.
     *
     * @return void
     */
    public function __construct(
        public array $club_player_ids,
        public int $user_id
    ) {
    }
}
