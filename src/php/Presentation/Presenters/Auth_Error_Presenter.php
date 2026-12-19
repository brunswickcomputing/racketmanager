<?php
declare( strict_types=1 );

/**
 * Maps authentication error codes to localised messages.
 *
 * @package RacketManager
 * @subpackage Presentation
 */

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Application\Auth\Auth_Error;

/**
 * Presenter holding the user-visible text for Auth_Error codes.
 */
final class Auth_Error_Presenter {
    /**
     * Localised message for a code string; unknown codes are returned unchanged.
     *
     * @param string $error_code Error code.
     *
     * @return string
     */
    public static function message( string $error_code ): string {
        $error = Auth_Error::tryFrom( $error_code );
        return null === $error ? $error_code : self::message_for( $error );
    }

    /**
     * Localised messages for a list of code strings (whitespace trimmed).
     *
     * @param string[] $error_codes Error codes.
     *
     * @return string[]
     */
    public static function messages( array $error_codes ): array {
        return array_map( static fn ( string $code ): string => self::message( trim( $code ) ), array_values( $error_codes ) );
    }

    /**
     * Localised message for an error (exhaustive).
     *
     * @param Auth_Error $error Error case.
     *
     * @return string
     */
    public static function message_for( Auth_Error $error ): string {
        return match ( $error ) {
            Auth_Error::EMPTY_PASSWORD           => __( 'You need to enter a password to login.', 'racketmanager' ),
            Auth_Error::INCORRECT_PASSWORD       => __( 'Incorrect password.', 'racketmanager' ),
            Auth_Error::EMAIL                    => __( 'The email address you entered is not valid.', 'racketmanager' ),
            Auth_Error::EMAIL_EXISTS             => __( 'An account exists with this email address.', 'racketmanager' ),
            Auth_Error::CLOSED                   => __( 'Registering new users is currently not allowed.', 'racketmanager' ),
            Auth_Error::CAPTCHA                  => __( 'Google reCAPTCHA verification failed', 'racketmanager' ),
            Auth_Error::EMPTY_USERNAME           => __( 'Email address must be entered.', 'racketmanager' ),
            Auth_Error::INVALID_EMAIL,
            Auth_Error::INVALIDCOMBO,
            Auth_Error::INVALID_USERNAME         => __( 'There are no users registered with this email address.', 'racketmanager' ),
            Auth_Error::EXPIREDKEY,
            Auth_Error::INVALIDKEY               => __( 'Password reset link has expired.', 'racketmanager' ),
            Auth_Error::PASSWORD_RESET_MISMATCH  => __( 'The two passwords you entered do not match.', 'racketmanager' ),
            Auth_Error::PASSWORD_RESET_EMPTY     => __( 'Password must be entered.', 'racketmanager' ),
            Auth_Error::FIRSTNAME_FIELD_EMPTY,
            Auth_Error::FIRST_NAME               => __( 'First name must be entered', 'racketmanager' ),
            Auth_Error::LASTNAME_FIELD_EMPTY,
            Auth_Error::LAST_NAME                => __( 'Last name must be entered', 'racketmanager' ),
            Auth_Error::GENDER_FIELD_EMPTY       => __( 'Gender must be specified', 'racketmanager' ),
            Auth_Error::NO_UPDATES               => __( 'No updates to be made', 'racketmanager' ),
            Auth_Error::FORM_HAS_TIMEDOUT        => __( 'The form has timed out.', 'racketmanager' ),
            Auth_Error::BTM_FIELD_EMPTY          => __( 'LTA tennis number missing', 'racketmanager' ),
            Auth_Error::SECURITY                 => __( 'Form has expired. Please refresh the page and resubmit.', 'racketmanager' ),
            Auth_Error::REGISTRATION_NOT_ALLOWED => __( 'Registering new users is currently not allowed', 'racketmanager' ),
            Auth_Error::SIGN_IN_REQUIRED         => __( 'You must be signed in to access this page', 'racketmanager' ),
            Auth_Error::ALREADY_SIGNED_IN        => __( 'You are already signed in', 'racketmanager' ),
            Auth_Error::INVALID_RESET_LINK       => __( 'Invalid password reset link.', 'racketmanager' ),
        };
    }
}
