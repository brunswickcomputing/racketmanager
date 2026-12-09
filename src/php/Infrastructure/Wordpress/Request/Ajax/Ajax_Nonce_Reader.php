<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Ajax;

use function array_key_exists;
use function is_string;
use function sanitize_text_field;
use function wp_unslash;

/**
 * Extracts, sanitises, and unslashes nonce tokens from request inputs.
 */
class Ajax_Nonce_Reader {

    /**
     * Read and sanitize a nonce from the supplied request array or the global $_REQUEST superglobal.
     *
     * @param string                    $field   Field name containing the nonce token.
     * @param array<string, mixed>|null $request Optional request array to inspect instead of $_REQUEST.
     *
     * @return string|null Sanitised nonce string, empty string if non-string supplied, or null if missing.
     */
    public function read_nonce( string $field, ?array $request = null ): ?string {
        $source = $request ?? $_REQUEST;

        if ( ! isset( $source[ $field ] ) && ! array_key_exists( $field, $source ) ) {
            return null;
        }

        $raw_value = $source[ $field ];

        if ( ! is_string( $raw_value ) ) {
            return '';
        }

        return sanitize_text_field( wp_unslash( $raw_value ) );
    }
}
