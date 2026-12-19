<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Auth\Auth_Error;
use Racketmanager\Presentation\Presenters\Auth_Error_Presenter;
use Racketmanager\Tests\Unit\Support\Asserts_Error_Mapping;

final class Auth_Error_Presenter_Test extends TestCase {
    use Asserts_Error_Mapping;

    public function test_every_case_has_a_message(): void {
        $this->assert_total_mapping( Auth_Error::class, static fn ( Auth_Error $e ): string => Auth_Error_Presenter::message_for( $e ) );
    }

    public function test_message_returns_expected_strings_for_known_error_codes(): void {
        $expected = [
            'empty_password'           => 'You need to enter a password to login.',
            'incorrect_password'       => 'Incorrect password.',
            'email'                    => 'The email address you entered is not valid.',
            'email_exists'             => 'An account exists with this email address.',
            'closed'                   => 'Registering new users is currently not allowed.',
            'captcha'                  => 'Google reCAPTCHA verification failed',
            'empty_username'           => 'Email address must be entered.',
            'invalid_email'            => 'There are no users registered with this email address.',
            'invalidcombo'             => 'There are no users registered with this email address.',
            'invalid_username'         => 'There are no users registered with this email address.',
            'expiredkey'               => 'Password reset link has expired.',
            'invalidkey'               => 'Password reset link has expired.',
            'password_reset_mismatch'  => 'The two passwords you entered do not match.',
            'password_reset_empty'     => 'Password must be entered.',
            'firstname_field_empty'    => 'First name must be entered',
            'first_name'               => 'First name must be entered',
            'lastname_field_empty'     => 'Last name must be entered',
            'last_name'                => 'Last name must be entered',
            'gender_field_empty'       => 'Gender must be specified',
            'no_updates'               => 'No updates to be made',
            'form_has_timedout'        => 'The form has timed out.',
            'btm_field_empty'          => 'LTA tennis number missing',
            'security'                 => 'Form has expired. Please refresh the page and resubmit.',
            'registration_not_allowed' => 'Registering new users is currently not allowed',
            'sign_in_required'         => 'You must be signed in to access this page',
            'already_signed_in'        => 'You are already signed in',
            'invalid_reset_link'       => 'Invalid password reset link.',
        ];
        $this->assertCount( count( Auth_Error::cases() ), $expected );
        foreach ( $expected as $code => $message ) {
            $this->assertSame( $message, Auth_Error_Presenter::message( $code ) );
        }
    }

    public function test_message_falls_back_to_error_code_when_unknown(): void {
        $this->assertSame( 'unknown_error_code', Auth_Error_Presenter::message( 'unknown_error_code' ) );
    }
}
