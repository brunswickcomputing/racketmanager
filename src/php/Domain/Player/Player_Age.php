<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Player;

/**
 * Domain service for calculating player age.
 *
 * @package RacketManager
 * @subpackage Domain\Player
 */
class Player_Age {

    /**
     * Calculate player age from year of birth.
     *
     * Mirrors the existing codebase calculation:
     * (int) substr( $as_of, 0, 4 ) - (int) $year_of_birth. The as-of value is required
     * (the domain never reads the clock); returns 0 when year of birth is empty or
     * non-numeric, or when $as_of does not start with a 4-digit year.
     *
     * @param int|string|null $year_of_birth Year of birth (e.g. 1990, '1990').
     * @param string|int      $as_of Date or year as of which to calculate age.
     * @return int Calculated age in years, or 0 if year of birth is empty or non-numeric.
     */
    public static function calculate( int|string|null $year_of_birth, string|int $as_of ): int {
        if ( '' === trim( (string) $year_of_birth ) || ! is_numeric( $year_of_birth ) ) {
            return 0;
        }

        if ( 1 !== preg_match( '/^\d{4}/', (string) $as_of ) ) {
            return 0;
        }

        $target_year = (int) substr( (string) $as_of, 0, 4 );

        return $target_year - (int) $year_of_birth;
    }
}
