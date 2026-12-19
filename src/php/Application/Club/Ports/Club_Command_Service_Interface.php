<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\Ports;

use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Team\Team;

/**
 * Port interface for changing clubs.
 */
interface Club_Command_Service_Interface {
    /**
     * Add a new club.
     *
     * @param object $club Club data.
     * @return Club
     */
    public function add_club( object $club ): Club;

    /**
     * Update club details.
     *
     * @param int    $id           Club ID.
     * @param object $club_updated Updated club data.
     * @return Club|bool
     */
    public function update_club( int $id, object $club_updated ): Club|bool;

    /**
     * Remove a club.
     *
     * @param int $club_id Club ID.
     * @return void
     */
    public function remove_club( int $club_id ): void;

    /**
     * Create a new team for a club.
     *
     * @param int|null $club_id Club ID.
     * @param string   $type    Team type.
     * @return Team
     */
    public function create_team( ?int $club_id, string $type ): Team;
}
