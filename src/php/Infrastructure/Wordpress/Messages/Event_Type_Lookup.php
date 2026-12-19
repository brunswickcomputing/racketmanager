<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Domain\Competition\Event_Team_Type;
use function __;

/**
 * Provides static lookup helpers for tennis event type labels and team type mappings.
 */
class Event_Type_Lookup {

    /**
     * Get all event types with localised labels.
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
     * Get localised event type label.
     *
     * @param string $type Event type code.
     * @return string Localized event type label or 'Unknown'.
     */
    public static function label( string $type ): string {
        $types = self::all();
        return $types[ $type ] ?? __( 'Unknown', 'racketmanager' );
    }

    /**
     * Map event type to the corresponding club team type.
     *
     * In particular, 'LD' (The League / Ladies and Mixed) competitions use 'XD' club teams.
     *
     * @param string $event_type Event type code.
     * @return string Corresponding club team type code.
     */
    public static function team_type_for_event( string $event_type ): string {
        return Event_Team_Type::for_event( $event_type );
    }
}
