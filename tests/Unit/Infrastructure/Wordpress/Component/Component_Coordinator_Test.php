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
use Racketmanager\Infrastructure\Wordpress\Export\Export_Delivery_Adapter;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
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
use Racketmanager\RacketManager;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use ReflectionClass;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Component_Coordinator_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Simple_Container $container;
    private Ajax_Registry $ajax_registry;
    private Component_Coordinator $coordinator;
    private RacketManager $app;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_action_hooks'] = array();

        $this->container     = new Simple_Container();
        $this->ajax_registry = new Ajax_Registry( $this->createStub( Ajax_Request_Guard::class ) );
        $this->coordinator   = new Component_Coordinator( $this->container, $this->ajax_registry, new Wp_Http_Request() );

        $this->app            = ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        $this->app->container = $this->container;
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_init_components_resolves_and_populates_all_app_properties(): void {
        $account_ajax    = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Controller::class );
        $club_ajax       = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Controller::class );
        $finance_ajax    = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Controller::class );
        $frontend_ajax   = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Controller::class );
        $fixture_ajax    = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Controller::class );
        $tournament_ajax = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Controller::class );

        $account_ajax->expects( self::once() )->method( 'register_hooks' )->with( $this->ajax_registry )
            ->willReturnCallback( static function ( Ajax_Registry $registry ) use ( $account_ajax ) {
                $registry->register(
                    'account_test_action',
                    [ $account_ajax, 'add_favourite' ],
                    new Ajax_Action_Policy( 'ajax-nonce', [ Ajax_Capability::LOGGED_IN ], 'security', \Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Failure_Format::JSON )
                );
            } );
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

        $general_adapter     = $this->createStub( General_Shortcode_Adapter::class );
        $club_adapter        = $this->createStub( Club_Shortcode_Adapter::class );
        $competition_adapter = $this->createStub( Competition_Shortcode_Adapter::class );
        $email_adapter       = $this->createStub( Email_Shortcode_Adapter::class );
        $event_adapter       = $this->createStub( Event_Shortcode_Adapter::class );
        $league_adapter      = $this->createStub( League_Shortcode_Adapter::class );
        $login_adapter       = $this->createStub( Login_Shortcode_Adapter::class );
        $matches_adapter     = $this->createStub( Matches_Shortcode_Adapter::class );
        $message_adapter     = $this->createStub( Message_Shortcode_Adapter::class );
        $tournament_adapter  = $this->createStub( Tournament_Shortcode_Adapter::class );
        $this->container->set( General_Shortcode_Adapter::class, fn() => $general_adapter );
        $this->container->set( Club_Shortcode_Adapter::class, fn() => $club_adapter );
        $this->container->set( Competition_Shortcode_Adapter::class, fn() => $competition_adapter );
        $this->container->set( Email_Shortcode_Adapter::class, fn() => $email_adapter );
        $this->container->set( Event_Shortcode_Adapter::class, fn() => $event_adapter );
        $this->container->set( League_Shortcode_Adapter::class, fn() => $league_adapter );
        $this->container->set( Login_Shortcode_Adapter::class, fn() => $login_adapter );
        $this->container->set( Matches_Shortcode_Adapter::class, fn() => $matches_adapter );
        $this->container->set( Message_Shortcode_Adapter::class, fn() => $message_adapter );
        $this->container->set( Tournament_Shortcode_Adapter::class, fn() => $tournament_adapter );
        $login = $this->createMock( \Racketmanager\Infrastructure\Wordpress\Auth\Login_Action_Adapter::class );
        $this->container->set( \Racketmanager\Infrastructure\Wordpress\Auth\Login_Action_Adapter::class, fn() => $login );

        $this->container->set( \Racketmanager\Infrastructure\Wordpress\Rewrites\Rewrite_Rules::class, fn() => $this->createMock( \Racketmanager\Infrastructure\Wordpress\Rewrites\Rewrite_Rules::class ) );
        $this->coordinator->init_components( $this->app );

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

        self::assertFalse( property_exists( $this->app, 'ajax_account' ) );
        self::assertFalse( property_exists( $this->app, 'ajax_club' ) );
        self::assertFalse( property_exists( $this->app, 'ajax_finance' ) );
        self::assertFalse( property_exists( $this->app, 'ajax_frontend' ) );
        self::assertFalse( property_exists( $this->app, 'ajax_fixture' ) );
        self::assertFalse( property_exists( $this->app, 'ajax_tournament' ) );

        self::assertInstanceOf( \Racketmanager\Public\Shortcodes::class, $this->app->shortcodes );
        self::assertSame( $general_adapter, $this->app->shortcodes_general );
        self::assertSame( $club_adapter, $this->app->shortcodes_club );
        self::assertSame( $competition_adapter, $this->app->shortcodes_competition );
        self::assertSame( $email_adapter, $this->app->shortcodes_email );
        self::assertSame( $event_adapter, $this->app->shortcodes_event );
        self::assertSame( $league_adapter, $this->app->shortcodes_league );
        self::assertSame( $login_adapter, $this->app->shortcodes_login );
        self::assertSame( $matches_adapter, $this->app->shortcodes_match );
        self::assertSame( $message_adapter, $this->app->shortcodes_message );
        self::assertSame( $tournament_adapter, $this->app->shortcodes_tournament );

        self::assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Rewrites\Rewrite_Rules::class, $this->app->rewrites );
        self::assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Auth\Login_Action_Adapter::class, $this->app->login );
    }

    public function test_handle_exports_delegates_to_delivery_adapter_when_requested(): void {
        $_GET['racketmanager_export'] = 'players';

        $export_adapter = $this->createMock( Export_Delivery_Adapter::class );
        $export_adapter->expects( self::once() )->method( 'handle_export' );
        $this->container->set( Export_Delivery_Adapter::class, fn() => $export_adapter );

        $this->coordinator->handle_exports( $this->app );
    }

    public function test_handle_exports_falls_back_to_inline_delivery_adapter_when_not_in_container(): void {
        $_GET['racketmanager_export'] = 'unknown';
        unset( $GLOBALS['wp_stubs_last_wp_die'] );

        $this->coordinator->handle_exports( $this->app );

        self::assertSame( 'Export function not found', $GLOBALS['wp_stubs_last_wp_die']['message'] ?? null );
    }

    public function test_handle_exports_does_nothing_when_no_export_param(): void {
        unset( $_GET['racketmanager_export'] );

        $export_adapter = $this->createMock( Export_Delivery_Adapter::class );
        $export_adapter->expects( self::never() )->method( 'handle_export' );
        $this->container->set( Export_Delivery_Adapter::class, fn() => $export_adapter );

        $this->coordinator->handle_exports( $this->app );
    }
}
