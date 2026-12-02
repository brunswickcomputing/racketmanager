<?php
declare( strict_types=1 );
/**
 * Set_Normalizer API: Set_Normalizer class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain/Scoring
 */

namespace Racketmanager\Domain\Scoring;

use stdClass;

/**
 * Normalizes set scores and custom field set structures across fixtures and rubbers.
 *
 * Preserves the identity of stdClass, real Set_Score instances, and existing arrays.
 * Unsafe objects (such as __PHP_Incomplete_Class from unserializing with allowed_classes => false)
 * are normalized to canonical Set_Score instances when complete, or to a minimal legacy array.
 */
final class Set_Normalizer {

    /**
     * Clean an object's properties into an associative array, stripping null-byte prefixes from private/protected keys.
     *
     * @param object $obj Object to convert.
     * @return array Cleaned associative array.
     */
    public static function clean_object_to_array( object $obj ): array {
        $props = array();
        foreach ( (array) $obj as $k => $v ) {
            if ( '__PHP_Incomplete_Class_Name' === $k ) {
                continue;
            }
            $pos                 = strrpos( (string) $k, "\0" );
            $clean_key           = false !== $pos ? substr( (string) $k, $pos + 1 ) : (string) $k;
            $props[ $clean_key ] = $v;
        }

        return $props;
    }

    /**
     * Normalize a single set representation.
     *
     * - Returns Set_Score instances unchanged.
     * - Returns stdClass instances unchanged (preserving legacy data object contracts).
     * - Returns arrays and non-objects unchanged.
     * - Converts unsafe objects (e.g. __PHP_Incomplete_Class) into canonical Set_Score instances
     *   when complete, or into a minimal legacy array with winner/tiebreak preserved.
     *
     * @param mixed $set Set representation.
     * @return mixed Normalized set representation.
     */
    public static function normalize_set( mixed $set ): mixed {
        if ( $set instanceof Set_Score ) {
            return $set;
        }

        if ( $set instanceof stdClass ) {
            return $set;
        }

        if ( is_array( $set ) || ! is_object( $set ) ) {
            return $set;
        }

        $data       = self::clean_object_to_array( $set );
        $raw_winner = $data['winner'] ?? null;
        $has_winner = is_string( $raw_winner ) && in_array( $raw_winner, array( 'player1', 'player2' ), true );

        // If the object does not have an explicit legacy winner, prefer canonical Set_Score.
        if ( ! $has_winner ) {
            $score = Set_Score::from( $set );
            if ( null !== $score ) {
                return $score;
            }
        }

        $legacy = array();

        $raw_p1 = $data['player1'] ?? $data['home_games'] ?? $data['home'] ?? null;
        if ( null !== $raw_p1 && is_scalar( $raw_p1 ) && ( is_numeric( $raw_p1 ) || '' !== (string) $raw_p1 ) ) {
            $legacy['player1'] = (string) $raw_p1;
        }

        $raw_p2 = $data['player2'] ?? $data['away_games'] ?? $data['away'] ?? null;
        if ( null !== $raw_p2 && is_scalar( $raw_p2 ) && ( is_numeric( $raw_p2 ) || '' !== (string) $raw_p2 ) ) {
            $legacy['player2'] = (string) $raw_p2;
        }

        $raw_home_tb = $data['home_tiebreak'] ?? $data['home_tb'] ?? null;
        $raw_away_tb = $data['away_tiebreak'] ?? $data['away_tb'] ?? null;

        if ( null !== $raw_home_tb && is_scalar( $raw_home_tb ) && is_numeric( $raw_home_tb ) ) {
            $legacy['home_tb'] = (int) $raw_home_tb;
        }
        if ( null !== $raw_away_tb && is_scalar( $raw_away_tb ) && is_numeric( $raw_away_tb ) ) {
            $legacy['away_tb'] = (int) $raw_away_tb;
        }

        $raw_tb = $data['tiebreak'] ?? null;
        if ( null !== $raw_tb && is_scalar( $raw_tb ) && is_numeric( $raw_tb ) ) {
            $legacy['tiebreak'] = (string) $raw_tb;
        } elseif ( isset( $legacy['home_tb'] ) || isset( $legacy['away_tb'] ) ) {
            $legacy['tiebreak'] = (string) ( $legacy['home_tb'] ?? $legacy['away_tb'] );
        }

        $raw_winner = $data['winner'] ?? null;
        if ( is_string( $raw_winner ) && in_array( $raw_winner, array( 'player1', 'player2' ), true ) ) {
            $legacy['winner'] = $raw_winner;
        }

        return $legacy;
    }

    /**
     * Normalize the custom field of a fixture or rubber.
     *
     * Handles objects (including __PHP_Incomplete_Class) by cleaning mangled private property names
     * so that $custom['sets'] can be reliably extracted and normalized.
     *
     * @param mixed $custom Custom payload (array, object, or scalar).
     * @return mixed Normalized custom array or original value.
     */
    public static function normalize_custom( mixed $custom ): mixed {
        if ( is_object( $custom ) ) {
            $custom = self::clean_object_to_array( $custom );
        }

        if ( ! is_array( $custom ) ) {
            return $custom;
        }

        if ( isset( $custom['sets'] ) && is_iterable( $custom['sets'] ) ) {
            $normalized_sets = array();
            foreach ( $custom['sets'] as $key => $set ) {
                $normalized_sets[ $key ] = self::normalize_set( $set );
            }
            $custom['sets'] = $normalized_sets;
        }

        return $custom;
    }
}
