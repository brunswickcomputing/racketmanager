<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Common;

use function __;

/**
 * Application lookup for localised age groups.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Age_Group_Lookup {

    /**
     * Get all age groups with localised labels.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return [
            'open'   => __( 'Open', 'racketmanager' ),
            'junior' => __( 'Junior', 'racketmanager' ),
            'senior' => __( 'Senior', 'racketmanager' ),
        ];
    }

    /**
     * Get localised age group label.
     *
     * @param string|null $age_group Age group key.
     * @return string|false Localised age group label or false if not found.
     */
    public static function label( ?string $age_group ): string|false {
        $groups = self::all();
        return empty( $groups[ $age_group ] ) ? false : $groups[ $age_group ];
    }
}
