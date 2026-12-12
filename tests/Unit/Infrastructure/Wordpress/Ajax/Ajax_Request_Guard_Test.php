<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Ajax;

use Racketmanager\Application\Ports\Json_Result;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Action_Policy;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Capability;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Failure_Format;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Request_Guard;
use Racketmanager\Infrastructure\Wordpress\Request\Ajax\Ajax_Nonce_Reader;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once __DIR__ . '/../../../../wp-stubs.php';

final class Ajax_Request_Guard_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        unset( $GLOBALS['wp_stubs_last_status_header'], $GLOBALS['wp_stubs_last_wp_die'] );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_allow_returns_true_when_nonce_and_capability_are_valid(): void {
        $_REQUEST['security'] = 'valid_nonce';

        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->once() )
            ->method( 'verify_nonce' )
            ->with( 'valid_nonce', 'test_action' )
            ->willReturn( true );

        $security->method( 'current_user_can' )
            ->willReturnCallback( static fn( string $cap ): bool => 'edit_leagues' === $cap );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->expects( $this->never() )->method( 'create_error_response' );

        $guard  = new Ajax_Request_Guard( $security, $response_factory );
        $policy = new Ajax_Action_Policy(
            nonce_action: 'test_action',
            capabilities: [ 'edit_leagues' ],
        );

        $this->assertTrue( $guard->allow( $policy ) );
        $this->assertArrayNotHasKey( 'wp_stubs_last_wp_die', $GLOBALS );
    }

    public function test_allow_returns_true_when_user_has_manage_racketmanager_override(): void {
        $_REQUEST['security'] = 'valid_nonce';

        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->once() )
            ->method( 'verify_nonce' )
            ->with( 'valid_nonce', 'admin_action' )
            ->willReturn( true );

        $security->method( 'current_user_can' )
            ->willReturnCallback( static fn( string $cap ): bool => 'manage_racketmanager' === $cap );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->expects( $this->never() )->method( 'create_error_response' );

        $guard  = new Ajax_Request_Guard( $security, $response_factory );
        $policy = new Ajax_Action_Policy(
            nonce_action: 'admin_action',
            capabilities: [ 'edit_leagues' ],
        );

        $this->assertTrue( $guard->allow( $policy ) );
    }

    public function test_allow_returns_true_for_public_policy_without_user_capability(): void {
        $_REQUEST['security'] = 'valid_nonce';

        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->once() )
            ->method( 'verify_nonce' )
            ->with( 'valid_nonce', 'ajax-nonce' )
            ->willReturn( true );

        // No capability checks should even be performed for public policies.
        $security->expects( $this->never() )->method( 'current_user_can' );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->expects( $this->never() )->method( 'create_error_response' );

        $guard  = new Ajax_Request_Guard( $security, $response_factory );
        $policy = new Ajax_Action_Policy(
            nonce_action: 'ajax-nonce',
            capabilities: [ Ajax_Capability::PUBLIC ],
        );

        $this->assertTrue( $guard->allow( $policy ) );
    }

    public function test_allow_returns_false_and_sends_json_403_when_nonce_is_missing(): void {
        // The security field is not provided.
        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->never() )->method( 'verify_nonce' );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->expects( $this->once() )
            ->method( 'create_error_response' )
            ->with(
                'There was a problem with your request. Please try again or refresh the page',
                403
            )
            ->willReturn( new Json_Result( null, 403 ) );

        $guard  = new Ajax_Request_Guard( $security, $response_factory );
        $policy = new Ajax_Action_Policy(
            nonce_action: 'test_action',
            capabilities: [ Ajax_Capability::LOGGED_IN ],
            failure: Ajax_Failure_Format::JSON,
        );

        $this->assertFalse( $guard->allow( $policy ) );
        $this->assertSame( 403, $GLOBALS['wp_stubs_last_wp_die']['args']['response'] ?? null );
    }

    public function test_allow_returns_false_and_sends_modal_403_when_nonce_is_missing(): void {
        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->never() )->method( 'verify_nonce' );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->expects( $this->never() )->method( 'create_error_response' );

        $guard  = new Ajax_Request_Guard( $security, $response_factory );
        $policy = new Ajax_Action_Policy(
            nonce_action: 'test_action',
            capabilities: [ Ajax_Capability::LOGGED_IN ],
            failure: Ajax_Failure_Format::MODAL,
        );

        ob_start();
        $allowed = $guard->allow( $policy );
        $output  = ob_get_clean();

        $this->assertFalse( $allowed );
        $this->assertSame( 403, $GLOBALS['wp_stubs_last_status_header'] ?? null );
        $this->assertStringContainsString( 'alert-danger', $output );
        $this->assertStringContainsString( 'alert-modal', $output );
        $this->assertStringContainsString( 'There was a problem with your request.', $output );
        $this->assertSame( 403, $GLOBALS['wp_stubs_last_wp_die']['args']['response'] ?? null );
    }

    public function test_allow_returns_false_and_sends_403_when_nonce_is_invalid(): void {
        $_REQUEST['security'] = 'invalid_nonce';

        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->once() )
            ->method( 'verify_nonce' )
            ->with( 'invalid_nonce', 'test_action' )
            ->willReturn( false );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->expects( $this->once() )
            ->method( 'create_error_response' )
            ->with(
                'Sorry, the action could not be completed. The link or form you are using has expired or is invalid. Please try again, or go back to the previous page and try again',
                403
            )
            ->willReturn( new Json_Result( null, 403 ) );

        $guard  = new Ajax_Request_Guard( $security, $response_factory );
        $policy = new Ajax_Action_Policy(
            nonce_action: 'test_action',
            capabilities: [ Ajax_Capability::LOGGED_IN ],
        );

        $this->assertFalse( $guard->allow( $policy ) );
        $this->assertSame( 403, $GLOBALS['wp_stubs_last_wp_die']['args']['response'] ?? null );
    }

    public function test_allow_returns_false_when_nonce_is_non_string_array(): void {
        $_REQUEST['security'] = [ 'malicious' => 'input' ];

        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->never() )->method( 'verify_nonce' );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->expects( $this->once() )
            ->method( 'create_error_response' )
            ->with( $this->anything(), 403 )
            ->willReturn( new Json_Result( null, 403 ) );

        $guard  = new Ajax_Request_Guard( $security, $response_factory );
        $policy = new Ajax_Action_Policy(
            nonce_action: 'test_action',
            capabilities: [ Ajax_Capability::LOGGED_IN ],
        );

        $this->assertFalse( $guard->allow( $policy ) );
        $this->assertSame( 403, $GLOBALS['wp_stubs_last_wp_die']['args']['response'] ?? null );
    }

    public function test_allow_returns_false_when_user_lacks_required_capability(): void {
        $_REQUEST['racketmanager_nonce'] = 'valid_nonce';

        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->once() )
            ->method( 'verify_nonce' )
            ->with( 'valid_nonce', 'match-option' )
            ->willReturn( true );

        $security->method( 'current_user_can' )->willReturn( false );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->expects( $this->once() )
            ->method( 'create_error_response' )
            ->with( 'You do not have permission to perform this action.', 403 )
            ->willReturn( new Json_Result( null, 403 ) );

        $guard  = new Ajax_Request_Guard( $security, $response_factory );
        $policy = new Ajax_Action_Policy(
            nonce_action: 'match-option',
            capabilities: [ Ajax_Capability::LOGGED_IN ],
            nonce_field: 'racketmanager_nonce',
        );

        $this->assertFalse( $guard->allow( $policy ) );
        $this->assertSame( 403, $GLOBALS['wp_stubs_last_wp_die']['args']['response'] ?? null );
    }

    public function test_allow_returns_false_and_sends_modal_403_when_user_lacks_required_capability(): void {
        $_REQUEST['racketmanager_nonce'] = 'valid_nonce';

        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->once() )
            ->method( 'verify_nonce' )
            ->with( 'valid_nonce', 'match-option' )
            ->willReturn( true );

        $security->method( 'current_user_can' )->willReturn( false );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->expects( $this->never() )->method( 'create_error_response' );

        $guard  = new Ajax_Request_Guard( $security, $response_factory );
        $policy = new Ajax_Action_Policy(
            nonce_action: 'match-option',
            capabilities: [ 'edit_matches' ],
            nonce_field: 'racketmanager_nonce',
            failure: Ajax_Failure_Format::MODAL,
        );

        ob_start();
        $allowed = $guard->allow( $policy );
        $output  = ob_get_clean();

        $this->assertFalse( $allowed );
        $this->assertSame( 403, $GLOBALS['wp_stubs_last_status_header'] ?? null );
        $this->assertStringContainsString( 'alert-danger', $output );
        $this->assertStringContainsString( 'You do not have permission to perform this action.', $output );
        $this->assertSame( 403, $GLOBALS['wp_stubs_last_wp_die']['args']['response'] ?? null );
    }

    public function test_allow_uses_custom_request_array_when_provided(): void {
        $_REQUEST = []; // Superglobal empty.
        $custom_request = [ 'custom_nonce_field' => 'custom_val' ];

        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->once() )
            ->method( 'verify_nonce' )
            ->with( 'custom_val', 'custom_action' )
            ->willReturn( true );

        $security->method( 'current_user_can' )->willReturn( true );

        $guard  = new Ajax_Request_Guard( $security, $this->createStub( Json_Response_Factory_Interface::class ) );
        $policy = new Ajax_Action_Policy(
            nonce_action: 'custom_action',
            capabilities: [ 'read' ],
            nonce_field: 'custom_nonce_field',
        );

        $this->assertTrue( $guard->allow( $policy, $custom_request ) );
    }

    public function test_nonce_reader_sanitizes_and_unslashes_input(): void {
        $reader = new Ajax_Nonce_Reader();

        $this->assertNull( $reader->read_nonce( 'missing', [ 'other' => '123' ] ) );
        $this->assertSame( '', $reader->read_nonce( 'field', [ 'field' => [ 'array_val' ] ] ) );
        $this->assertSame( 'clean_nonce', $reader->read_nonce( 'field', [ 'field' => "clean_nonce\0" ] ) );
        $this->assertSame( "quote'nonce", $reader->read_nonce( 'field', [ 'field' => "quote\\'nonce" ] ) );
    }

    public function test_action_policy_validations(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Nonce action must not be empty.' );
        new Ajax_Action_Policy( nonce_action: '   ', capabilities: [ 'read' ] );
    }

    public function test_action_policy_rejects_empty_capabilities(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Capabilities list must not be empty.' );
        new Ajax_Action_Policy( nonce_action: 'action', capabilities: [] );
    }

    public function test_action_policy_rejects_empty_capability_entry(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Each capability must be a non-empty string.' );
        new Ajax_Action_Policy( nonce_action: 'action', capabilities: [ '   ' ] );
    }

    public function test_action_policy_rejects_public_combined_with_other_capability(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Public capability must not be combined with other capabilities.' );
        new Ajax_Action_Policy( nonce_action: 'action', capabilities: [ 'edit_leagues', Ajax_Capability::PUBLIC ] );
    }

    public function test_action_policy_accepts_public_as_sole_capability(): void {
        $policy = new Ajax_Action_Policy( nonce_action: 'action', capabilities: [ Ajax_Capability::PUBLIC ] );
        $this->assertTrue( $policy->is_public() );
    }

    public function test_action_policy_rejects_empty_nonce_field(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Nonce field must not be empty.' );
        new Ajax_Action_Policy( nonce_action: 'action', capabilities: [ 'read' ], nonce_field: '  ' );
    }
}
