<?php
declare( strict_types=1 );

/**
 * Message lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Tournament;

/**
 * Provides localised tournament-related user message lookup by error code.
 */
final class Tournament_Message_Lookup {
    public static function tournament_not_found( null|int|string $tournament_id ): string {
        if ( $tournament_id ) {
            return sprintf( __( 'Tournament with ID %s not found', 'racketmanager' ), $tournament_id );
        } else {
            return __( 'Tournament not found', 'racketmanager' );
        }
    }
    public static function tournament_deleted( int $tournament_id ):string {
        return sprintf( __( 'Tournament id %s deleted', 'racketmanager' ), $tournament_id );
    }

    public static function tournament_not_deleted( int $tournament_id ):string {
        return sprintf( __( 'Tournament id %s not deleted', 'racketmanager' ), $tournament_id );
    }
    public static function player_not_found( $player_id = null ): string {
        if ( $player_id ) {
            return sprintf( __( 'Player with ID %s not found', 'racketmanager' ), $player_id );
        } else {
            return __( 'Player not found', 'racketmanager' );
        }
    }
    public static function event_not_found( $event_id = null ): string {
        if ( $event_id ) {
            return sprintf( __( 'Event with ID %s not found', 'racketmanager' ), $event_id );
        } else {
            return __( 'Event not found', 'racketmanager' );
        }
    }
    public static function date_missing():string {
        return __( 'Date is missing', 'racketmanager' );
    }
    public static function tournament_entry_not_found():string {
        return __( 'Tournament entry not found', 'racketmanager' );
    }
    public static function no_updates(): string {
        return __( 'No updates', 'racketmanager' );
    }
    public static function tournament_failed_to_save(): string {
        return __( 'Tournament failed to save', 'racketmanager' );
    }
    public static function charge_failed_to_save():string {
        return __( 'Charge failed to save', 'racketmanager' );
    }
}
