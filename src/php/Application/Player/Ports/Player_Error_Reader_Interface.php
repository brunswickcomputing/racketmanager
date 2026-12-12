<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

/**
 * Reads player errors.
 */
interface Player_Error_Reader_Interface {
    /**
     * Get player errors.
     *
     * @param mixed $status Error status filter.
     * @return array
     */
    public function get_player_errors( mixed $status = null ): array;
}
