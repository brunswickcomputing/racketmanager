<?php
declare( strict_types=1 );

/**
 * Authentication and form error code lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Fixture;

/**
 * Provides localised fixture-related user message lookup by error code.
 *
 * Maps known validation, authentication, registration, password reset, and form
 * security error codes to translated user-facing messages. Unknown codes are
 * returned unchanged so callers can provide their own fallback handling.
 */
final class Fixture_Message_Lookup {
    public static function fixture_not_found( ?int $fixture_id = null ): string {
        return sprintf( __( 'Fixture %s not found', 'racketmanager' ), $fixture_id );
    }
    public static function league_not_found_for_fixture( ?int $fixture_id = null ): string {
        return sprintf( __( 'League not found for fixture: %d', 'racketmanager' ), $fixture_id );
    }
}
