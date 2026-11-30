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
     * (int) substr( $as_of ?? gmdate('Y'), 0, 4 ) - (int) $year_of_birth,
     * returning 0 when year of birth is empty or non-numeric.
     *
     * @param int|string|null $year_of_birth Year of birth (e.g. 1990, '1990').
     * @param string|int|null $as_of Date or year as of which to calculate age (default null = current year).
     * @return int Calculated age in years, or 0 if year of birth is empty or non-numeric.
     */
    public static function calculate( int|string|null $year_of_birth, string|int|null $as_of = null ): int {
        if ( '' === trim( (string) $year_of_birth ) || ! is_numeric( $year_of_birth ) ) {
            return 0;
        }

        $target_year = null !== $as_of && '' !== $as_of
            ? (int) substr( (string) $as_of, 0, 4 )
            : (int) gmdate( 'Y' );

        return $target_year - (int) $year_of_birth;
    }
}
