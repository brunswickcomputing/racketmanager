<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Tournament;

/**
 * Domain rules for tournament seed calculations based on team count.
 *
 * @package RacketManager
 * @subpackage Domain\Tournament
 */
class Seed_Rules {

    /**
     * Calculate the number of tournament seeds appropriate for a given team count.
     *
     * @param int|null $num_teams Number of teams in the tournament or draw.
     * @return int Number of seeds (2, 4, 8, 16, 32) or 0 if outside standard thresholds.
     */
    public static function seed_count_for_teams( ?int $num_teams ): int {
        return match ( true ) {
            empty( $num_teams ) => 0,
            $num_teams <= 10    => 2,
            $num_teams <= 20    => 4,
            $num_teams <= 40    => 8,
            $num_teams <= 80    => 16,
            $num_teams <= 132   => 32,
            default             => 0,
        };
    }
}
