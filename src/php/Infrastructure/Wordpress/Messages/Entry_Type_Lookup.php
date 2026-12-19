<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use function __;

/**
 * Application lookup for entry types.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Entry_Type_Lookup {

    /**
     * Get available entry types.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return [
            'team'   => __( 'Team', 'racketmanager' ),
            'player' => __( 'Player', 'racketmanager' ),
        ];
    }

    /**
     * Get localised entry type label.
     *
     * @param string|null $type Entry type key.
     * @return string|false
     */
    public static function label( ?string $type ): string|false {
        $entry_types = self::all();

        return empty( $entry_types[ $type ] ) ? false : $entry_types[ $type ];
    }
}
