<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use function __;

/**
 * Application lookup for ranking types.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Ranking_Type_Lookup {

    /**
     * Get available ranking types.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return [
            'auto'   => __( 'Automatic', 'racketmanager' ),
            'manual' => __( 'Manual', 'racketmanager' ),
        ];
    }

    /**
     * Get localized ranking type label.
     *
     * @param string|null $type Ranking type key.
     * @return string|false
     */
    public static function label( ?string $type ): string|false {
        $types = self::all();

        return empty( $types[ $type ] ) ? false : $types[ $type ];
    }
}
