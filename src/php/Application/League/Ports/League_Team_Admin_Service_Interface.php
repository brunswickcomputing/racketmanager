<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Ports;

use Racketmanager\Domain\Competition\League;

/**
 * Port for admin league team management.
 */
interface League_Team_Admin_Service_Interface {
    /**
     * Get the teams that can be added to the league.
     *
     * @param League     $league League.
     * @param string|int $season Season.
     *
     * @return array
     */
    public function get_addable_teams( League $league, string|int $season = '' ): array;

    /**
     * Add teams to a league season.
     *
     * @param object            $league   League object.
     * @param array<int,string> $team_ids Posted team ids.
     * @param int               $season   Season.
     *
     * @return array{count:int, messages:string[], errors:string[]}
     */
    public function add_teams( object $league, array $team_ids, int $season ): array;
}
