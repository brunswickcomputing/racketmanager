<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Auth;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Auth\Auth_Error_Lookup;

final class Auth_Error_Lookup_Test extends TestCase {
    public function test_message_returns_expected_strings_for_known_error_codes(): void {
        $expected = [
            'empty_password'          => 'You need to enter a password to login.',
            'incorrect_password'      => 'Incorrect password.',
            'email'                   => 'The email address you entered is not valid.',
            'email_exists'            => 'An account exists with this email address.',
            'closed'                  => 'Registering new users is currently not allowed.',
            'captcha'                 => 'Google reCAPTCHA verification failed',
            'empty_username'          => 'Email address must be entered.',
            'invalid_email'           => 'There are no users registered with this email address.',
            'invalidcombo'            => 'There are no users registered with this email address.',
            'invalid_username'        => 'There are no users registered with this email address.',
            'expiredkey'              => 'Password reset link has expired.',
            'invalidkey'              => 'Password reset link has expired.',
            'password_reset_mismatch' => 'The two passwords you entered do not match.',
            'password_reset_empty'    => 'Password must be entered.',
            'firstname_field_empty'   => 'First name must be entered',
            'first_name'              => 'First name must be entered',
            'lastname_field_empty'    => 'Last name must be entered',
            'last_name'               => 'Last name must be entered',
            'gender_field_empty'      => 'Gender must be specified',
            'no_updates'              => 'No updates to be made',
            'form_has_timedout'       => 'The form has timed out.',
            'btm_field_empty'         => 'LTA tennis number missing',
            'security'                => 'Form has expired. Please refresh the page and resubmit.',
        ];

        foreach ( $expected as $code => $message ) {
            $this->assertSame( $message, Auth_Error_Lookup::message( $code ) );
        }
    }

    public function test_message_falls_back_to_error_code_when_unknown(): void {
        $this->assertSame( 'unknown_error_code', Auth_Error_Lookup::message( 'unknown_error_code' ) );
    }

    public function test_field_returns_expected_fields_for_known_error_codes(): void {
        $expected = [
            'empty_password'          => 'user_pass',
            'incorrect_password'      => 'user_pass',
            'email'                   => 'user_login',
            'email_exists'            => 'user_login',
            'closed'                  => 'user_login',
            'empty_username'          => 'user_login',
            'invalid_email'           => 'user_login',
            'invalidcombo'            => 'user_login',
            'invalid_username'        => 'user_login',
            'captcha'                 => 'captcha',
            'password_reset_mismatch' => 'password',
            'password_reset_empty'    => 'password',
            'firstname_field_empty'   => 'firstname',
            'first_name'              => 'firstname',
            'lastname_field_empty'    => 'lastname',
            'last_name'               => 'lastname',
            'gender_field_empty'      => 'gender',
            'btm_field_empty'         => 'btm',
        ];

        foreach ( $expected as $code => $field ) {
            $this->assertSame( $field, Auth_Error_Lookup::field( $code ) );
        }
    }

    public function test_field_falls_back_to_top_when_unknown(): void {
        $this->assertSame( 'top', Auth_Error_Lookup::field( 'unknown_code' ) );
        $this->assertSame( 'top', Auth_Error_Lookup::field( 'security' ) );
    }

    public function test_message_uses_translation(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'translated: ' . $text : $text;

        try {
            $this->assertSame( 'translated: You need to enter a password to login.', Auth_Error_Lookup::message( 'empty_password' ) );
        } finally {
            unset( $GLOBALS['wp_stubs_translate_callback'] );
        }
    }
}
