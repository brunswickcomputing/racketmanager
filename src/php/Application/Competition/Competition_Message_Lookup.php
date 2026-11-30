<?php
declare( strict_types=1 );

/**
 * Message lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Competition;

/**
 * Provides localised competition-related user message lookup by error code.
 */
final class Competition_Message_Lookup {
    public static function league_not_found_for_event( ?int $event_id = null ): string {
        return sprintf( __( 'League not found for event: %d', 'racketmanager' ), $event_id );
    }
    public static function secretary_email_not_found( string $string ): string {
        return sprintf( __( '%s secretary email not found', 'racketmanager' ), ucfirst( $string ) );
    }
    public static function invalid_notification_type( string $type ): string {
        return sprintf( __( '%s is not valid as a notification type', 'racketmanager' ), $type );
    }
    public static function tournament_not_found( null|int|string $tournament_id ): string {
        if ( $tournament_id ) {
            return sprintf( __( 'Tournament with ID %s not found', 'racketmanager' ), $tournament_id );
        } else {
            return __( 'Tournament not found', 'racketmanager' );
        }
    }
    public static function competition_not_found( $competition_id = null ): string {
        if ( $competition_id ) {
            return sprintf( __( 'Competition with ID %s not found', 'racketmanager' ), $competition_id );
        } else {
            return __( 'Competition not found', 'racketmanager' );
        }
    }
    public static function competition_not_updated(): string {
        return __( 'Failed to update competition', 'racketmanager' );
    }
    public static function event_not_found( $event_id = null ): string {
        if ( $event_id ) {
            return sprintf( __( 'Event with ID %s not found', 'racketmanager' ), $event_id );
        } else {
            return __( 'Event not found', 'racketmanager' );
        }
    }
    public static function season_not_found( ?int $season = null ): string {
        if ( $season ) {
            return sprintf( __( 'Season %d not found', 'racketmanager' ), $season );
        } else {
            return __( 'Season not found', 'racketmanager' );
        }
    }
    public static function date_missing():string {
        return __( 'Date is missing', 'racketmanager' );
    }
}
