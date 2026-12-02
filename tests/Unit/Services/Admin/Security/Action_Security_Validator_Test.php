<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Admin\Security;

use PHPUnit\Framework\TestCase;
use Racketmanager\Services\Admin\Security\Action_Security_Validator;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Action_Security_Validator_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_REQUEST = array();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_explicit_request_with_missing_nonce_overrides_request_global(): void {
        $_REQUEST = array( 'security' => 'valid-global-token' );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;

        $details = ( new Action_Security_Validator() )->check_security_token( 'security', 'ajax-nonce', array() )->get_details();

        $this->assertTrue( $details->error );
        $this->assertSame( 403, $details->status );
        $this->assertSame( 'There was a problem with your request. Please try again or refresh the page', $details->msg );
        $this->assertSame( [ 'security' ], $details->err_flds );
    }

    public function test_explicit_request_with_invalid_nonce_returns_invalid_token_error(): void {
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = false;

        $details = ( new Action_Security_Validator() )->check_security_token( 'security', 'ajax-nonce', array( 'security' => 'invalid' ) )->get_details();

        $this->assertTrue( $details->error );
        $this->assertSame( 403, $details->status );
        $this->assertSame( 'Sorry, the action could not be completed. The link or form you are using has expired or is invalid. Please try again, or go back to the previous page and try again', $details->msg );
        $this->assertSame( [ 'security' ], $details->err_flds );
    }

    public function test_default_call_reads_nonce_from_request_global(): void {
        $_REQUEST = array( 'security' => 'valid-global-token' );
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;

        $details = ( new Action_Security_Validator() )->check_security_token()->get_details();

        $this->assertFalse( $details->error );
        $this->assertNull( $details->status );
        $this->assertSame( '', $details->msg );
        $this->assertSame( [], $details->err_flds );
    }

    public function test_capability_fails_when_capability_empty(): void {
        $validator = new Action_Security_Validator();
        $validator->capability( null );

        $details = $validator->get_details();

        $this->assertTrue( $details->error );
        $this->assertSame( 401, $details->status );
        $this->assertSame( 'Capability not provided', $details->msg );
        $this->assertSame( [ 'capability' ], $details->err_flds );
    }

    public function test_capability_fails_when_user_lacks_capability(): void {
        $validator = new Action_Security_Validator();
        $validator->capability( 'manage_racketmanager' );

        $details = $validator->get_details();

        $this->assertTrue( $details->error );
        $this->assertSame( 401, $details->status );
        $this->assertSame( 'You do not have permission to perform this task', $details->msg );
        $this->assertSame( [ 'capability' ], $details->err_flds );
    }
}
