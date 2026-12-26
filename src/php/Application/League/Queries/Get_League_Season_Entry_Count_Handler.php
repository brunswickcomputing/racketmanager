<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;

use Racketmanager\Application\League\Ports\League_Season_Entry_Count_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;

/**
 * Counts league team entries for a requested season.
 */
final readonly class Get_League_Season_Entry_Count_Handler implements League_Season_Entry_Count_Interface {
    /**
     * @param League_Repository_Interface $league_repository League repository port.
     */
    public function __construct( private League_Repository_Interface $league_repository ) {
    }

    /**
     * Count the teams entered in a league for a season.
     *
     * @param int    $league_id League ID.
     * @param string $season    Season name.
     * @return int
     */
    public function count_for_season( int $league_id, string $season ): int {
        return (int) $this->league_repository->query_league_teams(
            $league_id,
            array(
                'count'            => true,
                'season'           => $season,
                'reset_query_args' => true,
                'club'             => false,
            ),
            true
        );
    }
}
