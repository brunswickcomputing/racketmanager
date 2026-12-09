<?php
declare( strict_types=1 );
/**
 * Json_Column API: Json_Column class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain/Shared
 */

namespace Racketmanager\Domain\Shared;

/**
 * Pure-PHP decoder for JSON-persisted database columns (settings, custom, roster, seasons, etc.).
 *
 * Replaces legacy Serialized_Column and maybe_unserialize() in custom-table read paths:
 *  - non-strings are returned unchanged;
 *  - null, empty string, or whitespace-only strings return null (or empty array in decode_array);
 *  - valid JSON strings are decoded into associative arrays or scalar values;
 *  - legacy PHP serialized strings (e.g. starting with a:, O:, s:, etc.) are rejected (return null or empty array)
 *    to prevent object injection and runtime deserialization;
 *  - unslash() strips slashes from every string in a nested array/object.
 */
final class Json_Column {

    /**
     * Decode a JSON-persisted column value.
     *
     * @param mixed $value Raw column value.
     * @return mixed Decoded array/scalar, null if empty/invalid/serialized, or non-string unchanged.
     */
    public static function decode( mixed $value ): mixed {
        if ( ! is_string( $value ) ) {
            return $value;
        }

        $trimmed = trim( $value );
        if ( '' === $trimmed ) {
            return null;
        }

        // Reject PHP-serialized strings without unserializing.
        if ( self::is_serialized( $trimmed ) ) {
            return null;
        }

        $decoded = json_decode( $trimmed, true );
        if ( JSON_ERROR_NONE === json_last_error() ) {
            return $decoded;
        }

        return null;
    }

    /**
     * Decode a JSON-persisted roster column value.
     *
     * Returns null if the value is empty, invalid JSON, or a PHP-serialized string.
     * Non-strings are returned unchanged (e.g. array, false, null).
     *
     * @param mixed $value Raw roster column value.
     * @return mixed Decoded roster (array/scalar), null if empty/invalid/serialized string, or non-string unchanged.
     */
    public static function decode_roster( mixed $value ): mixed {
        if ( ! is_string( $value ) ) {
            return $value;
        }

        return self::decode( $value );
    }

    /**
     * Decode a column value and strip slashes from strings.
     *
     * @param mixed $value Raw column value.
     * @return mixed
     */
    public static function decode_unslashed( mixed $value ): mixed {
        $decoded = self::decode( $value );
        return null !== $decoded ? self::unslash( $decoded ) : null;
    }

    /**
     * Decode a column value and coerce the result to an array.
     *
     * Empty, invalid, or serialized values yield an empty array.
     * Objects are cast to array; non-array scalars are wrapped in an array.
     *
     * @param mixed $value Raw column value.
     * @return array<mixed>
     */
    public static function decode_array( mixed $value ): array {
        if ( is_array( $value ) ) {
            return $value;
        }

        $decoded = self::decode( $value );
        if ( null === $decoded || false === $decoded || '' === $decoded ) {
            return array();
        }

        if ( is_array( $decoded ) ) {
            return $decoded;
        }

        if ( is_object( $decoded ) ) {
            return (array) $decoded;
        }

        return array( $decoded );
    }

    /**
     * Recursively strip slashes from strings, descending into arrays and object properties.
     *
     * @param mixed $value Value to unslash.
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
            foreach ( get_object_vars( $value ) as $property => $item ) {
                $value->$property = self::unslash( $item );
            }
        }
        return $value;
    }

    /**
     * Check if a string appears to be a PHP-serialized string (to safely reject it).
     *
     * @param string $data Trimmed candidate string.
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
