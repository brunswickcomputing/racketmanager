<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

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

    /**
     * Get the match day label from the day key.
     *
     * @param int|string $day Match day number/key.
     * @return string Match day label or 'Unknown'.
     */
    public static function label( int|string $day ): string {
        $days = self::all();
        $key  = (string) $day;

        return empty( $days[ $key ] ) ? __( 'Unknown', 'racketmanager' ) : $days[ $key ];
    }

    /**
     * Get the match day number from the match day name.
     *
     * @param string $day Match day name.
     * @return int Match day number, or 0 if not found.
     */
    public static function number( string $day ): int {
        $days  = self::all();
        $found = array_search( $day, $days, true );

        return false === $found ? 0 : (int) $found;
    }
}
