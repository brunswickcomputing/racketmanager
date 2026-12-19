<?php
/**
 * Presenter holding the user-visible text for Finance_Error codes
 *
 * @package RacketManager
 * @subpackage Presentation/Presenters
 */

declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Application\Finance\Finance_Error;

/**
 * Maps Finance_Error codes to localised text.
 */
final class Finance_Error_Presenter {
    /**
     * Localised message for a code string; unknown codes are returned unchanged.
     *
     * @param string $error_code Error code.
     * @param array  $context    Scalar context values for placeholders.
     *
     * @return string
     */
    public static function message( string $error_code, array $context = array() ): string {
        $error = Finance_Error::tryFrom( $error_code );
        return null === $error ? $error_code : self::message_for( $error, $context );
    }

    /**
     * Localised message for an error (exhaustive).
     *
     * @param Finance_Error $error   Error case.
     * @param array         $context Scalar context values for placeholders.
     *
     * @return string
     */
    public static function message_for( Finance_Error $error, array $context = array() ): string {
        return match ( $error ) {
            Finance_Error::MODAL_NOT_SUPPLIED        => __( 'Modal name not supplied', 'racketmanager' ),
            Finance_Error::STATUS_REQUIRED           => __( 'Status must be set', 'racketmanager' ),
            Finance_Error::NEW_VALUE_NOT_FOUND       => __( 'New value not found', 'racketmanager' ),
            Finance_Error::ORIGINAL_VALUE_NOT_FOUND  => __( 'Original value not found', 'racketmanager' ),
            Finance_Error::VALUES_DO_NOT_MATCH       => __( 'Passed values do not match', 'racketmanager' ),
            Finance_Error::COMPETITION_NOT_SPECIFIED => __( 'Competition not specified', 'racketmanager' ),
            Finance_Error::COMPETITION_NOT_FOUND     => __( 'Competition not found', 'racketmanager' ),
            Finance_Error::COMPETITION_ALREADY_FOUND => __( 'Competition already found', 'racketmanager' ),
            Finance_Error::SEASON_REQUIRED           => __( 'Season is required', 'racketmanager' ),
            Finance_Error::TYPED_DATE_REQUIRED       => ucfirst( (string) ( $context['type'] ?? '' ) ) . ' ' . __( 'date must be set', 'racketmanager' ),
            Finance_Error::DATE_REQUIRED             => __( 'Date must be set', 'racketmanager' ),
            Finance_Error::DATE_ORDER                => sprintf(
                /* translators: %1$s is the current date type, %2$s is the previous date type. */
                __( '%1$s date must be after %2$s date', 'racketmanager' ),
                ucfirst( (string) ( $context['type'] ?? '' ) ),
                (string) ( $context['prev_type'] ?? '' )
            ),
            Finance_Error::CHARGE_ALREADY_EXISTS     => __( 'Charge already exists', 'racketmanager' ),
        };
    }
}
