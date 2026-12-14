<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Commands;

use Racketmanager\Application\Player\Ports\Player_Registration_Interface;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

/**
 * Handler for executing player profile updates.
 */
readonly class Update_Player_Handler {
    /**
     * Initialises the service with the player service dependency.
     *
     * @param Player_Registration_Interface $player_service Player service instance.
     *
     * @return void
     */
    public function __construct(
        private Player_Registration_Interface $player_service
    ) {
    }

    /**
     * Handles the command to update player details.
     *
     * @param Update_Player_Command $command Command containing the player update data.
     *
     * @return Player Updated player.
     * @throws Validation_Failed_Exception When the command data fails validation.
     */
    public function handle( Update_Player_Command $command ): Player {
        return $this->player_service->amend_player_details(
            $command->player_id,
            $command->to_array()
        );
    }
}
