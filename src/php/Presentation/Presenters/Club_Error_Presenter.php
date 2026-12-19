<?php
declare( strict_types=1 );

/**
 * Maps club validation error codes to localised messages.
 *
 * @package RacketManager
 * @subpackage Presentation
 */

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Application\Club\Club_Error;

/**
 * Presenter holding the user-visible text for Club_Error codes.
 */
final class Club_Error_Presenter {
    /**
     * Localised message for a code string; unknown codes are returned unchanged.
     *
     * @param string $error_code Error code.
     * @param array  $context    Scalar context values for placeholders.
     *
     * @return string
     */
    public static function message( string $error_code, array $context = array() ): string {
        $error = Club_Error::tryFrom( $error_code );
        return null === $error ? $error_code : self::message_for( $error, $context );
    }

    /**
     * Localised message for an error (exhaustive).
     *
     * @param Club_Error $error   Error case.
     * @param array      $context Scalar context values for placeholders.
     *
     * @return string
     */
    public static function message_for( Club_Error $error, array $context = array() ): string {
        return match ( $error ) {
            Club_Error::NAME_REQUIRED             => __( 'Name must be specified', 'racketmanager' ),
            Club_Error::SHORTCODE_REQUIRED        => __( 'Shortcode must be specified', 'racketmanager' ),
            Club_Error::TYPE_REQUIRED             => __( 'Type must be specified', 'racketmanager' ),
            Club_Error::ADDRESS_REQUIRED          => __( 'Address must be specified', 'racketmanager' ),
            Club_Error::MATCH_SECRETARY_REQUIRED  => __( 'Match secretary must be specified', 'racketmanager' ),
            Club_Error::MATCH_SECRETARY_NOT_FOUND => __( 'Match secretary not found', 'racketmanager' ),
            Club_Error::TELEPHONE_REQUIRED        => __( 'Telephone number required', 'racketmanager' ),
            Club_Error::EMAIL_REQUIRED            => __( 'Email address is required', 'racketmanager' ),
            Club_Error::EMAIL_ALREADY_USED        => sprintf(
                /* translators: %s is the player's display name. */
                __( 'Email address already used by %s', 'racketmanager' ),
                (string) ( $context['display_name'] ?? '' )
            ),
            Club_Error::CLUB_ROLE_NOT_FOUND       => __( 'Club role not found', 'racketmanager' ),
            Club_Error::USER_REQUIRED             => __( 'User must be specified', 'racketmanager' ),
            Club_Error::USER_NOT_FOUND            => __( 'User not found', 'racketmanager' ),
            Club_Error::CLUB_NOT_FOUND            => __( 'Club not found', 'racketmanager' ),
        };
    }
}
