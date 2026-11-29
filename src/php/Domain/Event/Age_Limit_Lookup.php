<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Event;

/**
 * Domain lookup for event age limits and categories.
 *
 * @package RacketManager
 * @subpackage Domain\Event
 */
class Age_Limit_Lookup {

    public const string RANGE_OPEN   = 'open';
    public const string RANGE_JUNIOR = 'junior';
    public const string RANGE_SENIOR = 'senior';

    /**
     * Open age category.
     *
     * @var array<string, string>
     */
    private const array OPEN_LIMITS = [
        'open' => 'Open',
    ];

    /**
     * Junior age limits.
     *
     * @var array<string, string>
     */
    private const array JUNIOR_LIMITS = [
        '8'  => 'Under 8',
        '9'  => 'Under 9',
        '10' => 'Under 10',
        '11' => 'Under 11',
        '12' => 'Under 12',
        '14' => 'Under 14',
        '16' => 'Under 16',
        '18' => 'Under 18',
        '21' => 'Under 21',
    ];

    /**
     * Senior age limits.
     *
     * @var array<string, string>
     */
    private const array SENIOR_LIMITS = [
        '30' => 'Over 30',
        '35' => 'Over 35',
        '40' => 'Over 40',
        '45' => 'Over 45',
        '50' => 'Over 50',
        '55' => 'Over 55',
        '60' => 'Over 60',
        '65' => 'Over 65',
        '70' => 'Over 70',
        '75' => 'Over 75',
        '80' => 'Over 80',
        '85' => 'Over 85',
    ];

    /**
     * Supported age groups.
     *
     * @var array<string, string>
     */
    private const array GROUPS = [
        self::RANGE_OPEN   => 'Open',
        self::RANGE_JUNIOR => 'Junior',
        self::RANGE_SENIOR => 'Senior',
    ];

    /**
     * Get age limits for an optional age range filter ('open', 'junior', 'senior', or null for all).
     *
     * @param string|null $age_range Age range filter.
     * @return array<string, string>
     */
    public static function for_range( ?string $age_range = null ): array {
        $limits = [];

        if ( empty( $age_range ) || self::RANGE_OPEN === $age_range ) {
            $limits += self::OPEN_LIMITS;
        }

        if ( empty( $age_range ) || self::RANGE_JUNIOR === $age_range ) {
            $limits += self::JUNIOR_LIMITS;
        }

        if ( empty( $age_range ) || self::RANGE_SENIOR === $age_range ) {
            $limits += self::SENIOR_LIMITS;
        }

        return $limits;
    }

    /**
     * Get all supported age limits across all ranges.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return self::for_range();
    }

    /**
     * Get the canonical label for an age limit.
     *
     * @param string|null $age_limit Age limit key.
     * @return string Canonical label or 'Open'.
     */
    public static function label( ?string $age_limit ): string {
        $limits = self::all();

        return empty( $limits[ $age_limit ] ) ? 'Open' : $limits[ $age_limit ];
    }

    /**
     * Get all age groups.
     *
     * @return array<string, string>
     */
    public static function groups(): array {
        return self::GROUPS;
    }

    /**
     * Get the canonical label for an age group.
     *
     * @param string|null $age_group Age group key ('open', 'junior', 'senior').
     * @return false|string
     */
    public static function group_label( ?string $age_group ): false|string {
        return empty( self::GROUPS[ $age_group ] ) ? false : self::GROUPS[ $age_group ];
    }
}
