<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

/**
 * Reads competition players.
 */
interface Player_Competition_Roster_Interface extends Player_Reader_Interface {
    /**
     * Retrieves a unique list of active player names for a competition/season.
     *
     * @param int|null    $competition_id Competition ID.
     * @param string|null $season         Season name.
     * @return array
     */
    public function get_players_for_competition( ?int $competition_id, ?string $season ): array;
}
