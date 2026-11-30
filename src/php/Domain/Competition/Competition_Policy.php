<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition;

/**
 * Policy for Competition logic.
 */
class Competition_Policy {
    /**
     * Generates cup final round metadata for the specified number of rounds.
     *
     * @param int $max_rounds Maximum number of cup rounds to generate.
     *
     * @return array Array of cup final definitions indexed by final key.
     */
    public static function generate_cup_finals( int $max_rounds = 4 ): array {
        $finals = [];
        $r      = $max_rounds;
        for ( $round = 1; $round <= $max_rounds; ++$round ) {
            $num_teams      = pow( 2, $round );
            $num_matches    = $num_teams / 2;
            $key            = Final_Round_Lookup::key( (int) $num_teams );
            $name           = Final_Round_Lookup::name( $key );
            $finals[ $key ] = [
                'key'         => $key,
                'name'        => $name,
                'num_matches' => $num_matches,
                'num_teams'   => $num_teams,
                'round'       => $r,
            ];
            --$r;
        }
        return $finals;
    }
}
