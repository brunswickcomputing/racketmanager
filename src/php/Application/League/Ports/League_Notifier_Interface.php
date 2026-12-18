<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Ports;

use Racketmanager\Domain\Competition\League;

/**
 * Port for sending league notifications.
 */
interface League_Notifier_Interface {

    /**
     * Notify league teams that a team has withdrawn.
     *
     * @param League $league  League.
     * @param int    $team_id Withdrawn team ID.
     * @param string $season  Season.
     * @return bool True when sent.
     */
    public function send_team_withdrawn( League $league, int $team_id, string $season ): bool;
}
