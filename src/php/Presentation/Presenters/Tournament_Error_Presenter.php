<?php
declare( strict_types=1 );

/**
 * Maps tournament entry validation error codes to localised messages.
 *
 * @package RacketManager
 * @subpackage Presentation
 */

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Application\Tournament\Tournament_Error;

/**
 * Presenter holding the user-visible text for Tournament_Error codes.
 */
final class Tournament_Error_Presenter {
    /**
     * Localised message for a code string; unknown strings are returned unchanged.
     *
     * @param string $error_code Error code.
     * @param array  $context    Scalar context values for placeholders.
     *
     * @return string
     */
    public static function message( string $error_code, array $context = [] ): string {
        $error = Tournament_Error::tryFrom( $error_code );
        return null === $error ? $error_code : self::message_for( $error, $context );
    }

    /**
     * Localised message for an error (exhaustive).
     *
     * @param Tournament_Error $error   Error case.
     * @param array            $context Scalar context values for placeholders.
     *
     * @return string
     */
    public static function message_for( Tournament_Error $error, array $context = [] ): string {
        $name = (string) ( $context['name'] ?? '' );
        $type = (string) ( $context['type'] ?? '' );
        return match ( $error ) {
            Tournament_Error::MUST_BE_LOGGED_IN_TO_ENTER => __( 'You must be logged in to submit an entry', 'racketmanager' ),
            Tournament_Error::CLUB_MEMBERSHIP_REQUIRED   => __( 'Select the club you are a member of', 'racketmanager' ),
            Tournament_Error::EVENT_REQUIRED             => __( 'You must select a event to enter', 'racketmanager' ),
            Tournament_Error::EVENTS_NOT_AVAILABLE       => __( 'One or more selected events are not available for this season', 'racketmanager' ),
            Tournament_Error::TOO_MANY_EVENTS            => __( 'You have entered too many events', 'racketmanager' ),
            Tournament_Error::PARTNER_NO_AGE             => __( 'Partner has no age specified', 'racketmanager' ),
            Tournament_Error::PARTNER_TOO_YOUNG          => __( 'Partner is too young', 'racketmanager' ),
            Tournament_Error::PARTNER_TOO_OLD            => __( 'Partner is too old', 'racketmanager' ),
            Tournament_Error::PARTNER_NOT_ELIGIBLE       => __( 'Partner is not eligible for this event', 'racketmanager' ),
            Tournament_Error::CLOSE_DATE_NOT_SET         => __( 'Tournament close date not set', 'racketmanager' ),
            Tournament_Error::NOT_OPEN_FOR_ENTRIES       => __( 'Tournament not open for entries', 'racketmanager' ),
            Tournament_Error::SEASON_REQUIRED            => __( 'Season is required', 'racketmanager' ),
            Tournament_Error::NO_SEASONS_FOUND           => __( 'No seasons found', 'racketmanager' ),
            Tournament_Error::SEASON_NOT_FOUND           => __( 'Season not found', 'racketmanager' ),
            Tournament_Error::TELEPHONE_REQUIRED         => __( 'Telephone number required', 'racketmanager' ),
            Tournament_Error::EMAIL_REQUIRED             => __( 'Email address is required', 'racketmanager' ),
            Tournament_Error::EMAIL_USED_BY              => sprintf(
                /* translators: %s is the player's name. */
                __( 'Email address already used by %s', 'racketmanager' ),
                $name
            ),
            Tournament_Error::LTA_NUMBER_REQUIRED        => __( 'LTA Tennis Number is required', 'racketmanager' ),
            Tournament_Error::LTA_NUMBER_USED_BY         => sprintf(
                /* translators: %s is the player's name. */
                __( 'LTA Tennis Number already used by %s', 'racketmanager' ),
                $name
            ),
            Tournament_Error::PLAYER_ID_REQUIRED         => __( 'Player id required', 'racketmanager' ),
            Tournament_Error::PLAYER_NOT_FOUND           => __( 'Player not found', 'racketmanager' ),
            Tournament_Error::RULES_NOT_ACCEPTED         => __( 'You must agree to the rules', 'racketmanager' ),
            Tournament_Error::EVENT_ID_NOT_FOUND         => __( 'Event id not found', 'racketmanager' ),
            Tournament_Error::NAME_REQUIRED              => __( 'Name must be specified', 'racketmanager' ),
            Tournament_Error::COMPETITION_NOT_SPECIFIED  => __( 'Competition not specified', 'racketmanager' ),
            Tournament_Error::COMPETITION_NOT_FOUND      => __( 'Competition not found', 'racketmanager' ),
            Tournament_Error::VENUE_REQUIRED             => __( 'Venue is required', 'racketmanager' ),
            Tournament_Error::GRADE_REQUIRED             => __( 'Grade must be specified', 'racketmanager' ),
            Tournament_Error::NUM_ENTRIES_REQUIRED       => __( 'Maximum number of entries must be set', 'racketmanager' ),
            Tournament_Error::ENTRY_EVENTS_UNVERIFIABLE  => __( 'Unable to validate entry events for this competition and season', 'racketmanager' ),
            Tournament_Error::ENTRY_EVENT_INVALID        => __( 'Invalid entry event selected', 'racketmanager' ),
            Tournament_Error::DATE_REQUIRED              => '' !== $type
                ? ucfirst( $type ) . ' ' . __( 'date must be set', 'racketmanager' )
                : __( 'Date must be set', 'racketmanager' ),
            Tournament_Error::DATE_FORMAT_INVALID        => '' !== $type
                ? ucfirst( $type ) . ' ' . __( 'date must be a valid date in Y-m-d format', 'racketmanager' )
                : __( 'Date must be a valid date in Y-m-d format', 'racketmanager' ),
            Tournament_Error::DATE_NOT_AFTER_PREVIOUS    => sprintf(
                /* translators: %1$s is the date, %2$s is the previous date. */
                __( '%1$s date must be after %2$s date', 'racketmanager' ),
                ucfirst( $type ),
                (string) ( $context['prev_type'] ?? '' )
            ),
        };
    }
}
