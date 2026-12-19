<?php
declare( strict_types=1 );

/**
 * Authentication and form error code lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Infrastructure\Wordpress\Messages;

/**
 * Provides localised club-related user message lookup by error code.
 *
 * Maps known validation, authentication, registration, password reset, and form
 * security error codes to translated user-facing messages. Unknown codes are
 * returned unchanged so callers can provide their own fallback handling.
 */
final class Club_Message_Lookup {
    /**
     * Club not found message.
     *
     * @param mixed $club_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function club_not_found( $club_id = null ): string {
        if ( $club_id ) {
            return sprintf(
                /* translators: %s is the value inserted into the message. */
                __( 'Club with ID %s not found', 'racketmanager' ),
                $club_id
            );
        } else {
            return __( 'Club not found', 'racketmanager' );
        }
    }
    /**
     * Club shortcode not found message.
     *
     * @param mixed $club_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function club_shortcode_not_found( $club_id = null ): string {
        return sprintf(
            /* translators: %s is the value inserted into the message. */
            __( 'Club with shortcode %s not found', 'racketmanager' ),
            $club_id
        );
    }
}
