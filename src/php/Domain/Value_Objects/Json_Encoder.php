<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Value_Objects;

use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;
use stdClass;

/** Native JSON encoding with the same UTF-8 recovery as WordPress's default encoder. */
final class Json_Encoder {
    /**
     * Encodes a value as a JSON string, attempting to handle invalid UTF-8 input when encoding fails.
     *
     * @param mixed $value Value to encode.
     *
     * @return string|false JSON-encoded string, or false if encoding fails.
     * @throws Plugin_Exception If encoding fails.
     */
    public static function encode( mixed $value ): string|false {
        $json = json_encode( $value );
        if ( false !== $json || JSON_ERROR_UTF8 !== json_last_error() ) {
            return $json;
        }

        if ( ! function_exists( 'mb_convert_encoding' ) ) {
            return json_encode( $value, JSON_INVALID_UTF8_SUBSTITUTE );
        }

        try {
            $encoded = json_encode( self::sanitize( $value, 512 ) );
        } catch ( Plugin_Exception ) {
            $encoded = false;
        }

        return $encoded;
    }

    /**
     * Sanitises a value by converting strings to UTF-8 and recursively processing arrays and objects.
     *
     * @param mixed $value Value to sanitize.
     * @param int   $depth Maximum remaining recursion depth.
     *
     * @return mixed Sanitized value with strings normalized to UTF-8.
     * @throws Plugin_Exception If the recursion depth limit is exceeded.
     */
    private static function sanitize( mixed $value, int $depth ): mixed {
        if ( $depth < 0 ) {
            throw new Plugin_Exception( 'Reached depth limit' );
        }

        if ( is_string( $value ) ) {
            return self::sanitize_string( $value );
        }

        if ( is_array( $value ) || is_object( $value ) ) {
            return self::sanitize_collection( $value, $depth - 1 );
        }

        return $value;
    }

    /**
     * Normalises string encoding to UTF-8.
     *
     * @param string $value String to convert.
     *
     * @return string UTF-8 encoded string.
     */
    private static function sanitize_string( string $value ): string {
        $encoding = mb_detect_encoding( $value, mb_detect_order(), true ) ?: 'UTF-8';

        return mb_convert_encoding( $value, 'UTF-8', $encoding );
    }

    /**
     * Recursively sanitises array and object collections.
     *
     * @param array|object $collection  Array or object to process.
     * @param int          $next_depth  Remaining depth for nested items.
     *
     * @return array|stdClass Sanitized collection.
     * @throws Plugin_Exception If the recursion depth limit is exceeded.
     */
    private static function sanitize_collection( array|object $collection, int $next_depth ): array|stdClass {
        $is_array = is_array( $collection );
        $result   = $is_array ? array() : new stdClass();

        foreach ( $collection as $key => $item ) {
            $sanitized_key  = is_string( $key ) ? self::sanitize( $key, $next_depth ) : $key;
            $sanitized_item = self::sanitize( $item, $next_depth );

            if ( $is_array ) {
                $result[ $sanitized_key ] = $sanitized_item;
            } else {
                $result->{$sanitized_key} = $sanitized_item;
            }
        }

        return $result;
    }
}
