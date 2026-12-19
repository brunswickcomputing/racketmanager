<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Application\Player\Player_Error;

/**
 * Maps Player_Error codes to localised text.
 */
final class Player_Error_Message {
    /**
     * Localised message for an error code; unknown codes are returned unchanged.
     *
     * @param string $error_code Error code value.
     * @param array  $context    Scalar context values for placeholders.
     *
     * @return string
     */
    public static function message( string $error_code, array $context = array() ): string {
        $error = Player_Error::tryFrom( $error_code );

        return null === $error ? $error_code : self::message_for( $error, $context );
    }

    /**
     * Localised message for an error (exhaustive).
     *
     * @param Player_Error $error   Error case.
     * @param array        $context Scalar context values for placeholders.
     *
     * @return string
     */
    public static function message_for( Player_Error $error, array $context = array() ): string {
        $name = (string) ( $context['name'] ?? '' );

        return match ( $error ) {
            Player_Error::FIRST_NAME_REQUIRED        => __( 'First name is required', 'racketmanager' ),
            Player_Error::SURNAME_REQUIRED           => __( 'Surname is required', 'racketmanager' ),
            Player_Error::GENDER_REQUIRED            => __( 'Gender is required', 'racketmanager' ),
            Player_Error::TELEPHONE_REQUIRED         => __( 'Telephone number required', 'racketmanager' ),
            Player_Error::EMAIL_REQUIRED             => __( 'Email address is required', 'racketmanager' ),
            Player_Error::EMAIL_ALREADY_USED         => sprintf(
                /* translators: %s is the player's name. */
                __( 'Email address already used by %s', 'racketmanager' ),
                $name
            ),
            Player_Error::LTA_NUMBER_REQUIRED        => __( 'LTA Tennis Number is required', 'racketmanager' ),
            Player_Error::LTA_NUMBER_ALREADY_USED    => sprintf(
                /* translators: %s is the player's name. */
                __( 'LTA Tennis Number already used by %s', 'racketmanager' ),
                $name
            ),
            Player_Error::PLAYER_ID_REQUIRED         => __( 'Player id required', 'racketmanager' ),
            Player_Error::PLAYER_NOT_FOUND           => __( 'Player not found', 'racketmanager' ),
            Player_Error::SEARCH_STRING_NOT_SUPPLIED => __( 'Search string not supplied', 'racketmanager' ),
        };
    }
}
