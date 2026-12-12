<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

use Racketmanager\Domain\Player\Player;

/**
 * Finds clubs associated with a player.
 */
interface Player_Club_Association_Interface {
    /**
     * Finds all unique Club entities where the player has any association.
     *
     * @param int      $player_id Player ID.
     * @param string   $type      Association type.
     * @param int|null $club_id   Club ID.
     * @return array
     */
    public function find_all_associated_clubs( int $player_id, string $type, ?int $club_id ): array;
}
