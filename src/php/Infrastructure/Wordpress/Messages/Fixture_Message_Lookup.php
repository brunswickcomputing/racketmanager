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
 * Provides localised fixture-related user message lookup by error code.
 *
 * Maps known validation, authentication, registration, password reset, and form
 * security error codes to translated user-facing messages. Unknown codes are
 * returned unchanged so callers can provide their own fallback handling.
 */
final class Fixture_Message_Lookup {
    /**
     * Fixture not found message.
     *
     * @param ?int $fixture_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function fixture_not_found( ?int $fixture_id = null ): string {
        return sprintf(
            /* translators: %s is the value inserted into the message. */
            __( 'Fixture %s not found', 'racketmanager' ),
            $fixture_id
        );
    }
    /**
     * League not found for fixture message.
     *
     * @param ?int $fixture_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function league_not_found_for_fixture( ?int $fixture_id = null ): string {
        return sprintf(
            /* translators: %d is the value inserted into the message. */
            __( 'League not found for fixture: %d', 'racketmanager' ),
            $fixture_id
        );
    }
}
