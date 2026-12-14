<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Ajax;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Action_Policy;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Capability;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Failure_Format;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Request_Guard;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once __DIR__ . '/../../../../wp-stubs.php';

final class Ajax_Registry_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_action_hooks'] = [];
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_register_authenticated_only(): void {
        $guard = $this->createMock( Ajax_Request_Guard::class );
        $guard->expects( $this->once() )
            ->method( 'allow' )
            ->willReturn( true );

        $registry = new Ajax_Registry( $guard );
        $policy   = new Ajax_Action_Policy( 'test_nonce', [ Ajax_Capability::LOGGED_IN ] );

        $called = false;
        $cb     = function () use ( &$called ) {
            $called = true;
            return 'success';
        };

        $registry->register( 'test_action', $cb, $policy );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_test_action', $GLOBALS['wp_action_hooks'] );
        $this->assertArrayNotHasKey( 'wp_ajax_nopriv_racketmanager_test_action', $GLOBALS['wp_action_hooks'] );

        $hook_cb = $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_test_action'][0];
        $this->assertIsCallable( $hook_cb );

        $result = $hook_cb();
        $this->assertTrue( $called );
        $this->assertSame( 'success', $result );
        $this->assertSame( $policy, $registry->policies()['test_action'] );
    }

    public function test_register_callback_is_not_executed_when_guard_denies(): void {
        $guard = $this->createMock( Ajax_Request_Guard::class );
        $guard->expects( $this->once() )
            ->method( 'allow' )
            ->willReturn( false );

        $registry = new Ajax_Registry( $guard );
        $policy   = new Ajax_Action_Policy( 'test_nonce', [ 'edit_leagues' ] );

        $called = false;
        $cb     = function () use ( &$called ) {
            $called = true;
        };

        $registry->register( 'admin_action', $cb, $policy );

        $hook_cb = $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_admin_action'][0];
        $result  = $hook_cb();

        $this->assertFalse( $called );
        $this->assertNull( $result );
    }

    public function test_register_public(): void {
        $guard    = $this->createStub( Ajax_Request_Guard::class );
        $registry = new Ajax_Registry( $guard );
        $policy   = new Ajax_Action_Policy( 'pub_nonce', [ Ajax_Capability::PUBLIC ] );

        $cb = fn() => 'public_result';

        $registry->register( 'test_public', $cb, $policy, public: true );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_test_public', $GLOBALS['wp_action_hooks'] );
        $this->assertArrayHasKey( 'wp_ajax_nopriv_racketmanager_test_public', $GLOBALS['wp_action_hooks'] );
    }

    public function test_register_public_wraps_both_hooks_with_the_same_guarded_policy(): void {
        $policy = new Ajax_Action_Policy( 'pub_nonce', [ Ajax_Capability::PUBLIC ] );

        $guard = $this->createMock( Ajax_Request_Guard::class );
        $guard->expects( $this->exactly( 2 ) )
            ->method( 'allow' )
            ->with( $policy )
            ->willReturn( true );

        $calls    = 0;
        $registry = new Ajax_Registry( $guard );
        $registry->register(
            'test_public',
            function () use ( &$calls ) {
                $calls++;
                return 'public_result';
            },
            $policy,
            public: true
        );

        $priv_hook   = $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_test_public'][0];
        $nopriv_hook = $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_test_public'][0];

        $this->assertSame( 'public_result', $priv_hook() );
        $this->assertSame( 'public_result', $nopriv_hook() );
        $this->assertSame( 2, $calls );
    }

    public function test_register_public_denied_by_guard_skips_callback_on_both_hooks(): void {
        $policy = new Ajax_Action_Policy( 'pub_nonce', [ Ajax_Capability::PUBLIC ] );

        $guard = $this->createMock( Ajax_Request_Guard::class );
        $guard->expects( $this->exactly( 2 ) )
            ->method( 'allow' )
            ->willReturn( false );

        $calls    = 0;
        $registry = new Ajax_Registry( $guard );
        $registry->register(
            'test_public',
            function () use ( &$calls ) {
                $calls++;
            },
            $policy,
            public: true
        );

        $this->assertNull( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_test_public'][0]() );
        $this->assertNull( $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_test_public'][0]() );
        $this->assertSame( 0, $calls );
    }

    public function test_register_rejects_public_capability_on_authenticated_only(): void {
        $guard    = $this->createStub( Ajax_Request_Guard::class );
        $registry = new Ajax_Registry( $guard );
        $policy   = new Ajax_Action_Policy( 'pub_nonce', [ Ajax_Capability::PUBLIC ] );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( "Public capability is not allowed on authenticated-only registration for action 'test_action'." );

        $registry->register( 'test_action', fn() => null, $policy, public: false );
    }

    public function test_register_rejects_empty_action_name(): void {
        $guard    = $this->createStub( Ajax_Request_Guard::class );
        $registry = new Ajax_Registry( $guard );
        $policy   = new Ajax_Action_Policy( 'nonce', [ Ajax_Capability::LOGGED_IN ] );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Action name must not be empty.' );

        $registry->register( '   ', fn() => null, $policy );
    }

    public function test_register_with_unauthenticated_without_unauth_policy(): void {
        $guard    = $this->createStub( Ajax_Request_Guard::class );
        $registry = new Ajax_Registry( $guard );
        $policy   = new Ajax_Action_Policy( 'auth_nonce', [ Ajax_Capability::LOGGED_IN ] );

        $auth_cb   = fn() => 'auth';
        $unauth_cb = fn() => 'unauth';

        $registry->register_with_unauthenticated( 'test_split', $auth_cb, $unauth_cb, $policy );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_test_split', $GLOBALS['wp_action_hooks'] );
        $this->assertArrayHasKey( 'wp_ajax_nopriv_racketmanager_test_split', $GLOBALS['wp_action_hooks'] );

        // Without an unauth policy, the rejector callback is registered directly without guard wrapping.
        $this->assertSame( $unauth_cb, $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_test_split'][0] );
        $this->assertSame( $policy, $registry->policies()['test_split'] );
    }

    public function test_register_with_unauthenticated_with_unauth_policy(): void {
        $auth_policy   = new Ajax_Action_Policy( 'member_account', [ Ajax_Capability::LOGGED_IN ], 'racketmanager_nonce' );
        $unauth_policy = new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::PUBLIC ], 'security' );

        $guard = $this->createMock( Ajax_Request_Guard::class );
        $guard->expects( $this->once() )
            ->method( 'allow' )
            ->with( $unauth_policy )
            ->willReturn( true );

        $registry = new Ajax_Registry( $guard );

        $unauth_called = false;
        $unauth_cb     = function () use ( &$unauth_called ) {
            $unauth_called = true;
            return 'logged_in';
        };

        $registry->register_with_unauthenticated(
            'update_account',
            fn() => 'updated',
            $unauth_cb,
            $auth_policy,
            $unauth_policy
        );

        $this->assertSame( $auth_policy, $registry->policies()['update_account'] );

        $nopriv_hook = $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_update_account'][0];
        $this->assertNotSame( $unauth_cb, $nopriv_hook ); // It is wrapped by guard!

        $res = $nopriv_hook();
        $this->assertTrue( $unauth_called );
        $this->assertSame( 'logged_in', $res );
    }

    public function test_register_with_unauthenticated_rejects_public_capability_on_authenticated_policy(): void {
        $guard       = $this->createStub( Ajax_Request_Guard::class );
        $registry    = new Ajax_Registry( $guard );
        $auth_policy = new Ajax_Action_Policy( 'auth_nonce', [ Ajax_Capability::PUBLIC ] );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( "Public capability is not allowed on authenticated registration for action 'test_split'." );

        $registry->register_with_unauthenticated( 'test_split', fn() => null, fn() => null, $auth_policy );
    }

    public function test_register_unauthenticated_accepts_public_and_registers_nopriv(): void {
        $guard = $this->createMock( Ajax_Request_Guard::class );
        $guard->expects( $this->once() )
            ->method( 'allow' )
            ->willReturn( true );

        $registry = new Ajax_Registry( $guard );
        $policy   = new Ajax_Action_Policy( 'del_nonce', [ Ajax_Capability::PUBLIC ], 'racketmanager_nonce' );

        $called = false;
        $cb     = function () use ( &$called ) {
            $called = true;
            return 'deleted';
        };

        $registry->register_unauthenticated( 'deletes_message', $cb, $policy );

        $this->assertArrayNotHasKey( 'wp_ajax_racketmanager_deletes_message', $GLOBALS['wp_action_hooks'] );
        $this->assertArrayHasKey( 'wp_ajax_nopriv_racketmanager_deletes_message', $GLOBALS['wp_action_hooks'] );

        $hook_cb = $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_deletes_message'][0];
        $res     = $hook_cb();

        $this->assertTrue( $called );
        $this->assertSame( 'deleted', $res );
        $this->assertSame( $policy, $registry->policies()['deletes_message'] );
    }

    public function test_register_unauthenticated_rejects_empty_action(): void {
        $guard    = $this->createStub( Ajax_Request_Guard::class );
        $registry = new Ajax_Registry( $guard );
        $policy   = new Ajax_Action_Policy( 'nonce', [ Ajax_Capability::PUBLIC ] );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Action name must not be empty.' );

        $registry->register_unauthenticated( '', fn() => null, $policy );
    }
}
