<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Domain\Event\Age_Limit_Lookup as Domain_Age_Limit_Lookup;
use function __;

/**
 * Application lookup for localised age limits.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Age_Limit_Lookup {

    /**
     * Get localised age limits for an optional age range filter.
     *
     * @param string|null $age_range Age range filter ('open', 'junior', 'senior', or null for all).
     * @return array<string, string>
     */
    public static function for_range( ?string $age_range = null ): array {
        $translated = [
            'open' => __( 'Open', 'racketmanager' ),
            '8'    => __( 'Under 8', 'racketmanager' ),
            '9'    => __( 'Under 9', 'racketmanager' ),
            '10'   => __( 'Under 10', 'racketmanager' ),
            '11'   => __( 'Under 11', 'racketmanager' ),
            '12'   => __( 'Under 12', 'racketmanager' ),
            '14'   => __( 'Under 14', 'racketmanager' ),
            '16'   => __( 'Under 16', 'racketmanager' ),
            '18'   => __( 'Under 18', 'racketmanager' ),
            '21'   => __( 'Under 21', 'racketmanager' ),
            '30'   => __( 'Over 30', 'racketmanager' ),
            '35'   => __( 'Over 35', 'racketmanager' ),
            '40'   => __( 'Over 40', 'racketmanager' ),
            '45'   => __( 'Over 45', 'racketmanager' ),
            '50'   => __( 'Over 50', 'racketmanager' ),
            '55'   => __( 'Over 55', 'racketmanager' ),
            '60'   => __( 'Over 60', 'racketmanager' ),
            '65'   => __( 'Over 65', 'racketmanager' ),
            '70'   => __( 'Over 70', 'racketmanager' ),
            '75'   => __( 'Over 75', 'racketmanager' ),
            '80'   => __( 'Over 80', 'racketmanager' ),
            '85'   => __( 'Over 85', 'racketmanager' ),
        ];

        $limits = [];
        foreach ( Domain_Age_Limit_Lookup::for_range( $age_range ) as $key => $default_label ) {
            $limits[ $key ] = $translated[ $key ] ?? $default_label;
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
     * Get localised label for an age limit.
     *
     * @param string|null $age_limit Age limit key.
     * @return string
     */
    public static function label( ?string $age_limit ): string {
        $limits = self::for_range();

        return empty( $limits[ $age_limit ] ) ? __( 'Open', 'racketmanager' ) : $limits[ $age_limit ];
    }
}
