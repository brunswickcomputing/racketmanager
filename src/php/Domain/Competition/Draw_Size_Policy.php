<?php
/**
 * Draw size policy: standard knockout progression for a team count.
 *
 * @package RacketManager
 * @subpackage Domain
 */

declare( strict_types=1 );

namespace Racketmanager\Domain\Competition;

/**
 * Draw size policy.
 */
final class Draw_Size_Policy {
    /**
     * Standard progression for a knockout draw.
     *
     * @param int  $num_teams      entry count.
     * @param int  $num_match_days configured number of rounds for the season.
     * @param bool $is_active      competition is active.
     * @param bool $is_complete    competition is complete.
     *
     * @return array{num_teams: int, num_advance: int, num_rounds: int, num_teams_first_round: int}
     */
    public static function standard_progression( int $num_teams, int $num_match_days, bool $is_active, bool $is_complete ): array {
        $num_advance = (int) pow( 2, $num_match_days );
        $use_teams   = $is_active || $is_complete || $num_teams > $num_advance;

        if ( $use_teams ) {
            $num_rounds            = (int) ceil( log( max( 1, $num_teams ), 2 ) );
            $num_teams_first_round = (int) pow( 2, $num_rounds );
        } else {
            $num_teams_first_round = $num_advance;
            $num_rounds            = $num_match_days;
        }

        return array(
            'num_teams'             => $num_teams,
            'num_advance'           => $num_advance,
            'num_rounds'            => $num_rounds,
            'num_teams_first_round' => $num_teams_first_round,
        );
    }
}
