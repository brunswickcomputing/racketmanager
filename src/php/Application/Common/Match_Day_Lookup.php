<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Common;

use function __;

/**
 * Application lookup for localised match days.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Match_Day_Lookup {

    /**
     * Get all match days with localised labels.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return [
            '0' => __( 'Monday', 'racketmanager' ),
            '1' => __( 'Tuesday', 'racketmanager' ),
            '2' => __( 'Wednesday', 'racketmanager' ),
            '3' => __( 'Thursday', 'racketmanager' ),
            '4' => __( 'Friday', 'racketmanager' ),
            '5' => __( 'Saturday', 'racketmanager' ),
            '6' => __( 'Sunday', 'racketmanager' ),
        ];
    }
}
