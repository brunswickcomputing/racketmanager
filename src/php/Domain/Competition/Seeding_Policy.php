<?php
/**
 * Seeding policy: number of seeds and current final selection.
 *
 * @package RacketManager
 * @subpackage Domain
 */

declare( strict_types=1 );

namespace Racketmanager\Domain\Competition;

use Racketmanager\Domain\Tournament\Seed_Rules;

/**
 * Seeding policy.
 */
final class Seeding_Policy {
    /**
     * Number of seeds for a draw.
     *
     * @param int  $num_teams      team count.
     * @param bool $is_consolation consolation flag.
     */
    public static function num_seeds( int $num_teams, bool $is_consolation ): int {
        if ( $is_consolation ) {
            return 0;
        }
        if ( $num_teams <= 0 ) {
            return 2;
        }
        return Seed_Rules::seed_count_for_teams( $num_teams );
    }

    /**
     * Pick the current final: requested, then submitted, then first round key.
     *
     * @param array<int,string> $keys_by_round    keys by round.
     * @param string|null       $requested_final  explicitly requested final.
     * @param string|null       $submitted_final  final supplied by the request.
     */
    public static function current_final( array $keys_by_round, ?string $requested_final, ?string $submitted_final ): string {
        if ( null !== $requested_final && '' !== $requested_final ) {
            return $requested_final;
        }
        if ( null !== $submitted_final && '' !== $submitted_final ) {
            return $submitted_final;
        }
        return isset( $keys_by_round[1] ) ? (string) $keys_by_round[1] : '';
    }
}
