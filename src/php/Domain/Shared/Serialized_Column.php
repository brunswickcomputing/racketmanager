<?php
declare( strict_types=1 );
/**
 * Serialized_Column API: Serialized_Column class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain/Shared
 */

namespace Racketmanager\Domain\Shared;

use stdClass;

/**
 * Pure-PHP decoder for legacy PHP-serialized database columns (settings, custom, roster, seasons).
 *
 * Mirrors the WordPress `maybe_unserialize()` / `stripslashes_deep()` contracts without depending on
 * WordPress so that Domain entities and DTOs can hydrate serialized columns:
 *  - non-strings are returned unchanged;
 *  - strings that do not look serialized (`is_serialized()` heuristics) are returned unchanged;
 *  - serialized strings are decoded allowing only `stdClass` (legacy rows store plain data objects);
 *    any other class becomes `__PHP_Incomplete_Class` instead of being instantiated;
 *  - `decode()` returns malformed serialized strings unchanged, whereas `decode_legacy()` keeps the
 *    exact `maybe_unserialize()` contract and yields `false` for them (entity hydration relies on that);
 *  - `unslash()` strips slashes from every string in a nested array/object, like `stripslashes_deep()`.
 */
final class Serialized_Column {

    /**
     * Decode a column value if, and only if, it is a PHP-serialized string.
     *
     * @param mixed $value Raw column value.
     *
     * @return mixed Decoded value, or the original value when it was not serialized.
     */
    public static function decode( mixed $value ): mixed {
        if ( ! is_string( $value ) ) {
            return $value;
        }
        $serialized = trim( $value );
        if ( ! self::is_serialized( $serialized ) ) {
            return $value;
        }
        if ( 'b:0;' === $serialized ) {
            return false;
        }
        $decoded = self::unserialize_safe( $serialized, array( stdClass::class ) );
        return false === $decoded ? $value : $decoded;
    }

    /**
     * Decode a column value with the exact WordPress `maybe_unserialize()` contract.
     *
     * Identical to {@see decode()} except that a string which looks serialized but cannot be
     * unserialized yields `false` (the `unserialize()` failure value) instead of the raw string, so
     * legacy call sites that previously read `maybe_unserialize()` output keep seeing the same types.
     *
     * @param mixed $value Raw column value.
     *
     * @return mixed Decoded value, `false` for a malformed serialized string, or the original value.
     */
    public static function decode_legacy( mixed $value ): mixed {
        if ( ! is_string( $value ) ) {
            return $value;
        }
        $serialized = trim( $value );
        if ( ! self::is_serialized( $serialized ) ) {
            return $value;
        }
        return self::unserialize_safe( $serialized, array( stdClass::class ) );
    }

    /**
     * Decode a column value preferring JSON, falling back safely to serialized PHP if needed.
     *
     * @param mixed      $value           Raw column value.
     * @param array|bool $allowed_classes Classes allowed to be unserialized (default stdClass only).
     *
     * @return mixed Decoded value.
     */
    public static function decode_json_first( mixed $value, array|bool $allowed_classes = array( stdClass::class ) ): mixed {
        if ( ! is_string( $value ) || '' === trim( $value ) ) {
            return $value;
        }

        $trimmed = trim( $value );
        $decoded = json_decode( $trimmed, true );
        if ( JSON_ERROR_NONE === json_last_error() ) {
            return $decoded;
        }

        if ( self::is_serialized( $trimmed ) ) {
            if ( 'b:0;' === $trimmed ) {
                return false;
            }
            return self::unserialize_safe( $trimmed, $allowed_classes );
        }

        return $value;
    }

    /**
     * Safely unserialize PHP serialized data without raising warnings on malformed input.
     *
     * @param string     $serialized      Serialized string.
     * @param array|bool $allowed_classes Classes allowed to be unserialized (default false).
     * @return mixed Deserialized value, or false on error.
     */
    public static function unserialize_safe( string $serialized, array|bool $allowed_classes = false ): mixed {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Safe temporary error handler to suppress warnings on malformed serialized payload.
        set_error_handler( static fn() => true );
        try {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Safe deserialization restricted to allowed classes or primitives only.
            return unserialize( $serialized, array( 'allowed_classes' => $allowed_classes ) );
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Decode a column value and strip slashes from every string it contains.
     *
     * Decodes JSON first, falling back to legacy serialized strings, and unslashes strings.
     *
     * @param mixed $value Raw column value.
     *
     * @return mixed
     */
    public static function decode_unslashed( mixed $value ): mixed {
        return self::unslash( self::decode_json_first( $value ) );
    }

    /**
     * Recursively strip slashes from strings, descending into arrays and object properties.
     *
     * Equivalent to WordPress `stripslashes_deep()`: non-string scalars are returned unchanged and
     * object properties are rewritten in place on the same instance.
     *
     * @param mixed $value Value to unslash.
     *
     * @return mixed
     */
    public static function unslash( mixed $value ): mixed {
        if ( is_string( $value ) ) {
            return stripslashes( $value );
        }
        if ( is_array( $value ) ) {
            foreach ( $value as $key => $item ) {
                $value[ $key ] = self::unslash( $item );
            }
            return $value;
        }
        if ( is_object( $value ) ) {
            if ( $value instanceof \__PHP_Incomplete_Class ) {
                return $value;
            }
            foreach ( get_object_vars( $value ) as $property => $item ) {
                $value->$property = self::unslash( $item );
            }
        }
        return $value;
    }

    /**
     * Decode a column value and coerce the result to an array.
     *
     * `null`, `''`, `false` and malformed serialized strings become an empty array; scalars are wrapped; objects are cast.
     *
     * @param mixed $value Raw column value.
     *
     * @return array
     */
    public static function decode_array( mixed $value ): array {
        $decoded = self::decode_json_first( $value );
        if ( null === $decoded || '' === $decoded || false === $decoded ) {
            return array();
        }
        if ( is_string( $decoded ) && self::is_serialized( trim( $decoded ) ) ) {
            return array(); // Malformed serialized payload: nothing usable to hydrate.
        }
        return (array) $decoded;
    }

    /**
     * Heuristic check for a PHP-serialized string, equivalent to WordPress `is_serialized( $data, true )`.
     *
     * @param string $data Trimmed candidate string.
     *
     * @return bool
     */
    public static function is_serialized( string $data ): bool {
        if ( 'N;' === $data ) {
            return true;
        }
        if ( strlen( $data ) < 4 || ':' !== $data[1] ) {
            return false;
        }
        $last_char = substr( $data, -1 );
        if ( ';' !== $last_char && '}' !== $last_char ) {
            return false;
        }
        $token = $data[0];
        switch ( $token ) {
            case 's':
                if ( '"' !== substr( $data, -2, 1 ) ) {
                    return false;
                }
                // Fall through.
            case 'a':
            case 'O':
            case 'E':
                return (bool) preg_match( "/^$token:[0-9]+:/s", $data );
            case 'b':
            case 'i':
            case 'd':
                return (bool) preg_match( "/^$token:[0-9.E+-]+;$/", $data );
            default:
                return false;
        }
    }
}
