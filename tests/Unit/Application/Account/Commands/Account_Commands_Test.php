<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Account\Commands;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Account\Commands\Add_Favourite_Command;
use Racketmanager\Application\Account\Commands\Delete_Messages_Command;
use Racketmanager\Application\Account\Commands\Login_Command;
use Racketmanager\Application\Account\Commands\Reset_Password_Command;
use Racketmanager\Application\Account\Commands\Update_Account_Command;
use Racketmanager\Infrastructure\Wordpress\Request\Account\Account_Request_Parser;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Account_Commands_Test extends TestCase {
    public function test_add_favourite_command(): void {
        $cmd = new Add_Favourite_Command(
            type: 'club',
            id: 15,
            user_id: 42
        );

        $this->assertSame( 'club', $cmd->type );
        $this->assertSame( 15, $cmd->id );
        $this->assertSame( 42, $cmd->user_id );
    }

    public function test_delete_messages_command(): void {
        $cmd = new Delete_Messages_Command(
            message_type: 'result',
            user_id: 42
        );

        $this->assertSame( 'result', $cmd->message_type );
        $this->assertSame( 42, $cmd->user_id );
    }

    public function test_login_command(): void {
        $cmd = new Login_Command(
            user_login: 'testuser',
            user_password: 'secret',
            redirect_to: 'https://example.com/account'
        );

        $this->assertSame( 'testuser', $cmd->user_login );
        $this->assertSame( 'secret', $cmd->user_password );
        $this->assertSame( 'https://example.com/account', $cmd->redirect_to );
    }

    public function test_reset_password_command(): void {
        $cmd = new Reset_Password_Command(
            user_login: 'testuser@example.com'
        );

        $this->assertSame( 'testuser@example.com', $cmd->user_login );
    }

    public function test_update_account_command(): void {
        $cmd = new Update_Account_Command(
            username: 'john@example.com',
            firstname: 'John',
            lastname: 'Doe',
            contactno: '0123456789',
            gender: 'M',
            btm: 123456,
            year_of_birth: 1990,
            password: 'newpass',
            re_password: 'newpass',
            opt_ins: [ 'email' => 1 ]
        );

        $this->assertSame( 'john@example.com', $cmd->username );
        $this->assertSame( 'John', $cmd->firstname );
        $this->assertSame( 'Doe', $cmd->lastname );
        $this->assertSame( '0123456789', $cmd->contactno );
        $this->assertSame( 'M', $cmd->gender );
        $this->assertSame( 123456, $cmd->btm );
        $this->assertSame( 1990, $cmd->year_of_birth );
        $this->assertSame( 'newpass', $cmd->password );
        $this->assertSame( 'newpass', $cmd->re_password );
        $this->assertSame( [ 'email' => 1 ], $cmd->opt_ins );
    }

    public function test_account_request_parser_parses_commands_from_post(): void {
        $fav_post = [
            'type' => 'club',
            'id'   => '15',
        ];
        $fav_cmd = Account_Request_Parser::add_favourite( $fav_post, 42 );
        $this->assertSame( 'club', $fav_cmd->type );
        $this->assertSame( 15, $fav_cmd->id );
        $this->assertSame( 42, $fav_cmd->user_id );

        $del_post = [
            'message_type' => 'result',
        ];
        $del_cmd = Account_Request_Parser::delete_messages( $del_post, 42 );
        $this->assertSame( 'result', $del_cmd->message_type );
        $this->assertSame( 42, $del_cmd->user_id );

        $login_post = [
            'log'         => 'testuser',
            'pwd'         => 'secret',
            'redirect_to' => 'https://example.com/account',
        ];
        $login_cmd = Account_Request_Parser::login( $login_post );
        $this->assertSame( 'testuser', $login_cmd->user_login );
        $this->assertSame( 'secret', $login_cmd->user_password );
        $this->assertSame( 'https://example.com/account', $login_cmd->redirect_to );

        $reset_post = [
            'user_login' => 'testuser@example.com',
        ];
        $reset_cmd = Account_Request_Parser::reset_password( $reset_post );
        $this->assertSame( 'testuser@example.com', $reset_cmd->user_login );

        $update_post = [
            'username'      => 'john@example.com',
            'firstname'     => 'John',
            'lastname'      => 'Doe',
            'contactno'     => '0123456789',
            'gender'        => 'M',
            'btm'           => '123456',
            'year_of_birth' => '1990',
            'password'      => 'newpass',
            'rePassword'    => 'newpass',
            'opt_in'        => [ 'email' => 1 ],
        ];
        $update_cmd = Account_Request_Parser::update_account( $update_post );
        $this->assertSame( 'john@example.com', $update_cmd->username );
        $this->assertSame( 'John', $update_cmd->firstname );
        $this->assertSame( 'Doe', $update_cmd->lastname );
        $this->assertSame( '0123456789', $update_cmd->contactno );
        $this->assertSame( 'M', $update_cmd->gender );
        $this->assertSame( 123456, $update_cmd->btm );
        $this->assertSame( 1990, $update_cmd->year_of_birth );
        $this->assertSame( 'newpass', $update_cmd->password );
        $this->assertSame( 'newpass', $update_cmd->re_password );
        $this->assertSame( [ 'email' => 1 ], $update_cmd->opt_ins );
    }
}
