<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Match;

/**
 * Domain lookup for match scheduling days of the week.
 *
 * Provides canonical day names, day numbers, and lookup helpers.
 *
 * @package RacketManager
 * @subpackage Domain\Match
 */
class Match_Day {

    /**
     * Map of day number strings to canonical day names.
     *
     * @var array<string, string>
     */
    private const array DAYS = [
        '0' => 'Monday',
        '1' => 'Tuesday',
        '2' => 'Wednesday',
        '3' => 'Thursday',
        '4' => 'Friday',
        '5' => 'Saturday',
        '6' => 'Sunday',
    ];

    /**
     * Get all match days mapped from numeric string index ('0'-'6') to canonical day name.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return self::DAYS;
    }

    /**
     * Get the canonical match day name from a day number.
     *
     * @param int|string|null $match_day_num Day number or numeric string.
     * @return string Canonical day name or 'Unknown'.
     */
    public static function label( int|string|null $match_day_num ): string {
        if ( ! is_numeric( $match_day_num ) ) {
            return 'Unknown';
        }

        $key = (string) (int) $match_day_num;

        return self::DAYS[ $key ] ?? 'Unknown';
    }

    /**
     * Get the match day number from the day name.
     *
     * @param string $match_day Day name (e.g. 'Monday', 'Tuesday').
     * @return int Day index (0-6) or 0 if not found.
     */
    public static function number( string $match_day ): int {
        $day = array_search( $match_day, self::DAYS, true );
        return false !== $day ? (int) $day : 0;
    }
}
