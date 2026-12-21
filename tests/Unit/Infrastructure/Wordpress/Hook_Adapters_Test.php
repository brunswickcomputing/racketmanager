<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Ports\Pending_Result_Orchestrator_Interface;
use Racketmanager\Application\Fixture\Ports\Result_Reporting_Service_Interface;
use Racketmanager\Application\Mail\Ports\Mail_Filter_Service_Interface;
use Racketmanager\Application\Ports\Page_Title_Service_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Assets\Asset_Hook_Adapter;
use Racketmanager\Infrastructure\Wordpress\Assets\Asset_Manager;
use Racketmanager\Infrastructure\Wordpress\Auth\Login_Redirect_Adapter;
use Racketmanager\Infrastructure\Wordpress\Component\Component_Coordinator_Interface;
use Racketmanager\Infrastructure\Wordpress\Component\Component_Hook_Adapter;
use Racketmanager\Infrastructure\Wordpress\Locale\Locale_Adapter;
use Racketmanager\Infrastructure\Wordpress\Mail\Mail_Hook_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Shortcode_Registrar;
use Racketmanager\Infrastructure\Wordpress\Tasks\Pending_Result_Hook_Adapter;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Hook_Adapter;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Loader;
use Racketmanager\Services\Player_Service;

final class Hook_Adapters_Test extends TestCase {
    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_stubs_added_actions'] = [];
        $GLOBALS['wp_stubs_added_filters'] = [];
    }

    protected function tearDown(): void {
        $GLOBALS['wp_stubs_added_actions'] = [];
        $GLOBALS['wp_stubs_added_filters'] = [];
        unset( $GLOBALS['wp_stubs_locale'], $GLOBALS['wp_stubs_is_user_logged_in'], $GLOBALS['wp_stubs_last_safe_redirect'], $GLOBALS['post'] );
        parent::tearDown();
    }

    public function test_template_adapter_delegates(): void {
        $loader = $this->createMock( Template_Loader::class );
        $loader->expects( $this->once() )->method( 'register_hooks' );

        ( new Template_Hook_Adapter( $loader ) )->add_racketmanager_templates();
    }

    public function test_locale_adapter_updates_currency_code(): void {
        $adapter = new Locale_Adapter();
        self::assertSame( 'GBP', $adapter->currency_code() );

        $adapter->racketmanager_locale();

        self::assertSame( 'GBP', $adapter->currency_code() );
    }

    public function test_locale_adapter_falls_back_to_gbp_for_empty_locale_currency(): void {
        $GLOBALS['wp_stubs_locale'] = 'C';
        try {
            $adapter = new Locale_Adapter();
            $adapter->racketmanager_locale();

            self::assertSame( 'GBP', $adapter->currency_code() );
        } finally {
            unset( $GLOBALS['wp_stubs_locale'] );
            setlocale( LC_ALL, 'en_GB' );
        }
    }

    public function test_asset_adapter_delegates(): void {
        $manager = $this->createMock( Asset_Manager::class );
        $manager->expects( $this->once() )->method( 'load_frontend_styles' );
        $manager->expects( $this->once() )->method( 'load_frontend_scripts' )->with( 'GBP' );
        $adapter = new Asset_Hook_Adapter( $manager, new Locale_Adapter() );

        $adapter->load_styles();
        $adapter->load_scripts();
    }

    public function test_mail_adapter_delegates(): void {
        $mail = $this->createMock( Mail_Filter_Service_Interface::class );
        $mail->expects( $this->once() )->method( 'filter_mail' )->with( [ 'a' => 1 ] )->willReturn( [ 'b' => 2 ] );
        $title = $this->createMock( Page_Title_Service_Interface::class );
        $title->expects( $this->once() )->method( 'build_title' )->with( 'T', 'Site' )->willReturn( 'New' );
        $options = $this->createStub( Option_Service::class );
        $options->method( 'get_site_name' )->willReturn( 'Site' );
        $adapter = new Mail_Hook_Adapter( $mail, $title, $options, $this->createStub( View_Renderer_Interface::class ) );

        self::assertSame( [ 'b' => 2 ], $adapter->racketmanager_mail( [ 'a' => 1 ] ) );
        self::assertSame( 'New', $adapter->set_page_title( 'T' ) );
    }

    public function test_mail_adapter_builds_email_change_message_from_options(): void {
        $options = $this->createStub( Option_Service::class );
        $options->method( 'get_site_name' )->willReturn( 'Site' );
        $options->method( 'get_site_url' )->willReturn( 'https://x.test' );
        $options->method( 'get_admin_email' )->willReturn( 'admin@x.test' );
        $renderer = $this->createMock( View_Renderer_Interface::class );
        $renderer->expects( $this->once() )->method( 'render_to_string' )->with(
            'email/email-email-change',
            [
                'site_name'    => 'Site',
                'site_url'     => 'https://x.test',
                'user_login'   => 'pat1',
                'display_name' => 'Pat',
                'email_link'   => 'admin@x.test',
            ]
        )->willReturn( 'rendered' );
        $adapter = new Mail_Hook_Adapter(
            $this->createStub( Mail_Filter_Service_Interface::class ),
            $this->createStub( Page_Title_Service_Interface::class ),
            $options,
            $renderer
        );

        $result = $adapter->racketmanager_change_email_address( [ 'message' => 'old' ], [ 'display_name' => 'Pat' ], [ 'user_login' => 'pat1' ] );

        self::assertSame( 'rendered', $result['message'] );
    }

    public function test_login_redirect_skips_logged_in_users(): void {
        $GLOBALS['wp_stubs_is_user_logged_in']      = true;
        $GLOBALS['wp_stubs_last_safe_redirect']     = null;
        ( new Login_Redirect_Adapter( new Wp_Http_Request() ) )->redirect_to_login();

        self::assertNull( $GLOBALS['wp_stubs_last_safe_redirect'] );
    }

    public function test_login_redirect_skips_unprotected_slug(): void {
        $GLOBALS['wp_stubs_is_user_logged_in']  = false;
        $GLOBALS['wp_stubs_last_safe_redirect'] = null;
        $GLOBALS['post']                        = (object) [ 'post_name' => 'about' ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        ( new Login_Redirect_Adapter( new Wp_Http_Request() ) )->redirect_to_login();

        self::assertNull( $GLOBALS['wp_stubs_last_safe_redirect'] );
    }

    public function test_component_adapter_delegates(): void {
        $coordinator = $this->createMock( Component_Coordinator_Interface::class );
        $coordinator->expects( $this->once() )->method( 'init_components' )->with();
        $registrar = $this->createMock( Shortcode_Registrar::class );
        $registrar->expects( $this->once() )->method( 'register' );
        $adapter = new Component_Hook_Adapter( $coordinator, $registrar );

        $adapter->init_components();
        $adapter->load_shortcodes();

        $exporters = $adapter->racketmanager_register_exporter( [] );
        self::assertSame( 'Racketmanager exporter', $exporters['racketmanager_exporter']['exporter_friendly_name'] );
    }

    public function test_pending_result_adapter_delegates(): void {
        $orchestrator = $this->createMock( Pending_Result_Orchestrator_Interface::class );
        $orchestrator->expects( $this->once() )->method( 'chase_pending_results' )->with( 'cup' );
        $orchestrator->expects( $this->once() )->method( 'chase_pending_approvals' )->with( 'league' );
        $players = $this->createMock( Player_Service::class );
        $players->expects( $this->once() )->method( 'calculate_player_ratings' )->with( 7 );
        $adapter = new Pending_Result_Hook_Adapter( $orchestrator, $players, $this->createStub( Fixture_Repository_Interface::class ), $this->createStub( Result_Reporting_Service_Interface::class ) );

        $adapter->chase_pending_results( 'cup' );
        $adapter->chase_pending_approvals();
        $adapter->calculate_player_ratings( 7 );
    }

    public function test_report_fixture_result_reports_found_fixture_only(): void {
        $fixture  = $this->createStub( Fixture::class );
        $fixtures = $this->createStub( Fixture_Repository_Interface::class );
        $fixtures->method( 'find_by_id' )->willReturnCallback( static fn( int $id ) => 1 === $id ? $fixture : null );
        $reporting = $this->createMock( Result_Reporting_Service_Interface::class );
        $reporting->expects( $this->once() )->method( 'report_result' )->with( $fixture, 'league' );
        $adapter = new Pending_Result_Hook_Adapter( $this->createStub( Pending_Result_Orchestrator_Interface::class ), $this->createStub( Player_Service::class ), $fixtures, $reporting );

        $adapter->report_fixture_result( 1, 'league' );
        $adapter->report_fixture_result( 2, 'league' );
    }
}
