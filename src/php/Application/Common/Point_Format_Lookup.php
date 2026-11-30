<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Common;

use function apply_filters;

/**
 * Application lookup for league point formats.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Point_Format_Lookup {

    /**
     * Get available point formats.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        $point_formats = [
            '%s:%s'       => '%s:%s',
            '%s'          => '%s',
            '%d:%d'       => '%d:%d',
            '%d - %d'     => '%d - %d',
            '%d'          => '%d',
            '%.1f:%.1f'   => '%f:%f',
            '%.1f - %.1f' => '%f - %f',
            '%.1f'        => '%f',
        ];

        /**
         * Fired when league point formats are built.
         *
         * @param array<string, string> $point_formats Point formats.
         * @return array<string, string>
         * @category wp-filter
         */
        return apply_filters( 'racketmanager_point_formats', $point_formats );
    }
}
