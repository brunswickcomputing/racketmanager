<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Common;

use function __;

/**
 * Application lookup for localized event types.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Event_Type_Lookup {

    /**
     * Get all event types with localized labels.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return [
            'BS' => __( 'Boys Singles', 'racketmanager' ),
            'GS' => __( 'Girls Singles', 'racketmanager' ),
            'WS' => __( 'Ladies Singles', 'racketmanager' ),
            'MS' => __( 'Mens Singles', 'racketmanager' ),
            'OS' => __( 'Open Singles', 'racketmanager' ),
            'BD' => __( 'Boys Doubles', 'racketmanager' ),
            'GD' => __( 'Girls Doubles', 'racketmanager' ),
            'WD' => __( 'Ladies Doubles', 'racketmanager' ),
            'MD' => __( 'Mens Doubles', 'racketmanager' ),
            'XD' => __( 'Mixed Doubles', 'racketmanager' ),
            'MT' => __( 'Male Team Tennis', 'racketmanager' ),
            'WT' => __( 'Female Team Tennis', 'racketmanager' ),
            'XT' => __( 'Mixed Team Tennis', 'racketmanager' ),
            'OT' => __( 'Open Team Tennis', 'racketmanager' ),
            'LD' => __( 'The League', 'racketmanager' ),
            'SD' => __( 'Singles and Doubles', 'racketmanager' ),
        ];
    }

    /**
     * Get localized event type label.
     *
     * @param string $type Event type code.
     * @return string Localized event type label or 'Unknown'.
     */
    public static function label( string $type ): string {
        $types = self::all();
        return $types[ $type ] ?? __( 'Unknown', 'racketmanager' );
    }
}
