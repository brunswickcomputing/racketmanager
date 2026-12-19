<?php
declare( strict_types=1 );

/**
 * Authentication form field lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Auth;

/**
 * Maps error codes to target input fields (message text lives in Auth_Error_Presenter).
 */
final class Auth_Error_Lookup {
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
