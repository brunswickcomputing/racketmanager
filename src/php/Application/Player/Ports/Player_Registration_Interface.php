<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Player\Exceptions\Duplicate_BTM_Exception;
use Racketmanager\Domain\Player\Exceptions\Duplicate_Email_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Exists_Exception;

/**
 * Creates and amends players from request data.
 */
interface Player_Registration_Interface {
    /**
     * Add a new player from request data.
     *
     * @param array|null $request Player request data.
     * @return Player
     * @throws Validation_Failed_Exception When the request fails validation.
     * @throws Player_Exists_Exception When the player already exists.
     * @throws Duplicate_Email_Exception When the email is already used.
     * @throws Duplicate_BTM_Exception When the LTA Tennis number is already used.
     */
    public function add_new_player( ?array $request = null ): Player;

    /**
     * Amend player details.
     *
     * @param int|null   $player_id Player ID.
     * @param array|null $request   Request data.
     * @return Player
     * @throws Validation_Failed_Exception When the request fails validation.
     */
    public function amend_player_details( ?int $player_id, ?array $request = null ): Player;
}
