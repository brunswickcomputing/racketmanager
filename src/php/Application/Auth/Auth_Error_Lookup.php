<?php
declare( strict_types=1 );

/**
 * Authentication and form error code lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Auth;

/**
 * Maps error codes to localised messages and target input fields.
 */
final class Auth_Error_Lookup {
    /**
     * Finds and returns a matching error message for the given error code.
     *
     * @param string $error_code The error code to look up.
     *
     * @return string Localized error message or fallback error code.
     */
    public static function message( string $error_code ): string {
        return match ( $error_code ) {
            'empty_password'          => __( 'You need to enter a password to login.', 'racketmanager' ),
            'incorrect_password'      => __( 'Incorrect password.', 'racketmanager' ),
            'email'                   => __( 'The email address you entered is not valid.', 'racketmanager' ),
            'email_exists'            => __( 'An account exists with this email address.', 'racketmanager' ),
            'closed'                  => __( 'Registering new users is currently not allowed.', 'racketmanager' ),
            'captcha'                 => __( 'Google reCAPTCHA verification failed', 'racketmanager' ),
            'empty_username'          => __( 'Email address must be entered.', 'racketmanager' ),
            'invalid_email', 'invalidcombo', 'invalid_username' => __( 'There are no users registered with this email address.', 'racketmanager' ),
            'expiredkey', 'invalidkey' => __( 'Password reset link has expired.', 'racketmanager' ),
            'password_reset_mismatch' => __( 'The two passwords you entered do not match.', 'racketmanager' ),
            'password_reset_empty'    => __( 'Password must be entered.', 'racketmanager' ),
            'firstname_field_empty', 'first_name' => __( 'First name must be entered', 'racketmanager' ),
            'lastname_field_empty', 'last_name' => __( 'Last name must be entered', 'racketmanager' ),
            'gender_field_empty'      => __( 'Gender must be specified', 'racketmanager' ),
            'no_updates'              => __( 'No updates to be made', 'racketmanager' ),
            'form_has_timedout'       => __( 'The form has timed out.', 'racketmanager' ),
            'btm_field_empty'         => __( 'LTA tennis number missing', 'racketmanager' ),
            'security'                => __( 'Form has expired. Please refresh the page and resubmit.', 'racketmanager' ),
            default                   => $error_code,
        };
    }

    /**
     * Finds and returns a matching field for the given error code.
     *
     * @param string $error_code The error code to look up.
     *
     * @return string Target input field name.
     */
    public static function field( string $error_code ): string {
        return match ( $error_code ) {
            'empty_password', 'incorrect_password' => 'user_pass',
            'email', 'email_exists', 'closed', 'empty_username', 'invalid_email', 'invalidcombo', 'invalid_username' => 'user_login',
            'captcha' => 'captcha',
            'password_reset_mismatch', 'password_reset_empty' => 'password',
            'firstname_field_empty', 'first_name' => 'firstname',
            'lastname_field_empty', 'last_name' => 'lastname',
            'gender_field_empty' => 'gender',
            'btm_field_empty' => 'btm',
            default => 'top',
        };
    }
}
