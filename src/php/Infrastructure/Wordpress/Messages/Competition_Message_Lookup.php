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
 * Provides localised competition-related user message lookup by error code.
 */
final class Competition_Message_Lookup {
    /**
     * Returns a localised message indicating that no league was found for the specified event.
     *
     * @param int|null $event_id Event identifier, or null if no event identifier is available.
     *
     * @return string Localised league-not-found message for the event.
     */
    public static function league_not_found_for_event( ?int $event_id = null ): string {
        // Translators: %d is the event identifier.
        return sprintf( __( 'League not found for event: %d', 'racketmanager' ), $event_id );
    }

    /**
     * Returns a localised message indicating that the secretary email was not found for the specified entity.
     *
     * @param string $entity_string Entity name or label used in the message.
     *
     * @return string Localised secretary-email-not-found message.
     */
    public static function secretary_email_not_found( string $entity_string ): string {
        // Translators: %s is the entity name or label.
        return sprintf( __( '%s secretary email not found', 'racketmanager' ), ucfirst( $entity_string ) );
    }

    /**
     * Returns a localised message indicating that the specified notification type is invalid.
     *
     * @param string $type Notification type that failed validation.
     *
     * @return string Localised invalid notification type message.
     */
    public static function invalid_notification_type( string $type ): string {
        // Translators: %s is the notification type.
        return sprintf( __( '%s is not valid as a notification type', 'racketmanager' ), $type );
    }

    /**
     * Returns a localised message indicating that a tournament could not be found.
     *
     * @param null|int|string $tournament_id Tournament identifier, or null when no identifier is available.
     *
     * @return string Localised tournament not found message.
     */
    public static function tournament_not_found( null|int|string $tournament_id ): string {
        if ( $tournament_id ) {
            // Translators: %s is the tournament identifier.
            return sprintf( __( 'Tournament with ID %s not found', 'racketmanager' ), $tournament_id );
        } else {
            return __( 'Tournament not found', 'racketmanager' );
        }
    }

    /**
     * Returns a localised message indicating that a competition could not be found.
     *
     * @param int|string|null $competition_id Competition identifier, or null when no identifier is available.
     *
     * @return string Localised competition not found message.
     */
    public static function competition_not_found( int|string|null $competition_id = null ): string {
        if ( $competition_id ) {
            // Translators: %s is the competition identifier.
            return sprintf( __( 'Competition with ID %s not found', 'racketmanager' ), $competition_id );
        } else {
            return __( 'Competition not found', 'racketmanager' );
        }
    }

    /**
     * Returns a localised message indicating that the competition update failed.
     *
     * @return string Localised competition update failure message.
     */
    public static function competition_not_updated(): string {
        return __( 'Failed to update competition', 'racketmanager' );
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
            // Translators: %s is the event identifier.
            return sprintf( __( 'Event with ID %s not found', 'racketmanager' ), $event_id );
        } else {
            return __( 'Event not found', 'racketmanager' );
        }
    }

    /**
     * Returns a localised message indicating that a season could not be found.
     *
     * @param int|null $season Season number, or null when no season is available.
     *
     * @return string Localised season not found message.
     */
    public static function season_not_found( ?int $season = null ): string {
        if ( $season ) {
            // Translators: %d is the season number.
            return sprintf( __( 'Season %d not found', 'racketmanager' ), $season );
        } else {
            return __( 'Season not found', 'racketmanager' );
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
}
