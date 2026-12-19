<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Domain\Match\Match_Type;
use function __;

/**
 * Application lookup for match types.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Match_Type_Lookup {

    /**
     * Get all match types with localised labels.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        $translated = [
            Match_Type::TYPE_SINGLES => __( 'Singles', 'racketmanager' ),
            Match_Type::TYPE_DOUBLES => __( 'Doubles', 'racketmanager' ),
        ];

        $types = [];
        foreach ( Match_Type::all() as $key => $default_label ) {
            $types[ $key ] = $translated[ $key ] ?? $default_label;
        }

        return $types;
    }

    /**
     * Get localised match type label.
     *
     * @param string|null $match_type Match type key ('S', 'D').
     * @return false|string Localised match type, or false when not found.
     */
    public static function label( ?string $match_type ): false|string {
        $match_types = self::all();

        return $match_types[ $match_type ] ?? false;
    }

    /**
     * Get match type key from the name.
     *
     * @param string $name Match type name.
     * @return false|string Key or false if not found.
     */
    public static function key( string $name ): false|string {
        $match_types = self::all();

        return array_search( $name, $match_types, true );
    }
}
