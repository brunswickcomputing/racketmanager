<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Ports;

/**
 * Port for counting the teams entered in a league for a given season.
 */
interface League_Season_Entry_Count_Interface {
    /**
     * Count the teams entered in a league for a season.
     *
     * @param int    $league_id League ID.
     * @param string $season    Season name.
     * @return int
     */
    public function count_for_season( int $league_id, string $season ): int;
}
