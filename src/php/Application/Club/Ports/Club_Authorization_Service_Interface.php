<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\Ports;

/**
 * Port interface for club permission checks.
 */
interface Club_Authorization_Service_Interface {
    /**
     * Whether a user is match secretary for a club.
     *
     * @param int $user_id User ID.
     * @param int $club_id Club ID.
     * @return bool
     */
    public function is_user_match_secretary( int $user_id, int $club_id ): bool;

    /**
     * Whether current user can update club.
     *
     * @param int $club_id Club ID.
     * @return bool
     */
    public function can_user_update( int $club_id ): bool;

    /**
     * Whether user can update as captain.
     *
     * @param int $club_id Club ID.
     * @return bool
     */
    public function can_user_update_as_captain( int $club_id ): bool;

    /**
     * Whether user can update players.
     *
     * @param int $club_id Club ID.
     * @return bool
     */
    public function can_user_update_players( int $club_id ): bool;

    /**
     * Whether a player is a captain.
     *
     * @param int $club_id Club ID.
     * @param int $player  Player ID.
     * @return bool
     */
    public function is_player_captain( int $club_id, int $player ): bool;
}
