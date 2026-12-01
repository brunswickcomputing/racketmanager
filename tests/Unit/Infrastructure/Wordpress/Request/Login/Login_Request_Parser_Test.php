<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Login;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Login\Login_Request_Parser;

require_once dirname( __DIR__, 5 ) . '/wp-stubs.php';

final class Login_Request_Parser_Test extends TestCase {
    public function test_login_form(): void {
        $atts = [ 'show_title' => 'true' ];
        $get  = [ 'action' => 'login' ];
        $req  = [
            'login'          => 'invalid_username',
            'register-errors' => 'exists',
            'registered'     => '1',
            'redirect_to'    => 'https://example.com/profile',
            'checkemail'     => 'confirm',
            'passwordUpdate' => 'true',
            'logged_out'     => 'true',
        ];
        $server = [ 'REQUEST_METHOD' => 'POST' ];

        $query = Login_Request_Parser::login_form(
            atts: $atts,
            get_params: $get,
            request_params: $req,
            server_params: $server,
            is_logged_in: true
        );

        $this->assertTrue( $query->show_title );
        $this->assertSame( 'login', $query->action );
        $this->assertSame( 'invalid_username', $query->login_errors );
        $this->assertSame( 'exists', $query->register_errors );
        $this->assertTrue( $query->registered );
        $this->assertSame( 'https://example.com/profile', $query->redirect_to );
        $this->assertSame( 'confirm', $query->checkemail );
        $this->assertTrue( $query->password_updated );
        $this->assertTrue( $query->logged_out );
        $this->assertTrue( $query->is_logged_in );
        $this->assertSame( 'POST', $query->request_method );
    }

    public function test_member_account_form(): void {
        $query = Login_Request_Parser::member_account_form(
            atts: [],
            is_logged_in: true,
            user_id: 123
        );

        $this->assertTrue( $query->is_logged_in );
        $this->assertSame( 123, $query->user_id );
    }

    public function test_password_lost_form(): void {
        $req = [
            'errors'     => 'invalid_email',
            'checkemail' => 'sent',
        ];

        $query = Login_Request_Parser::password_lost_form(
            atts: [ 'show_title' => 'false' ],
            request_params: $req,
            is_logged_in: false
        );

        $this->assertFalse( $query->show_title );
        $this->assertSame( 'invalid_email', $query->errors );
        $this->assertSame( 'sent', $query->checkemail );
        $this->assertFalse( $query->is_logged_in );
    }

    public function test_password_reset_form(): void {
        $req = [
            'login' => 'alice',
            'key'   => 'reset-key-abc',
            'error' => 'expired_key',
        ];

        $query = Login_Request_Parser::password_reset_form(
            atts: [ 'show_title' => 'true' ],
            request_params: $req
        );

        $this->assertTrue( $query->show_title );
        $this->assertSame( 'alice', $query->login );
        $this->assertSame( 'reset-key-abc', $query->key );
        $this->assertSame( 'expired_key', $query->error );
    }
}
