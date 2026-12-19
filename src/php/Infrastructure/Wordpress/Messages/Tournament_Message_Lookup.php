<?php
declare( strict_types=1 );

/**
 * Message lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Infrastructure\Wordpress\Messages;

/**
 * Provides localised tournament-related user message lookup by error code.
 */
final class Tournament_Message_Lookup {
    /**
     * Returns a localised message indicating that a tournament could not be found.
     *
     * @param null|int|string $tournament_id Tournament identifier, or null when no identifier is available.
     *
     * @return string Localised tournament not found message.
     */
    public static function tournament_not_found( null|int|string $tournament_id ): string {
        if ( $tournament_id ) {
            // Translators: %s is a tournament identifier.
            return sprintf( __( 'Tournament with ID %s not found', 'racketmanager' ), $tournament_id );
        } else {
            return __( 'Tournament not found', 'racketmanager' );
        }
    }

    /**
     * Returns a localised message indicating that a tournament has been deleted.
     *
     * @param int $tournament_id Tournament identifier.
     *
     * @return string Localised tournament deleted message.
     */
    public static function tournament_deleted( int $tournament_id ): string {
        // Translators: %s is a tournament identifier.
        return sprintf( __( 'Tournament id %s deleted', 'racketmanager' ), $tournament_id );
    }

    /**
     * Returns a localised message indicating that a tournament could not be deleted.
     *
     * @param int $tournament_id Tournament identifier.
     *
     * @return string Localised tournament not deleted message.
     */
    public static function tournament_not_deleted( int $tournament_id ): string {
        // Translators: %s is a tournament identifier.
        return sprintf( __( 'Tournament id %s not deleted', 'racketmanager' ), $tournament_id );
    }

    /**
     * Returns a localised message indicating that a player could not be found.
     *
     * @param mixed $player_id Player identifier, or null when no identifier is available.
     *
     * @return string Localised player not found message.
     */
    public static function player_not_found( mixed $player_id = null ): string {
        if ( $player_id ) {
            // Translators: %s is a player identifier.
            return sprintf( __( 'Player with ID %s not found', 'racketmanager' ), $player_id );
        } else {
            return __( 'Player not found', 'racketmanager' );
        }
    }

    /**
     * Returns a localised message indicating that an event could not be found.
     *
     * @param int|string|null $event_id Event identifier, or null when no identifier is available.
     *
     * @return string Localised event not found message.
     */
    public static function event_not_found( int|string|null $event_id = null ): string {
        if ( $event_id ) {
            // Translators: %s is an event identifier.
            return sprintf( __( 'Event with ID %s not found', 'racketmanager' ), $event_id );
        } else {
            return __( 'Event not found', 'racketmanager' );
        }
    }

    /**
     * Returns a localised message indicating that the date is missing.
     *
     * @return string Localised date missing message.
     */
    public static function date_missing(): string {
        return __( 'Date is missing', 'racketmanager' );
    }

    /**
     * Returns a localised message indicating that a tournament entry could not be found.
     *
     * @return string Localised tournament entry not found message.
     */
    public static function tournament_entry_not_found(): string {
        return __( 'Tournament entry not found', 'racketmanager' );
    }

    /**
     * Returns the localised message indicating that no updates are available.
     *
     * @return string Localised no-updates message.
     */
    public static function no_updates(): string {
        return __( 'No updates', 'racketmanager' );
    }

    /**
     * Returns the localised message shown when a tournament cannot be saved.
     *
     * @return string Localised tournament save failure message.
     */
    public static function tournament_failed_to_save(): string {
        return __( 'Tournament failed to save', 'racketmanager' );
    }

    /**
     * Returns the localised message shown when a charge cannot be saved.
     *
     * @return string Localised charge save failure message.
     */
    public static function charge_failed_to_save(): string {
        return __( 'Charge failed to save', 'racketmanager' );
    }
}
