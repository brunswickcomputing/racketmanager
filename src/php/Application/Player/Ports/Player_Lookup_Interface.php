<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

use Racketmanager\Domain\Player\Player;

/**
 * Looks up players by BTM number and reads their titles.
 */
interface Player_Lookup_Interface extends Player_Reader_Interface {
    /**
     * Find player by BTM / LTA tennis number.
     *
     * @param string $btm BTM number.
     * @return Player|null
     */
    public function find_player_by_btm( string $btm ): Player|null;

    /**
     * Get titles for player.
     *
     * @param int|null $player_id Player ID.
     * @return array
     */
    public function get_titles_for_player( ?int $player_id ): array;
}
