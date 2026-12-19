<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\Ports;

use Racketmanager\Domain\Club\Club_Role;

/**
 * Port interface for club roles.
 */
interface Club_Role_Service_Interface {
    /**
     * Set a club role for a user.
     *
     * @param int $club_id Club ID.
     * @param int $role_id Role ID.
     * @param int $user_id User ID.
     * @return bool|Club_Role
     */
    public function set_club_role( int $club_id, int $role_id, int $user_id ): bool|Club_Role;

    /**
     * Reassign a club role to another user.
     *
     * @param mixed $club_role_id Club role ID.
     * @param mixed $user_id      User ID.
     * @return Club_Role|null
     */
    public function reassign_role_user( mixed $club_role_id, mixed $user_id ): ?Club_Role;

    /**
     * Add a club role.
     *
     * @param int $club_id Club ID.
     * @param int $role_id Role ID.
     * @param int $user_id User ID.
     * @return Club_Role
     */
    public function add_club_role( int $club_id, int $role_id, int $user_id ): Club_Role;

    /**
     * Remove a club role.
     *
     * @param int $club_role_id Club role ID.
     * @return void
     */
    public function remove_club_role( int $club_role_id ): void;

    /**
     * Get roles for a club.
     *
     * @param int|null $club_id Club ID.
     * @return array
     */
    public function get_roles_for_club( ?int $club_id ): array;

    /**
     * Get role by ID.
     *
     * @param int|null $role_id Role ID.
     * @return Club_Role|null
     */
    public function get_role( ?int $role_id ): ?Club_Role;
}
