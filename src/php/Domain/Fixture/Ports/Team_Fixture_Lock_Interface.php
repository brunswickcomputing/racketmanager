<?php
/**
 * Team fixture locking port.
 *
 * @package Racketmanager\Domain\Fixture\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Domain\Fixture\Ports;

use Racketmanager\Domain\Fixture\Fixture;

interface Team_Fixture_Lock_Interface {
    /**
     * Lock a team's fixtures for the duration of the caller's transaction; throw if the read fails.
     *
     * @param int    $league_id League identifier.
     * @param string $season Season identifier.
     * @param int    $team_id Team identifier.
     * @return Fixture[] Locked fixtures.
     */
    public function lock_team_fixtures( int $league_id, string $season, int $team_id ): array;
}
