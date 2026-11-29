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
        if ( empty( $num_teams ) ) {
            return 0;
        }

        if ( $num_teams <= 10 ) {
            return 2;
        }

        if ( $num_teams <= 20 ) {
            return 4;
        }

        if ( $num_teams <= 40 ) {
            return 8;
        }

        if ( $num_teams <= 80 ) {
            return 16;
        }

        if ( $num_teams <= 132 ) {
            return 32;
        }

        return 0;
    }
}
