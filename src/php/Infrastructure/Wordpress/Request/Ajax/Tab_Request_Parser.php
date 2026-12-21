<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Ajax;

use function is_scalar;
use function preg_match;
use function sanitize_text_field;
use function wp_unslash;

/**
 * Parses AJAX tab navigation request values.
 */
final class Tab_Request_Parser {
    /**
     * Parse the requested season.
     *
     * @param array<string, mixed> $request Request data.
     * @return string|null Sanitised season name, or null when missing or malformed.
     */
    public static function season( array $request ): ?string {
        if ( ! isset( $request['season'] ) || ! is_scalar( $request['season'] ) ) {
            return null;
        }
        $season = sanitize_text_field( wp_unslash( (string) $request['season'] ) );
        if ( '' === $season || ! preg_match( '/^[A-Za-z0-9 _-]+$/', $season ) ) {
            return null;
        }
        return $season;
    }
}
