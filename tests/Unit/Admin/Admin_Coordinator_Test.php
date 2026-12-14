<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Admin;

use Racketmanager\Admin\Admin_Match_Report;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin;
use Racketmanager\Admin\Admin_Page_Router;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Assets\Asset_Manager;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Public_Api;
use Racketmanager\RacketManager;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Player_Service;
use Racketmanager\Application\Player\Ports\Player_Rating_Scheduler_Interface;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Support\Test_Lifecycle_Resetter;
use ReflectionClass;
use ReflectionProperty;
use stdClass;
use TypeError;
use WP_Error;

require_once __DIR__ . '/../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Admin_Coordinator_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_stubs_added_actions'] = [];
        $GLOBALS['wp_stubs_added_filters'] = [];
        Test_Lifecycle_Resetter::reset_all();
        Plugin_Bootstrap::reset();
    }

    protected function tearDown(): void {
        Test_Lifecycle_Resetter::reset_all();
        Plugin_Bootstrap::reset();
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_router( ?Simple_Container $container = null, ?RacketManager $racketmanager = null ): Admin_Page_Router {
        $c  = $container ?? new Simple_Container();
        $rm = $racketmanager ?? ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        return new Admin_Page_Router(
            new \Racketmanager\Infrastructure\Wordpress\Admin\Container_Controller_Locator( $c ),
            $rm,
            new \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter(
                $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
                new \Racketmanager\Services\Admin\Admin_Message_Service( $this->createStub( \Racketmanager\Admin\Flash\Admin_Flash_Message_Store::class ) )
            ),
            new Wp_Http_Request()
        );
    }

    public function test_admin_does_not_extend_racketmanager(): void {
        self::assertFalse(
            is_subclass_of( Admin::class, RacketManager::class ),
            'Admin must NOT extend RacketManager; it should be a standalone admin presentation coordinator.'
        );
    }

    public function test_constructor_accepts_injected_dependencies(): void {
        $container     = new Simple_Container();
        $racketmanager = ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        $asset_manager = new Asset_Manager( new Wp_Http_Request(), 'https://example.test/', '/tmp/test', '1.2.3' );
        $admin_router  = $this->create_router( $container, $racketmanager );
        $ajax_admin    = $this->createStub( Admin_Ajax_Controller::class );

        $admin = new Admin(
            $racketmanager,
            $admin_router,
            $asset_manager,
            $ajax_admin
        );

        self::assertFalse( property_exists( $admin, 'container' ), 'Admin must not retain a service container.' );
        self::assertSame( $racketmanager, $admin->racketmanager );
        self::assertSame( $admin_router, $admin->admin_router );
        self::assertSame( $asset_manager, $admin->asset_manager );
        self::assertSame( $ajax_admin, $admin->ajax_admin );
        self::assertSame( $admin, Admin::get_instance() );
    }

    public function test_constructor_registers_expected_wordpress_admin_hooks(): void {
        $GLOBALS['wp_stubs_added_actions'] = [];
        $container     = new Simple_Container();
        $racketmanager = ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        $asset_manager = new Asset_Manager( new Wp_Http_Request() );
        $admin_router  = $this->create_router( $container, $racketmanager );

        $admin = new Admin( $racketmanager, $admin_router, $asset_manager );

        $actions = $GLOBALS['wp_stubs_added_actions'] ?? [];

        self::assertArrayHasKey( 'admin_enqueue_scripts', $actions );
        self::assertCount( 2, $actions['admin_enqueue_scripts'] );
        self::assertSame( [ $admin, 'load_scripts' ], $actions['admin_enqueue_scripts'][0]['callback'] );
        self::assertSame( [ $admin, 'load_styles' ], $actions['admin_enqueue_scripts'][1]['callback'] );

        self::assertArrayHasKey( 'admin_menu', $actions );
        self::assertArrayHasKey( 'admin_footer', $actions );
        self::assertArrayHasKey( 'show_user_profile', $actions );
        self::assertArrayHasKey( 'edit_user_profile', $actions );
        self::assertArrayHasKey( 'personal_options_update', $actions );
        self::assertArrayHasKey( 'edit_user_profile_update', $actions );
        self::assertArrayHasKey( 'publish_post', $actions );
        self::assertArrayHasKey( 'edit_post', $actions );
        self::assertArrayHasKey( 'add_meta_boxes', $actions );

        // Verify callbacks reference the Admin instance
        self::assertSame( [ $admin, 'menu' ], $actions['admin_menu'][0]['callback'] );
        self::assertSame( [ $admin, 'scroll_top' ], $actions['admin_footer'][0]['callback'] );
        self::assertSame( [ $admin, 'custom_user_profile_fields' ], $actions['show_user_profile'][0]['callback'] );
        self::assertSame( [ $admin, 'custom_user_profile_fields' ], $actions['edit_user_profile'][0]['callback'] );
        self::assertSame( [ $admin, 'update_extra_profile_fields' ], $actions['personal_options_update'][0]['callback'] );
        self::assertSame( [ $admin, 'update_extra_profile_fields' ], $actions['edit_user_profile_update'][0]['callback'] );
        self::assertSame( [ $admin, 'edit_match_report' ], $actions['publish_post'][0]['callback'] );
        self::assertSame( [ $admin, 'edit_match_report' ], $actions['edit_post'][0]['callback'] );
        self::assertSame( [ $admin, 'metaboxes' ], $actions['add_meta_boxes'][0]['callback'] );
    }

    public function test_singleton_lifecycle_and_reset(): void {
        Test_Lifecycle_Resetter::reset_admin();

        $app       = ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        $container = new Simple_Container();
        $router    = $this->create_router( $container, $app );
        $container->set( Admin_Page_Router::class, fn() => $router );
        $container->set( Admin::class, fn( Simple_Container $c ) => new Admin( $app, $router, new Asset_Manager( new Wp_Http_Request() ) ) ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found

        $admin1 = Admin::get_instance( $container, $app );
        $admin2 = Admin::get_instance();

        self::assertInstanceOf( Admin::class, $admin1 );
        self::assertSame( $admin1, $admin2 );

        Test_Lifecycle_Resetter::reset_admin();
        self::assertNull( Admin::get_current_instance() );

        // With a fresh container, get_instance creates and caches a fresh admin instance
        $container2 = new Simple_Container();
        $container2->set( Admin_Page_Router::class, fn() => $router );
        $container2->set( Admin::class, fn( Simple_Container $c ) => new Admin( $app, $router, new Asset_Manager( new Wp_Http_Request() ) ) ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $admin3 = Admin::get_instance( $container2, $app );

        self::assertInstanceOf( Admin::class, $admin3 );
        self::assertNotSame( $admin1, $admin3 );
        self::assertSame( $admin3, Admin::get_instance() );
    }

    public function test_get_instance_throws_exception_when_no_registered_admin(): void {
        Test_Lifecycle_Resetter::reset_admin();
        unset( $GLOBALS['racketmanager'] );

        $this->expectException( \LogicException::class );
        $this->expectExceptionMessage( 'Admin instance has not been initialized' );

        Admin::get_instance();
    }

    public function test_legacy_option_and_asset_delegations(): void {
        $racketmanager = ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        $racketmanager->options = [ 'currency' => 'EUR', 'title' => 'Tennis' ];
        $gateway = $this->createStub( Option_Gateway_Interface::class );
        $gateway->method( 'get_option' )->willReturnCallback(
            fn( string $key, mixed $default = false ) => 'racketmanager' === $key ? [ 'currency' => 'EUR', 'title' => 'Tennis' ] : $default // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound, WordPress.CodeAnalysis.AssignmentInTernaryCondition.FoundInTernaryCondition
        );
        $racketmanager->option_service = new Option_Service( $gateway );

        $asset_manager = new Asset_Manager( new Wp_Http_Request(), 'https://test.local/plugin/', '/tmp/test', '2.0.0' );

        $admin = new Admin(
            $racketmanager,
            null,
            $asset_manager
        );

        self::assertSame( [ 'currency' => 'EUR', 'title' => 'Tennis' ], $admin->get_options() );
        self::assertSame( 'EUR', $admin->get_options( 'currency' ) );
        self::assertSame( [ 'currency' => 'EUR', 'title' => 'Tennis' ], $admin->options );
        self::assertTrue( isset( $admin->options ) );

        $url = $admin->get_asset_url( 'dist/js/admin/ajax.js' );
        self::assertSame( 'https://test.local/plugin/dist/js/admin/ajax.js', $url );
    }

    public function test_schedule_player_ratings_delegates_to_player_service(): void {
        $player_service = $this->createMock( Player_Rating_Scheduler_Interface::class );
        $player_service->expects( self::once() )
            ->method( 'schedule_global_player_ratings' )
            ->willReturn( \Racketmanager\Application\Player\Rating_Schedule_Outcome::Scheduled );

        $admin = new Admin(
            ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor(),
            null,
            new Asset_Manager( new Wp_Http_Request() ),
            null,
            null,
            $player_service
        );

        $result = $admin->schedule_player_ratings();
        self::assertTrue( $result );
    }

    public function test_schedule_player_ratings_returns_error_when_player_service_is_not_injected(): void {
        $admin = new Admin(
            ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor(),
            null,
            new Asset_Manager( new Wp_Http_Request() )
        );

        $result = $admin->schedule_player_ratings();
        self::assertInstanceOf( WP_Error::class, $result );
        self::assertSame( 'service_unavailable', $result->get_error_code() );
    }

    public function test_plugin_actions_filters_links_array(): void {
        $admin = new Admin(
            ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor(),
            null,
            new Asset_Manager( new Wp_Http_Request() )
        );

        $links = [ 'deactivate' => '<a href="#">Deactivate</a>' ];
        $filtered = $admin->plugin_actions( $links );

        self::assertIsArray( $filtered );
        self::assertCount( 3, $filtered );
        self::assertArrayHasKey( 'settings', $filtered );
        self::assertArrayHasKey( 'documentation', $filtered );
        self::assertStringContainsString( 'admin.php?page=racketmanager-settings', $filtered['settings'] );
        self::assertStringContainsString( 'admin.php?page=racketmanager-doc', $filtered['documentation'] );
    }

    public function test_admin_service_provider_wires_admin_and_admin_page_router(): void {
        $app = ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        $app->options = [];
        $app->site_url = 'https://tennis.local';
        $app->site_name = 'Leigh & Westcliff';
        $app->option_service = new Option_Service( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() );

        $container = Container_Bootstrap::boot( $app );
        $app->container = $container;

        self::assertTrue( $container->has( Admin::class ) );
        self::assertFalse( $container->has_definition( 'admin' ) );
        self::assertTrue( $container->has( Admin_Page_Router::class ) );

        $admin1  = $container->get( Admin::class );
        $admin2  = $container->get( Admin::class );
        $router1 = $container->get( Admin_Page_Router::class );

        self::assertInstanceOf( Admin::class, $admin1 );
        self::assertSame( $admin1, $admin2 );
        self::assertInstanceOf( Admin_Page_Router::class, $router1 );

        // Injected dependencies on Admin
        self::assertFalse( property_exists( $admin1, 'container' ) );
        self::assertSame( $app, $admin1->racketmanager );
        self::assertSame( $router1, $admin1->admin_router );
        self::assertSame( $container->get( Asset_Manager::class ), $admin1->asset_manager );
        self::assertSame( $container->get( Admin_Ajax_Controller::class ), $admin1->ajax_admin );
    }

    public function test_plugin_bootstrap_launch_in_dashboard_returns_admin_and_preserves_racketmanager_global(): void {
        Test_Lifecycle_Resetter::reset_admin();

        $app = ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        $app->options   = [];
        $app->site_url  = 'https://tennis.local';
        $app->site_name = 'Leigh & Westcliff';
        $app->option_service = new Option_Service( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() );

        $container      = Container_Bootstrap::boot( $app );
        $app->container = $container;

        $result = Plugin_Bootstrap::launch( true, static fn() => $app );

        self::assertInstanceOf( Admin::class, $result );
        self::assertSame( $result, Admin::get_instance() );

        // Legacy $GLOBALS['racketmanager'] remains the RacketManager core instance
        self::assertInstanceOf( RacketManager::class, $GLOBALS['racketmanager'] );
        self::assertSame( $app, $GLOBALS['racketmanager'] );
        self::assertSame( $app, $result->racketmanager );
        self::assertFalse( property_exists( $result, 'container' ) );
        self::assertSame( $container->get( Admin::class ), $result );

        // Second launch returns the same admin instance
        $second_launch = Plugin_Bootstrap::launch( true, static fn() => $app );
        self::assertSame( $result, $second_launch );
    }

    public function test_early_admin_get_instance_then_launch_shares_single_instance_and_hooks(): void {
        Test_Lifecycle_Resetter::reset_admin();

        $app = ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        $app->options   = [];
        $app->site_url  = 'https://tennis.local';
        $app->site_name = 'Leigh & Westcliff';
        $app->option_service = new Option_Service( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() );

        $container      = Container_Bootstrap::boot( $app );
        $app->container = $container;
        Plugin_Bootstrap::set_container( $container );
        $GLOBALS['racketmanager'] = $app;

        $GLOBALS['wp_stubs_added_actions'] = [];

        // 1. Call Admin::get_instance() with no args
        $a1 = Admin::get_instance();
        self::assertInstanceOf( Admin::class, $a1 );
        self::assertCount( 1, $GLOBALS['wp_stubs_added_actions']['admin_menu'] ?? [] );

        // 2. Call launch(true)
        $a2 = Plugin_Bootstrap::launch( true, static fn() => $app );

        // Must be the exact same instance
        self::assertSame( $a1, $a2 );
        self::assertSame( $a1, $container->get( Admin::class ) );
        // admin_menu action must not be duplicated
        self::assertCount( 1, $GLOBALS['wp_stubs_added_actions']['admin_menu'] ?? [] );
    }

    public function test_admin_registers_ajax_hooks_on_ajax_registry(): void {
        $guard         = $this->createStub( \Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Request_Guard::class );
        $registry      = new \Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry( $guard );

        $ajax_controller = $this->createMock( Admin_Ajax_Controller::class );
        $ajax_controller->expects( self::once() )
            ->method( 'register_hooks' )
            ->with( $registry );

        $admin = new Admin(
            null,
            null,
            new Asset_Manager( new Wp_Http_Request() ),
            $ajax_controller,
            $registry
        );

        self::assertInstanceOf( Admin::class, $admin );
        self::assertSame( $ajax_controller, $admin->ajax_admin );
    }

    public function test_add_meta_box_resolves_current_league_from_league_repository(): void {
        $competition = \Racketmanager\Tests\Helpers\Competition_Test_Factory::create( id: 1, type: \Racketmanager\Domain\Competition\Competition_Type::LEAGUE );
        $event       = \Racketmanager\Domain\Competition\Event::from_object( (object) array( 'id' => 9, 'name' => 'Event', 'type' => 'singles', 'seasons' => array( '2026' => array( 'name' => '2026' ) ) ), $competition );
        $league      = \Racketmanager\Domain\Competition\League::from_object( (object) array( 'id' => 42, 'title' => 'Division 1' ), $event );
        $league->set_season( '2026' );

        $league_repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class );
        $league_repository->expects( self::once() )->method( 'find_by_id' )->with( 42 )->willReturn( $league );
        $league_repository->expects( self::once() )->method( 'find_names' )->willReturn( array( (object) array( 'id' => 42, 'name' => 'Division 1' ) ) );

        $fixture            = new \Racketmanager\Domain\Fixture\Fixture();
        $fixture->set_id( 77 );
        $fixture->set_league_id( 42 );
        $fixture->set_season( '2026' );

        $fixture_repository = $this->createMock( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class );
        $fixture_repository->expects( self::once() )->method( 'find_by_post' )->with( 5 )->willReturn( $fixture );

        $GLOBALS['post'] = (object) array( 'ID' => 5 ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $admin = new Admin(
            null,
            null,
            new Asset_Manager( new Wp_Http_Request() ),
            null,
            null,
            null,
            new Admin_Match_Report( new Wp_Http_Request(), $league_repository, $fixture_repository )
        );

        ob_start();
        try {
            $admin->add_meta_box( $GLOBALS['post'] );
        } finally {
            $html = (string) ob_get_clean();
        }

        self::assertStringContainsString( "name='curr_match_id' value=\"77\"", $html );
        self::assertStringContainsString( "<select name='season'></select>", $html );
    }

    public function test_add_meta_box_without_current_league_renders_without_seasons(): void {
        $league_repository = $this->createMock( League_Repository_Interface::class );
        $league_repository->method( 'find_names' )->willReturn( array( (object) array( 'id' => 42, 'name' => 'Division 1' ) ) );

        $GLOBALS['post'] = (object) array( 'ID' => 5 ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $admin = new Admin(
            null,
            null,
            new Asset_Manager( new Wp_Http_Request() ),
            null,
            null,
            null,
            new Admin_Match_Report( new Wp_Http_Request(), $league_repository, null )
        );

        ob_start();
        try {
            $admin->add_meta_box( $GLOBALS['post'] );
        } finally {
            $html = (string) ob_get_clean();
        }

        self::assertStringContainsString( 'Division 1', $html );
        self::assertStringNotContainsString( "<select name='season'></select>", $html );
    }

    public function test_add_meta_box_without_league_repository_renders_empty(): void {
        $GLOBALS['post'] = (object) array( 'ID' => 5 ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $admin = new Admin(
            null,
            null,
            new Asset_Manager( new Wp_Http_Request() )
        );

        ob_start();
        try {
            $admin->add_meta_box( $GLOBALS['post'] );
        } finally {
            $html = (string) ob_get_clean();
        }

        self::assertSame( '', $html );
    }

    public function test_register_admin_hooks_is_idempotent(): void {
        $GLOBALS['wp_stubs_added_actions'] = [];
        $admin = new Admin(
            null,
            null,
            new Asset_Manager( new Wp_Http_Request() )
        );

        $initial_count = count( $GLOBALS['wp_stubs_added_actions']['admin_menu'] ?? [] );
        self::assertSame( 1, $initial_count );

        $admin->register_admin_hooks();
        $admin->register_admin_hooks();

        self::assertCount( 1, $GLOBALS['wp_stubs_added_actions']['admin_menu'] ?? [] );
    }

    public function test_resolving_admin_or_admin_page_router_from_null_app_container_throws_exception(): void {
        $container = Container_Bootstrap::boot( null );

        $this->expectException( \LogicException::class );
        $container->get( Admin::class );
    }

    public function test_resolving_admin_page_router_from_null_app_container_throws_exception(): void {
        $container = Container_Bootstrap::boot( null );

        $this->expectException( \LogicException::class );
        $container->get( Admin_Page_Router::class );
    }

    public function test_constructor_stores_injected_match_report(): void {
        $report = new Admin_Match_Report( new Wp_Http_Request(), $this->createStub( League_Repository_Interface::class ), null );

        $admin = new Admin( null, null, null, null, null, null, $report );

        $prop = new ReflectionProperty( Admin::class, 'match_report' );
        self::assertSame( $report, $prop->getValue( $admin ) );
    }

    public function test_constructor_defaults_match_report_to_null_when_not_provided(): void {
        $admin = new Admin();

        $prop = new ReflectionProperty( Admin::class, 'match_report' );
        self::assertNull( $prop->getValue( $admin ) );
    }

    public function test_match_report_methods_are_noops_without_injected_report(): void {
        $admin    = new Admin();
        $post     = new \stdClass();
        $post->ID = 5;
        $_POST    = [ 'post_ID' => '5', 'racketmanager_match_report_nonce' => 'test_nonce' ];
        $GLOBALS['wp_stubs_wp_verify_nonce_calls'] = [];

        ob_start();
        $admin->add_meta_box( $post );
        $output = ob_get_clean();
        $admin->edit_match_report( 5 );

        self::assertSame( '', $output );
        self::assertEmpty( $GLOBALS['wp_stubs_wp_verify_nonce_calls'] );
    }

    public function test_match_report_methods_delegate_to_injected_report(): void {
        $post     = new \stdClass();
        $post->ID = 42;
        $report   = $this->createMock( Admin_Match_Report::class );
        $report->expects( self::once() )->method( 'edit_match_report' )->with( 42 );
        $report->expects( self::once() )->method( 'add_meta_box' )->with( $post );

        $admin = new Admin( null, null, null, null, null, null, $report );
        $admin->edit_match_report( 42 );
        $admin->add_meta_box( $post );
    }

    public function test_admin_screens_service_provider_wires_match_report(): void {
        Test_Lifecycle_Resetter::reset_admin();

        $app = ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        $app->options = [];
        $app->site_url = 'https://tennis.local';
        $app->site_name = 'Leigh & Westcliff';
        $app->option_service = new Option_Service( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() );

        $container = Container_Bootstrap::boot( $app );
        $app->container = $container;

        $league_repository  = $container->get( League_Repository_Interface::class );
        $fixture_repository = $container->get( Fixture_Repository_Interface::class );
        $admin = $container->get( Admin::class );

        $report_property = new ReflectionProperty( Admin::class, 'match_report' );
        $report          = $report_property->getValue( $admin );
        self::assertInstanceOf( Admin_Match_Report::class, $report );

        $league_property = new ReflectionProperty( Admin_Match_Report::class, 'league_repository' );
        self::assertSame( $league_repository, $league_property->getValue( $report ) );

        $fixture_property = new ReflectionProperty( Admin_Match_Report::class, 'fixture_repository' );
        self::assertSame( $fixture_repository, $fixture_property->getValue( $report ) );
    }

    public function test_ajax_hooks_are_not_registered_without_injected_registry(): void {
        $ajax_controller = $this->createMock( Admin_Ajax_Controller::class );
        $ajax_controller->expects( self::never() )->method( 'register_hooks' );

        $admin = new Admin(
            null,
            null,
            null,
            $ajax_controller
        );

        self::assertInstanceOf( Admin::class, $admin );
    }

    public function test_load_scripts_and_styles_are_noops_without_injected_asset_manager(): void {
        $admin = new Admin();

        $admin->load_scripts();
        $admin->load_styles();

        self::assertEmpty( $GLOBALS['wp_stubs_enqueued_scripts'] ?? [] );
        self::assertEmpty( $GLOBALS['wp_stubs_enqueued_styles'] ?? [] );
    }

    public function test_admin_has_no_container_or_service_locator_access_outside_get_instance(): void {
        $reflection = new ReflectionClass( Admin::class );
        $lines      = file( (string) $reflection->getFileName() );

        foreach ( $reflection->getMethods() as $method ) {
            if ( $method->getDeclaringClass()->getName() !== Admin::class || in_array( $method->getName(), [ 'get_instance', 'resolve_from_container' ], true ) ) {
                continue;
            }
            $body = implode( '', array_slice( $lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1 ) );
            self::assertDoesNotMatchRegularExpression(
                '/container|Simple_Container|->get\(\s*[A-Za-z_\\\\]+::class|->has\(\s*[A-Za-z_\\\\]+::class|->has_definition\(/i',
                $body,
                sprintf( 'Admin::%s() must not use a container or service locator.', $method->getName() )
            );
        }
    }

    public function test_admin_screens_service_provider_wires_all_dependencies_including_player_service(): void {
        Test_Lifecycle_Resetter::reset_admin();

        $app = ( new ReflectionClass( RacketManager::class ) )->newInstanceWithoutConstructor();
        $app->options = [];
        $app->site_url = 'https://tennis.local';
        $app->site_name = 'Leigh & Westcliff';
        $app->option_service = new Option_Service( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() );

        $container = Container_Bootstrap::boot( $app );
        $app->container = $container;

        $player_service = $container->get( Player_Service::class );
        self::assertInstanceOf( Player_Service::class, $player_service );

        $admin = $container->get( Admin::class );
        self::assertInstanceOf( Admin::class, $admin );

        $prop = new ReflectionProperty( Admin::class, 'player_service' );
        self::assertSame( $player_service, $prop->getValue( $admin ) );
    }
}
