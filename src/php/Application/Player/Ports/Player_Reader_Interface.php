<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

use Racketmanager\Domain\Player\Player;

/**
 * Reads individual players by id or name.
 */
interface Player_Reader_Interface {
    /**
     * Get player by ID.
     *
     * @param int|null $player_id Player ID.
     * @return Player
     */
    public function get_player( ?int $player_id ): Player;

    /**
     * Get player by name.
     *
     * @param string $name Player name.
     * @return Player|null
     */
    public function get_player_by_name( string $name ): Player|null;
}
