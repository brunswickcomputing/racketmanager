<?php
declare( strict_types=1 );
/**
 * Club_Player_DTO_Assembler class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Player\Services;

use Racketmanager\Domain\Club\Club_Player;
use Racketmanager\Domain\DTO\Club\Club_Player_DTO;
use Racketmanager\Repositories\Interfaces\Club_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Player_Repository_Interface;

/**
 * Single source of truth for projecting a club player registration into a Club_Player_DTO.
 *
 * Resolves the player, the club and the display names of the users who requested, approved and removed the registration.
 */
final readonly class Club_Player_DTO_Assembler {
    /**
     * Initialise the assembler with the persistence ports used to resolve related records.
     *
     * @param Player_Repository_Interface $player_repository Player persistence port.
     * @param Club_Repository_Interface   $club_repository   Club persistence port.
     */
    public function __construct(
        private Player_Repository_Interface $player_repository,
        private Club_Repository_Interface $club_repository,
    ) {}

    /**
     * Assemble the registration DTO.
     *
     * @param Club_Player $registration Club player registration entity.
     *
     * @return Club_Player_DTO|null DTO, or null when the registration's player or club cannot be found.
     */
    public function assemble( Club_Player $registration ): ?Club_Player_DTO {
        $player = $this->player_repository->find( (int) $registration->player_id );
        $club   = $this->club_repository->find_by_id( (int) $registration->club_id );
        if ( ! $player || ! $club ) {
            return null;
        }

        return new Club_Player_DTO(
            player: $player,
            club: $club,
            registration: $registration,
            registered_by: $this->find_display_name( $registration->requested_user ),
            approved_by: $this->find_display_name( $registration->created_user ),
            removed_by: $this->find_display_name( $registration->removed_user ),
        );
    }

    /**
     * Resolve the display name of a user who acted on a registration.
     *
     * @param int|null $user_id User identifier.
     *
     * @return string|null Display name, or null when no user is recorded or found.
     */
    private function find_display_name( ?int $user_id ): ?string {
        if ( empty( $user_id ) ) {
            return null;
        }

        return $this->player_repository->find( $user_id )?->display_name;
    }
}
