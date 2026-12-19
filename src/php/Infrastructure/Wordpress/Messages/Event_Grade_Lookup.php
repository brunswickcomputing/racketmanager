<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Domain\Event\Event_Grade_Lookup as Domain_Event_Grade_Lookup;
use function __;

/**
 * Application lookup for localised event grades.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Event_Grade_Lookup {

    /**
     * Get all event grades with localised labels.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        $translated = [
            '1' => __( 'National', 'racketmanager' ),
            '2' => __( 'National', 'racketmanager' ),
            '3' => __( 'Regional', 'racketmanager' ),
            '4' => __( 'County', 'racketmanager' ),
            '5' => __( 'Local', 'racketmanager' ),
            '6' => __( 'Match plays', 'racketmanager' ),
            '7' => __( 'Internal', 'racketmanager' ),
            'U' => __( 'Ungraded', 'racketmanager' ),
        ];

        $grades = [];
        foreach ( Domain_Event_Grade_Lookup::all() as $key => $default_label ) {
            $grades[ $key ] = $translated[ $key ] ?? $default_label;
        }

        return $grades;
    }

    /**
     * Get localised label for an event grade.
     *
     * @param string $grade Grade key.
     * @return string
     */
    public static function label( string $grade ): string {
        $grades = self::all();

        return $grades[ $grade ] ?? __( 'Unknown', 'racketmanager' );
    }
}
