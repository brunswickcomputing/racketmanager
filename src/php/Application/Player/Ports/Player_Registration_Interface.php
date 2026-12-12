<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

use Racketmanager\Domain\Player\Player;
use WP_Error;


/**
 * Creates and amends players from request data.
 */
interface Player_Registration_Interface {
    /**
     * Add a new player from request data.
     *
     * @param array|null $request Player request data.
     * @return Player|WP_Error
     */
    public function add_new_player( ?array $request = null ): Player|WP_Error;

    /**
     * Amend player details.
     *
     * @param int|null   $player_id Player ID.
     * @param array|null $request   Request data.
     * @return Player|WP_Error
     */
    public function amend_player_details( ?int $player_id, ?array $request = null ): Player|WP_Error;
}
