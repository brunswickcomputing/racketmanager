<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

/**
 * Lists players.
 */
interface Player_Directory_Interface {
    /**
     * Get all players.
     *
     * @param array $args Query arguments.
     * @return array
     */
    public function get_all_players( array $args = array() ): array;
}
