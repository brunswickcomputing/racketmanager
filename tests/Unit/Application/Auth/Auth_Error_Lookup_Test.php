<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Auth;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Auth\Auth_Error_Lookup;

final class Auth_Error_Lookup_Test extends TestCase {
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
}
