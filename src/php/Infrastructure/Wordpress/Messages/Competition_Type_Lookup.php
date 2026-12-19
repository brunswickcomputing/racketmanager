<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use function __;

/**
 * Application lookup for localised competition types.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Competition_Type_Lookup {

    /**
     * Get all competition types with localised labels.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return [
            'cup'        => __( 'cup', 'racketmanager' ),
            'league'     => __( 'league', 'racketmanager' ),
            'tournament' => __( 'tournament', 'racketmanager' ),
        ];
    }

    /**
     * Get localised competition type label.
     *
     * @param string|null $type Competition type key.
     * @return string|false
     */
    public static function label( ?string $type ): string|false {
        $types = self::all();

        return empty( $types[ $type ] ) ? false : $types[ $type ];
    }
}
