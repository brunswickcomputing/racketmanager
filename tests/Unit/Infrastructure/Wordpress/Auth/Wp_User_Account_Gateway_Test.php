<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Auth;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Login\DTOs\New_User_Data;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Shared\Not_Permitted_Exception;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Infrastructure\Wordpress\Auth\Wp_User_Account_Gateway;

final class Wp_User_Account_Gateway_Test extends TestCase {
    private const KEYS = array(
        'wp_stubs_username_exists_return',
        'wp_stubs_email_exists_return',
        'wp_stubs_insert_user_error',
        'wp_stubs_insert_user_return',
        'wp_stubs_last_inserted_user',
        'wp_stubs_new_user_notifications',
        'wp_stubs_count_users_return',
        'wp_stubs_password_reset_key_return',
        'wp_stubs_users_not_found',
    );

    protected function tearDown(): void {
        foreach ( self::KEYS as $key ) {
            unset( $GLOBALS[ $key ] );
        }
    }

    private function data(): New_User_Data {
        return new New_User_Data( 'a@b.test', 'a@b.test', 'pw', 'Ann', 'Lee', 'Ann' );
    }

    public function test_account_exists_checks_username_and_email(): void {
        $gateway = new Wp_User_Account_Gateway();
        $this->assertFalse( $gateway->account_exists( 'a@b.test' ) );
        $GLOBALS['wp_stubs_username_exists_return'] = array( 'a@b.test' => 5 );
        $this->assertTrue( $gateway->account_exists( 'a@b.test' ) );
        $GLOBALS['wp_stubs_username_exists_return'] = array();
        $GLOBALS['wp_stubs_email_exists_return']    = array( 'a@b.test' => 5 );
        $this->assertTrue( $gateway->account_exists( 'a@b.test' ) );
    }

    public function test_generate_password_returns_string(): void {
        $this->assertSame( 'generated_password_123', ( new Wp_User_Account_Gateway() )->generate_password() );
    }

    public function test_create_user_maps_fields_and_returns_id(): void {
        $id = ( new Wp_User_Account_Gateway() )->create_user( $this->data() );
        $this->assertSame( 42, $id );
        $this->assertSame(
            array(
                'user_login' => 'a@b.test',
                'user_email' => 'a@b.test',
                'user_pass'  => 'pw',
                'first_name' => 'Ann',
                'last_name'  => 'Lee',
                'nickname'   => 'Ann',
            ),
            $GLOBALS['wp_stubs_last_inserted_user']
        );
    }

    public function test_create_user_db_error_becomes_database_exception(): void {
        $GLOBALS['wp_stubs_insert_user_error'] = new \WP_Error( 'db_insert_error', 'boom' );
        $this->expectException( Database_Operation_Exception::class );
        ( new Wp_User_Account_Gateway() )->create_user( $this->data() );
    }

    public function test_create_user_other_error_becomes_validation_exception(): void {
        $GLOBALS['wp_stubs_insert_user_error'] = new \WP_Error( 'existing_user_login', 'taken' );
        try {
            ( new Wp_User_Account_Gateway() )->create_user( $this->data() );
            $this->fail( 'Expected exception' );
        } catch ( Validation_Failed_Exception $e ) {
            $this->assertSame( array( 'existing_user_login' => 'taken' ), $e->errors );
        }
    }

    public function test_notify_and_count(): void {
        $gateway = new Wp_User_Account_Gateway();
        $gateway->notify_new_user( 7 );
        $this->assertSame( array( array( 'user_id' => 7, 'notify' => 'both' ) ), $GLOBALS['wp_stubs_new_user_notifications'] );
        $this->assertSame( 10, $gateway->total_user_count() );
    }

    public function test_is_valid_email(): void {
        $gateway = new Wp_User_Account_Gateway();
        $this->assertTrue( $gateway->is_valid_email( 'a@b.test' ) );
        $this->assertFalse( $gateway->is_valid_email( 'nope' ) );
    }

    public function test_reset_key_success(): void {
        $GLOBALS['wp_stubs_password_reset_key_return'] = 'abc';
        $this->assertSame( 'abc', ( new Wp_User_Account_Gateway() )->create_password_reset_key( 3 ) );
    }

    public function test_reset_key_missing_user(): void {
        $GLOBALS['wp_stubs_users_not_found'] = array( 3 => true );
        $this->expectException( Invalid_Argument_Exception::class );
        ( new Wp_User_Account_Gateway() )->create_password_reset_key( 3 );
    }

    public function test_reset_key_policy_denial(): void {
        $GLOBALS['wp_stubs_password_reset_key_return'] = new \WP_Error( 'no_password_reset', 'denied' );
        $this->expectException( Not_Permitted_Exception::class );
        ( new Wp_User_Account_Gateway() )->create_password_reset_key( 3 );
    }

    public function test_reset_key_storage_failure(): void {
        $GLOBALS['wp_stubs_password_reset_key_return'] = new \WP_Error( 'db_update_error', 'fail' );
        $this->expectException( Database_Operation_Exception::class );
        ( new Wp_User_Account_Gateway() )->create_password_reset_key( 3 );
    }
}
