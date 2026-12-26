<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Ports;

/**
 * Reads league standings for a season.
 */
interface League_Standings_Reader_Interface {

    /**
     * Retrieves the standings for a league in the specified season.
     *
     * @param int|null $league_id League ID.
     * @param int|null $season Season identifier.
     *
     * @return array League standings data.
     */
    public function get_league_standings( ?int $league_id, ?int $season ): array;
}
