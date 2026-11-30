<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Common;

use function apply_filters;

/**
 * Application lookup for sports.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Sport_Lookup {

    /**
     * Get sports.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        $types = [];

        /**
         * Add custom league types.
         *
         * @param array<string, string> $types Sports types.
         * @return array<string, string>
         * @category wp-filter
         */
        $types = apply_filters( 'racketmanager_sports', $types );
        asort( $types );

        return $types;
    }

    /**
     * Get sport label.
     *
     * @param string|null $sport Sport key.
     * @return string|false
     */
    public static function label( ?string $sport ): string|false {
        $sports = self::all();

        return empty( $sports[ $sport ] ) ? false : $sports[ $sport ];
    }
}
