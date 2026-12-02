<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Ports;

use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Result_Entry_Permission;

/**
 * Port interface for fixture permission and authorization checks.
 */
interface Fixture_Permission_Service_Interface {
    /**
     * Check whether fixture update is allowed.
     *
     * @param int|Fixture $fixture_id
     *
     * @return object
     */
    public function is_update_allowed( int|Fixture $fixture_id ): object;

    /**
     * Check whether a player is permitted to enter results for a fixture.
     *
     * @param object $is_update_allowed Permission context from is_update_allowed.
     * @param array  $match_players    Players submitted for the match/rubbers.
     *
     * @return Result_Entry_Permission
     */
    public function can_player_enter_result( object $is_update_allowed, array $match_players ): Result_Entry_Permission;
}
