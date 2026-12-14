<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Component;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Action_Policy;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Capability;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Request_Guard;
use Racketmanager\Infrastructure\Wordpress\Component\Component_Coordinator;
use Racketmanager\Infrastructure\Wordpress\Auth\Login_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Export\Export_Delivery_Adapter;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Rewrites\Rewrite_Rules;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Club_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Competition_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Email_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Event_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\General_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\League_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Login_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Matches_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Message_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Tournament_Shortcode_Adapter;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Component_Coordinator_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Simple_Container $container;
    private Ajax_Registry $ajax_registry;
    private Component_Coordinator $coordinator;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_action_hooks'] = array();

        $this->container     = new Simple_Container();
        $this->ajax_registry = new Ajax_Registry( $this->createStub( Ajax_Request_Guard::class ) );
        $this->coordinator   = new Component_Coordinator( $this->container, $this->ajax_registry, new Wp_Http_Request() );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_init_components_resolves_components_on_init_and_registers_ajax_actions(): void {
        $account_ajax    = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Controller::class );
        $club_ajax       = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Controller::class );
        $finance_ajax    = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Controller::class );
        $frontend_ajax   = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Controller::class );
        $fixture_ajax    = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Controller::class );
        $tournament_ajax = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Controller::class );

        $account_ajax->expects( self::once() )->method( 'register_hooks' )->with( $this->ajax_registry )
            ->willReturnCallback(
                static function ( Ajax_Registry $registry ) use ( $account_ajax ) {
                    $registry->register(
                        'account_test_action',
                        [ $account_ajax, 'add_favourite' ],
                        new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', \Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Failure_Format::JSON )
                    );
                }
            );
        $club_ajax->expects( self::once() )->method( 'register_hooks' )->with( $this->ajax_registry );
        $finance_ajax->expects( self::once() )->method( 'register_hooks' )->with( $this->ajax_registry );
        $frontend_ajax->expects( self::once() )->method( 'register_hooks' )->with( $this->ajax_registry );
        $tournament_ajax->expects( self::once() )->method( 'register_hooks' )->with( $this->ajax_registry );

        $this->container->set( \Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Controller::class, fn() => $account_ajax );
        $this->container->set( \Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Controller::class, fn() => $club_ajax );
        $this->container->set( \Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Controller::class, fn() => $finance_ajax );
        $this->container->set( \Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Controller::class, fn() => $frontend_ajax );
        $this->container->set( \Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Controller::class, fn() => $fixture_ajax );
        $this->container->set( \Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Controller::class, fn() => $tournament_ajax );

        $resolved = [];
        foreach ( Component_Coordinator::SHORTCODE_ADAPTERS as $adapter_class ) {
            $this->container->set(
                $adapter_class,
                function () use ( $adapter_class, &$resolved ) {
                    $resolved[] = $adapter_class;
                    return $this->createStub( $adapter_class );
                }
            );
        }
        $this->container->set(
            Login_Action_Adapter::class,
            function () use ( &$resolved ) {
                $resolved[] = Login_Action_Adapter::class;
                return $this->createStub( Login_Action_Adapter::class );
            }
        );
        $this->container->set(
            Rewrite_Rules::class,
            function () use ( &$resolved ) {
                $resolved[] = Rewrite_Rules::class;
                return $this->createStub( Rewrite_Rules::class );
            }
        );

        $this->coordinator->init_components();

        self::assertSame(
            [ ...Component_Coordinator::SHORTCODE_ADAPTERS, Rewrite_Rules::class, Login_Action_Adapter::class ],
            $resolved
        );

        self::assertArrayHasKey( 'wp_ajax_racketmanager_match_card', $GLOBALS['wp_action_hooks'] );
        self::assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_match_card'][0] );

        self::assertArrayHasKey( 'wp_ajax_nopriv_racketmanager_match_rubber_status', $GLOBALS['wp_action_hooks'] );
        self::assertSame( [ $fixture_ajax, 'logged_out_modal' ], $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_match_rubber_status'][0] );

        self::assertArrayHasKey( 'wp_ajax_racketmanager_set_fixture_date', $GLOBALS['wp_action_hooks'] );
        self::assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_set_fixture_date'][0] );

        self::assertArrayHasKey( 'wp_ajax_racketmanager_set_match_date', $GLOBALS['wp_action_hooks'] );
        self::assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_set_match_date'][0] );

        self::assertArrayHasKey( 'wp_ajax_racketmanager_set_fixture_status', $GLOBALS['wp_action_hooks'] );
        self::assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_set_fixture_status'][0] );

        self::assertArrayHasKey( 'wp_ajax_racketmanager_set_match_status', $GLOBALS['wp_action_hooks'] );
        self::assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_set_match_status'][0] );

        self::assertArrayHasKey( 'wp_ajax_racketmanager_account_test_action', $GLOBALS['wp_action_hooks'] );
        self::assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_account_test_action'][0] );
    }

    public function test_shortcode_adapter_list_covers_every_frontend_shortcode_adapter(): void {
        self::assertSame(
            [
                General_Shortcode_Adapter::class,
                Club_Shortcode_Adapter::class,
                Competition_Shortcode_Adapter::class,
                Email_Shortcode_Adapter::class,
                Event_Shortcode_Adapter::class,
                League_Shortcode_Adapter::class,
                Login_Shortcode_Adapter::class,
                Matches_Shortcode_Adapter::class,
                Message_Shortcode_Adapter::class,
                Tournament_Shortcode_Adapter::class,
            ],
            Component_Coordinator::SHORTCODE_ADAPTERS
        );
    }

    public function test_init_components_handles_export_requests(): void {
        $_GET['racketmanager_export'] = 'players';
        foreach ( [
            \Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Controller::class,
            \Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Controller::class,
            \Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Controller::class,
            \Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Controller::class,
            \Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Controller::class,
            \Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Controller::class,
            Login_Action_Adapter::class,
            Rewrite_Rules::class,
            ...Component_Coordinator::SHORTCODE_ADAPTERS,
        ] as $class ) {
            $this->container->set( $class, fn() => $this->createStub( $class ) );
        }
        $export_adapter = $this->createMock( Export_Delivery_Adapter::class );
        $export_adapter->expects( self::once() )->method( 'handle_export' );
        $this->container->set( Export_Delivery_Adapter::class, fn() => $export_adapter );

        $this->coordinator->init_components();
    }

    public function test_handle_exports_delegates_to_delivery_adapter_when_requested(): void {
        $_GET['racketmanager_export'] = 'players';

        $export_adapter = $this->createMock( Export_Delivery_Adapter::class );
        $export_adapter->expects( self::once() )->method( 'handle_export' );
        $this->container->set( Export_Delivery_Adapter::class, fn() => $export_adapter );

        $this->coordinator->handle_exports();
    }

    public function test_handle_exports_falls_back_to_inline_delivery_adapter_when_not_in_container(): void {
        $_GET['racketmanager_export'] = 'unknown';
        unset( $GLOBALS['wp_stubs_last_wp_die'] );

        $this->coordinator->handle_exports();

        self::assertSame( 'Export function not found', $GLOBALS['wp_stubs_last_wp_die']['message'] ?? null );
    }

    public function test_handle_exports_does_nothing_when_no_export_param(): void {
        unset( $_GET['racketmanager_export'] );

        $export_adapter = $this->createMock( Export_Delivery_Adapter::class );
        $export_adapter->expects( self::never() )->method( 'handle_export' );
        $this->container->set( Export_Delivery_Adapter::class, fn() => $export_adapter );

        $this->coordinator->handle_exports();
    }
}
