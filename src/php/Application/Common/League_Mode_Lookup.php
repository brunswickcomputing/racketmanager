<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Common;

use function __;
use function apply_filters;

/**
 * Application lookup for league modes.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class League_Mode_Lookup {

    /**
     * Get available league modes.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        $modes = [
            'default'      => __( 'Default', 'racketmanager' ),
            'championship' => __( 'Championship', 'racketmanager' ),
        ];

        /**
         * Fired when league modes are built.
         *
         * @param array<string, string> $modes League modes.
         * @return array<string, string>
         * @category wp-filter
         */
        return apply_filters( 'racketmanager_modes', $modes );
    }

    /**
     * Get localised league mode label.
     *
     * @param string|null $mode Mode key.
     * @return string|false
     */
    public static function label( ?string $mode ): string|false {
        $modes = self::all();

        return empty( $modes[ $mode ] ) ? false : $modes[ $mode ];
    }
}
