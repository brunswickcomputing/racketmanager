<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Account\Ports\User_Favourites_Gateway_Interface;
use Racketmanager\Application\Export\Ports\Data_Exporter_Interface;
use Racketmanager\Application\Finance\Commands\Set_Purchase_Order_Handler;
use Racketmanager\Application\General\Queries\Get_Alert_Handler;
use Racketmanager\Application\General\Queries\Get_Favourites_Handler;
use Racketmanager\Application\General\Queries\Get_Invoice_Handler;
use Racketmanager\Application\General\Queries\Get_Memberships_Handler;
use Racketmanager\Application\General\Queries\Get_Purchase_Order_Handler;
use Racketmanager\Application\Login\Queries\Get_Login_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Member_Account_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Password_Lost_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Password_Reset_Form_Handler;
use Racketmanager\Application\Login\Services\Auth_Service;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Message\Queries\Get_Message_Handler;
use Racketmanager\Application\Message\Queries\Get_Messages_Handler;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Application\Ports\Finance_Service_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Ports\Rating_Gateway_Interface;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;
use Racketmanager\Infrastructure\Events\Wordpress_Async_Domain_Event_Queue;
use Racketmanager\Infrastructure\Gateways\Account\Wp_User_Favourites_Gateway;
use Racketmanager\Infrastructure\Gateways\Mail\Wp_Mailer;
use Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway;
use Racketmanager\Infrastructure\Gateways\Payment\Stripe_Payment_Gateway;
use Racketmanager\Infrastructure\Gateways\Rating\Lta_Wtn_Gateway_Adapter;
use Racketmanager\Infrastructure\Security\Security_Service;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Time\Wordpress_Clock;
use Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Request_Guard;
use Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Assets\Asset_Manager;
use Racketmanager\Infrastructure\Wordpress\Auth\Auth_Email_Filter_Adapter;
use Racketmanager\Infrastructure\Wordpress\Auth\Login_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Auth\Password_Reset_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use Racketmanager\Infrastructure\Wordpress\Component\Component_Coordinator;
use Racketmanager\Infrastructure\Wordpress\Component\Component_Coordinator_Interface;
use Racketmanager\Infrastructure\Wordpress\Export\Export_Delivery_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Response\Json_Response_Factory;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Email_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\General_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Login_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Message_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Shortcode_Registrar;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Shortcode_View_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Rewrites\Rewrite_Rules;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Loader;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\RacketManager;
use Racketmanager\Repositories\Charge_Repository;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Communication\Ports\Message_Repository_Interface;
use Racketmanager\Domain\Season\Ports\Season_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Repositories\Invoice_Repository;
use Racketmanager\Repositories\Message_Repository;
use Racketmanager\Repositories\Season_Repository;
use Racketmanager\Repositories\User_Repository;
use Racketmanager\Services\Container\Providers\Core_Service_Provider;
use Racketmanager\Services\Container\Providers\Service_Provider_Interface;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Export\Export_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Mail\Mail_Filter_Service;
use Racketmanager\Application\Mail\Ports\Mail_Filter_Service_Interface;
use Racketmanager\Services\Notification\Notification_Service;
use Racketmanager\Services\Notify_Service;
use Racketmanager\Services\Season_Service;
use Racketmanager\Services\Seo\Page_Title_Service;
use Racketmanager\Application\Ports\Page_Title_Service_Interface;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use ReflectionProperty;
use TypeError;
use wpdb;

class Core_Service_ProviderTest extends TestCase {
    use Manages_Wordpress_Globals;

    private RacketManager $app;
    private Core_Service_Provider $provider;
    private Simple_Container $container;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $wpdb_mock = $this->createStub( wpdb::class );
        $wpdb_mock->prefix = 'wp_';
        $GLOBALS['wpdb'] = $wpdb_mock; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $this->app = $this->createStub( RacketManager::class );
        $this->app->method( 'get_options' )->willReturn( [] );
        $this->app->site_url = 'https://example.com';
        $this->app->site_name = 'Test Site';

        $this->provider  = new Core_Service_Provider( $this->app );
        $this->container = new Simple_Container();
        $this->provider->register( $this->container );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_implements_service_provider_interface(): void {
        $this->assertInstanceOf( Service_Provider_Interface::class, $this->provider );
    }

    public function test_construct_with_null_and_app_instance(): void {
        $null_provider  = new Core_Service_Provider( null );
        $null_container = new Simple_Container();
        $null_provider->register( $null_container );

        $this->assertTrue( $null_container->has( RacketManager::class ) );
        $this->assertTrue( $null_container->has_definition( RacketManager::class ) );

        $app_provider  = new Core_Service_Provider( $this->app );
        $app_container = new Simple_Container();
        $app_provider->register( $app_container );

        $this->assertTrue( $app_container->has( RacketManager::class ) );
        $this->assertSame( $this->app, $app_container->get( RacketManager::class ) );
    }

    public function test_get_racketmanager_app_when_null_throws_type_error(): void {
        $null_provider  = new Core_Service_Provider( null );
        $null_container = new Simple_Container();
        $null_provider->register( $null_container );

        $this->expectException( TypeError::class );
        $null_container->get( RacketManager::class );
    }

    public function test_registers_gateways_and_infrastructure_by_canonical_ids(): void {
        $this->assertTrue( $this->container->has( Domain_Event_Dispatcher_Interface::class ) );
        $this->assertTrue( $this->container->has( Simple_Domain_Event_Dispatcher::class ) );

        $this->assertTrue( $this->container->has( Async_Domain_Event_Queue_Interface::class ) );
        $this->assertTrue( $this->container->has( Wordpress_Async_Domain_Event_Queue::class ) );
        $this->assertInstanceOf( Wordpress_Async_Domain_Event_Queue::class, $this->container->get( Async_Domain_Event_Queue_Interface::class ) );

        $this->assertFalse( $this->container->has( 'rating_gateway' ) );
        $this->assertTrue( $this->container->has( Rating_Gateway_Interface::class ) );
        $this->assertTrue( $this->container->has( Lta_Wtn_Gateway_Adapter::class ) );
        $this->assertFalse( $this->container->has( 'wtn_api_client' ) );

        $this->assertTrue( $this->container->has( Mailer_Interface::class ) );
        $this->assertTrue( $this->container->has( Wp_Mailer::class ) );

        $this->assertTrue( $this->container->has( Clock_Interface::class ) );
        $this->assertTrue( $this->container->has( Wordpress_Clock::class ) );

        $this->assertTrue( $this->container->has( Option_Gateway_Interface::class ) );
        $this->assertTrue( $this->container->has( Wp_Option_Gateway::class ) );

        $this->assertTrue( $this->container->has( Http_Request_Interface::class ) );
        $this->assertTrue( $this->container->has( Wp_Http_Request::class ) );
        $this->assertInstanceOf( Wp_Http_Request::class, $this->container->get( Http_Request_Interface::class ) );

        $this->assertTrue( $this->container->has( Option_Service::class ) );

        $this->assertTrue( $this->container->has( Asset_Manager::class ) );

        $this->assertTrue( $this->container->has( Template_Loader::class ) );

        $this->assertTrue( $this->container->has( Plugin_Bootstrap::class ) );

        $this->assertTrue( $this->container->has( Shortcode_Registrar::class ) );

        $this->assertTrue( $this->container->has( Rewrite_Rules::class ) );
        $this->assertInstanceOf( Rewrite_Rules::class, $this->container->get( Rewrite_Rules::class ) );

        $this->assertTrue( $this->container->has( Payment_Gateway_Interface::class ) );
        $this->assertTrue( $this->container->has( Stripe_Payment_Gateway::class ) );

        $this->assertTrue( $this->container->has( User_Favourites_Gateway_Interface::class ) );
        $this->assertTrue( $this->container->has( Wp_User_Favourites_Gateway::class ) );
    }

    public function test_registers_core_services_by_canonical_ids(): void {
        $this->assertTrue( $this->container->has( RacketManager::class ) );

        $this->assertTrue( $this->container->has( Settings_Service_Interface::class ) );
        $this->assertTrue( $this->container->has( Settings_Service::class ) );

        $this->assertTrue( $this->container->has( Security_Service_Interface::class ) );
        $this->assertTrue( $this->container->has( Security_Service::class ) );

        $this->assertTrue( $this->container->has( Json_Response_Factory_Interface::class ) );
        $this->assertTrue( $this->container->has( Json_Response_Factory::class ) );

        $this->assertTrue( $this->container->has( Ajax_Request_Guard::class ) );
        $this->assertTrue( $this->container->has( Ajax_Registry::class ) );

        $this->assertTrue( $this->container->has( View_Renderer_Interface::class ) );
        $this->assertTrue( $this->container->has( Php_View_Renderer::class ) );

        $this->assertTrue( $this->container->has( Page_Title_Service_Interface::class ) );
        $this->assertTrue( $this->container->has( Page_Title_Service::class ) );

        $renderer = $this->createStub( Template_Renderer_Interface::class );
        $this->container->set( Template_Renderer_Interface::class, $renderer );
        $this->assertTrue( $this->container->has( Auth_Service::class ) );
        $this->assertInstanceOf( Auth_Service::class, $this->container->get( Auth_Service::class ) );
        $this->assertTrue( $this->container->has( Password_Reset_Action_Adapter::class ) );
        $this->assertInstanceOf( Password_Reset_Action_Adapter::class, $this->container->get( Password_Reset_Action_Adapter::class ) );
        $this->assertTrue( $this->container->has( Auth_Email_Filter_Adapter::class ) );
        $this->assertInstanceOf( Auth_Email_Filter_Adapter::class, $this->container->get( Auth_Email_Filter_Adapter::class ) );
        $this->assertTrue( $this->container->has( Login_Action_Adapter::class ) );
        $this->assertInstanceOf( Login_Action_Adapter::class, $this->container->get( Login_Action_Adapter::class ) );

        $this->assertTrue( $this->container->has( Mail_Filter_Service_Interface::class ) );
        $this->assertTrue( $this->container->has( Mail_Filter_Service::class ) );

        $this->assertTrue( $this->container->has( Component_Coordinator_Interface::class ) );
        $this->assertTrue( $this->container->has( Component_Coordinator::class ) );
    }

    public function test_login_adapter_receives_shared_subadapters_and_registers_twenty_hooks_once(): void {
        $GLOBALS['wp_stubs_added_actions'] = array();
        $GLOBALS['wp_stubs_added_filters'] = array();

        $renderer = $this->createStub( Template_Renderer_Interface::class );
        $this->container->set( Template_Renderer_Interface::class, $renderer );

        $pw_adapter    = $this->container->get( Password_Reset_Action_Adapter::class );
        $email_adapter = $this->container->get( Auth_Email_Filter_Adapter::class );

        // Subadapters alone do not register hooks on construction.
        $this->assertEmpty( $GLOBALS['wp_stubs_added_actions'] );
        $this->assertEmpty( $GLOBALS['wp_stubs_added_filters'] );

        $login_adapter = $this->container->get( Login_Action_Adapter::class );

        $pw_prop = new ReflectionProperty( Login_Action_Adapter::class, 'password_reset_adapter' );
        $pw_prop->setAccessible( true );
        $this->assertSame( $pw_adapter, $pw_prop->getValue( $login_adapter ) );

        $email_prop = new ReflectionProperty( Login_Action_Adapter::class, 'email_filter_adapter' );
        $email_prop->setAccessible( true );
        $this->assertSame( $email_adapter, $email_prop->getValue( $login_adapter ) );

        $action_count = array_sum( array_map( 'count', $GLOBALS['wp_stubs_added_actions'] ) );
        $filter_count = array_sum( array_map( 'count', $GLOBALS['wp_stubs_added_filters'] ) );

        $this->assertSame( 12, $action_count );
        $this->assertSame( 8, $filter_count );
        $this->assertSame( 20, $action_count + $filter_count );

        // Resolving again or calling subadapters does not duplicate hooks.
        $this->container->get( Login_Action_Adapter::class );
        $pw_adapter->register_hooks();
        $email_adapter->register_hooks();

        $action_count_after = array_sum( array_map( 'count', $GLOBALS['wp_stubs_added_actions'] ) );
        $filter_count_after = array_sum( array_map( 'count', $GLOBALS['wp_stubs_added_filters'] ) );

        $this->assertSame( 12, $action_count_after );
        $this->assertSame( 8, $filter_count_after );
    }

    public function test_registers_repository_services_by_canonical_ids(): void {
        $this->assertTrue( $this->container->has( Season_Repository_Interface::class ) );
        $this->assertTrue( $this->container->has( Season_Repository::class ) );

        $this->assertTrue( $this->container->has( Charge_Repository_Interface::class ) );
        $this->assertTrue( $this->container->has( Charge_Repository::class ) );

        $this->assertTrue( $this->container->has( Invoice_Repository_Interface::class ) );
        $this->assertTrue( $this->container->has( Invoice_Repository::class ) );

        $this->assertTrue( $this->container->has( User_Repository_Interface::class ) );
        $this->assertTrue( $this->container->has( User_Repository::class ) );

        $this->assertTrue( $this->container->has( Message_Repository_Interface::class ) );
        $this->assertTrue( $this->container->has( Message_Repository::class ) );
    }

    public function test_registers_services_and_exports_by_canonical_ids(): void {
        $this->assertTrue( $this->container->has( Season_Service::class ) );

        $this->assertTrue( $this->container->has( Finance_Service_Interface::class ) );
        $this->assertTrue( $this->container->has( Finance_Service::class ) );

        $this->assertTrue( $this->container->has( Notify_Service::class ) );

        $this->assertTrue( $this->container->has( Notification_Service::class ) );

        $this->assertTrue( $this->container->has( Data_Exporter_Interface::class ) );
        $this->assertTrue( $this->container->has( Export_Service::class ) );

        $this->assertTrue( $this->container->has( Rest_Controller_Adapter::class ) );

        $this->assertTrue( $this->container->has( Export_Delivery_Adapter::class ) );
    }

    public function test_registers_ajax_controllers_by_canonical_ids(): void {
        $this->assertTrue( $this->container->has( Account_Ajax_Adapter::class ) );

        $this->assertTrue( $this->container->has( Account_Ajax_Controller::class ) );

        $this->assertTrue( $this->container->has( Set_Purchase_Order_Handler::class ) );

        $this->assertTrue( $this->container->has( Finance_Ajax_Adapter::class ) );

        $this->assertTrue( $this->container->has( Finance_Ajax_Controller::class ) );
    }

    public function test_registers_shortcodes_and_handlers_by_canonical_ids(): void {
        $this->assertTrue( $this->container->has( Email_Shortcode_Adapter::class ) );

        $this->assertTrue( $this->container->has( Get_Login_Form_Handler::class ) );
        $this->assertTrue( $this->container->has( Get_Password_Lost_Form_Handler::class ) );
        $this->assertTrue( $this->container->has( Get_Password_Reset_Form_Handler::class ) );
        $this->assertTrue( $this->container->has( Get_Member_Account_Form_Handler::class ) );

        $this->assertTrue( $this->container->has( Login_Shortcode_Adapter::class ) );

        $this->assertTrue( $this->container->has( Get_Messages_Handler::class ) );
        $this->assertTrue( $this->container->has( Get_Message_Handler::class ) );

        $this->assertTrue( $this->container->has( Message_Shortcode_Adapter::class ) );

        $this->assertTrue( $this->container->has( Get_Favourites_Handler::class ) );
        $this->assertTrue( $this->container->has( Get_Invoice_Handler::class ) );
        $this->assertTrue( $this->container->has( Get_Purchase_Order_Handler::class ) );
        $this->assertTrue( $this->container->has( Get_Memberships_Handler::class ) );
        $this->assertTrue( $this->container->has( Get_Alert_Handler::class ) );

        $this->assertTrue( $this->container->has( General_Shortcode_Adapter::class ) );
    }

    public function test_resolves_standalone_infrastructure_services(): void {
        $this->assertInstanceOf( Wordpress_Clock::class, $this->container->get( Clock_Interface::class ) );
        $this->assertInstanceOf( Simple_Domain_Event_Dispatcher::class, $this->container->get( Domain_Event_Dispatcher_Interface::class ) );
        $this->assertInstanceOf( Wp_Mailer::class, $this->container->get( Mailer_Interface::class ) );
        $this->assertInstanceOf( Wp_Option_Gateway::class, $this->container->get( Option_Gateway_Interface::class ) );
        $this->assertInstanceOf( Security_Service::class, $this->container->get( Security_Service_Interface::class ) );
        $this->assertInstanceOf( Json_Response_Factory::class, $this->container->get( Json_Response_Factory_Interface::class ) );
        $this->assertInstanceOf( Ajax_Request_Guard::class, $this->container->get( Ajax_Request_Guard::class ) );
        $this->assertInstanceOf( Ajax_Registry::class, $this->container->get( Ajax_Registry::class ) );
        $this->assertInstanceOf( Php_View_Renderer::class, $this->container->get( View_Renderer_Interface::class ) );
        $this->assertInstanceOf( Lta_Wtn_Gateway_Adapter::class, $this->container->get( Rating_Gateway_Interface::class ) );
    }

    public function test_resolves_standalone_repositories(): void {
        $this->assertInstanceOf( Season_Repository::class, $this->container->get( Season_Repository_Interface::class ) );
        $this->assertInstanceOf( Charge_Repository::class, $this->container->get( Charge_Repository_Interface::class ) );
        $this->assertInstanceOf( Invoice_Repository::class, $this->container->get( Invoice_Repository_Interface::class ) );
        $this->assertInstanceOf( Message_Repository::class, $this->container->get( Message_Repository_Interface::class ) );
    }

    public function test_resolves_standalone_query_handlers(): void {
        $this->assertInstanceOf( Get_Password_Lost_Form_Handler::class, $this->container->get( Get_Password_Lost_Form_Handler::class ) );
        $this->assertInstanceOf( Get_Password_Reset_Form_Handler::class, $this->container->get( Get_Password_Reset_Form_Handler::class ) );
        $this->assertInstanceOf( Get_Alert_Handler::class, $this->container->get( Get_Alert_Handler::class ) );
    }

    public function test_interface_and_class_identifiers_resolve_to_shared_instances(): void {
        $clock = $this->container->get( Clock_Interface::class );
        $this->assertSame( $clock, $this->container->get( Clock_Interface::class ) );
        $this->assertSame( $clock, $this->container->get( Wordpress_Clock::class ) );

        $dispatcher = $this->container->get( Domain_Event_Dispatcher_Interface::class );
        $this->assertSame( $dispatcher, $this->container->get( Domain_Event_Dispatcher_Interface::class ) );
        $this->assertSame( $dispatcher, $this->container->get( Simple_Domain_Event_Dispatcher::class ) );

        $rating = $this->container->get( Rating_Gateway_Interface::class );
        $this->assertSame( $rating, $this->container->get( Rating_Gateway_Interface::class ) );
        $this->assertSame( $rating, $this->container->get( Lta_Wtn_Gateway_Adapter::class ) );
        $this->assertFalse( $this->container->has( 'wtn_api_client' ) );

        $mailer = $this->container->get( Mailer_Interface::class );
        $this->assertSame( $mailer, $this->container->get( Mailer_Interface::class ) );
        $this->assertSame( $mailer, $this->container->get( Wp_Mailer::class ) );

        $option_gateway = $this->container->get( Option_Gateway_Interface::class );
        $this->assertSame( $option_gateway, $this->container->get( Option_Gateway_Interface::class ) );
        $this->assertSame( $option_gateway, $this->container->get( Wp_Option_Gateway::class ) );

        $payment = $this->container->get( Payment_Gateway_Interface::class );
        $this->assertSame( $payment, $this->container->get( Payment_Gateway_Interface::class ) );
        $this->assertSame( $payment, $this->container->get( Stripe_Payment_Gateway::class ) );

        $favourites = $this->container->get( User_Favourites_Gateway_Interface::class );
        $this->assertSame( $favourites, $this->container->get( User_Favourites_Gateway_Interface::class ) );
        $this->assertSame( $favourites, $this->container->get( Wp_User_Favourites_Gateway::class ) );

        $security = $this->container->get( Security_Service_Interface::class );
        $this->assertSame( $security, $this->container->get( Security_Service_Interface::class ) );
        $this->assertSame( $security, $this->container->get( Security_Service::class ) );

        $this->assertSame( $this->container->get( Json_Response_Factory_Interface::class ), $this->container->get( Json_Response_Factory::class ) );

        $guard = $this->container->get( Ajax_Request_Guard::class );
        $this->assertSame( $guard, $this->container->get( Ajax_Request_Guard::class ) );

        $registry = $this->container->get( Ajax_Registry::class );
        $this->assertSame( $registry, $this->container->get( Ajax_Registry::class ) );

        $view_renderer = $this->container->get( View_Renderer_Interface::class );
        $this->assertSame( $view_renderer, $this->container->get( View_Renderer_Interface::class ) );
        $this->assertSame( $view_renderer, $this->container->get( Php_View_Renderer::class ) );

        $season_repo = $this->container->get( Season_Repository_Interface::class );
        $this->assertSame( $season_repo, $this->container->get( Season_Repository_Interface::class ) );
        $this->assertSame( $season_repo, $this->container->get( Season_Repository::class ) );

        $charge_repo = $this->container->get( Charge_Repository_Interface::class );
        $this->assertSame( $charge_repo, $this->container->get( Charge_Repository_Interface::class ) );
        $this->assertSame( $charge_repo, $this->container->get( Charge_Repository::class ) );

        $invoice_repo = $this->container->get( Invoice_Repository_Interface::class );
        $this->assertSame( $invoice_repo, $this->container->get( Invoice_Repository_Interface::class ) );
        $this->assertSame( $invoice_repo, $this->container->get( Invoice_Repository::class ) );

        $message_repo = $this->container->get( Message_Repository_Interface::class );
        $this->assertSame( $message_repo, $this->container->get( Message_Repository_Interface::class ) );
        $this->assertSame( $message_repo, $this->container->get( Message_Repository::class ) );

        $page_title = $this->container->get( Page_Title_Service_Interface::class );
        $this->assertSame( $page_title, $this->container->get( Page_Title_Service::class ) );
        $this->assertSame( $page_title, $this->container->get( Page_Title_Service_Interface::class ) );

        $app_service = $this->container->get( RacketManager::class );
        $this->assertSame( $app_service, $this->container->get( RacketManager::class ) );

        $settings = $this->container->get( Settings_Service_Interface::class );
        $this->assertSame( $settings, $this->container->get( Settings_Service_Interface::class ) );
        $this->assertSame( $settings, $this->container->get( Settings_Service::class ) );

        $mail_filter = $this->container->get( Mail_Filter_Service_Interface::class );
        $this->assertSame( $mail_filter, $this->container->get( Mail_Filter_Service_Interface::class ) );
        $this->assertSame( $mail_filter, $this->container->get( Mail_Filter_Service::class ) );

        $coordinator = $this->container->get( Component_Coordinator_Interface::class );
        $this->assertSame( $coordinator, $this->container->get( Component_Coordinator_Interface::class ) );
        $this->assertSame( $coordinator, $this->container->get( Component_Coordinator::class ) );

        $season_service = $this->container->get( Season_Service::class );
        $this->assertSame( $season_service, $this->container->get( Season_Service::class ) );

        $notify_service = $this->container->get( Notify_Service::class );
        $this->assertSame( $notify_service, $this->container->get( Notify_Service::class ) );

        $export_delivery = $this->container->get( Export_Delivery_Adapter::class );
        $this->assertSame( $export_delivery, $this->container->get( Export_Delivery_Adapter::class ) );

        $account_adapter = $this->container->get( Account_Ajax_Adapter::class );
        $this->assertSame( $account_adapter, $this->container->get( Account_Ajax_Adapter::class ) );

        $account_controller = $this->container->get( Account_Ajax_Controller::class );
        $this->assertSame( $account_controller, $this->container->get( Account_Ajax_Controller::class ) );

        $finance_stub = $this->createStub( Finance_Service::class );
        $this->container->set( Finance_Service_Interface::class, $finance_stub );
        $this->container->alias( Finance_Service::class, Finance_Service_Interface::class );

        $view_presenter_stub = $this->createStub( Shortcode_View_Presenter::class );
        $this->container->set( Shortcode_View_Presenter_Interface::class, $view_presenter_stub );

        $set_po = $this->container->get( Set_Purchase_Order_Handler::class );
        $this->assertSame( $set_po, $this->container->get( Set_Purchase_Order_Handler::class ) );

        $get_po = $this->container->get( Get_Purchase_Order_Handler::class );
        $this->assertSame( $get_po, $this->container->get( Get_Purchase_Order_Handler::class ) );

        $finance_adapter = $this->container->get( Finance_Ajax_Adapter::class );
        $this->assertSame( $finance_adapter, $this->container->get( Finance_Ajax_Adapter::class ) );

        $finance_controller = $this->container->get( Finance_Ajax_Controller::class );
        $this->assertSame( $finance_controller, $this->container->get( Finance_Ajax_Controller::class ) );

        $login_form = $this->container->get( Get_Login_Form_Handler::class );
        $this->assertSame( $login_form, $this->container->get( Get_Login_Form_Handler::class ) );

        $pw_lost = $this->container->get( Get_Password_Lost_Form_Handler::class );
        $this->assertSame( $pw_lost, $this->container->get( Get_Password_Lost_Form_Handler::class ) );

        $pw_reset = $this->container->get( Get_Password_Reset_Form_Handler::class );
        $this->assertSame( $pw_reset, $this->container->get( Get_Password_Reset_Form_Handler::class ) );

        $member_account = $this->container->get( Get_Member_Account_Form_Handler::class );
        $this->assertSame( $member_account, $this->container->get( Get_Member_Account_Form_Handler::class ) );

        $get_messages = $this->container->get( Get_Messages_Handler::class );
        $this->assertSame( $get_messages, $this->container->get( Get_Messages_Handler::class ) );

        $get_message = $this->container->get( Get_Message_Handler::class );
        $this->assertSame( $get_message, $this->container->get( Get_Message_Handler::class ) );

        $get_invoice = $this->container->get( Get_Invoice_Handler::class );
        $this->assertSame( $get_invoice, $this->container->get( Get_Invoice_Handler::class ) );

        $alert = $this->container->get( Get_Alert_Handler::class );
        $this->assertSame( $alert, $this->container->get( Get_Alert_Handler::class ) );
    }

    public function test_resolves_with_app_properties(): void {
        $custom_option_service  = $this->createStub( Option_Service::class );
        $custom_asset_manager   = $this->createStub( Asset_Manager::class );
        $custom_template_loader = $this->createStub( Template_Loader::class );

        $app                  = $this->createStub( RacketManager::class );
        $app->option_service  = $custom_option_service;
        $app->asset_manager   = $custom_asset_manager;
        $app->template_loader = $custom_template_loader;
        $app->site_name       = 'Custom Site Name';

        $provider  = new Core_Service_Provider( $app );
        $container = new Simple_Container();
        $provider->register( $container );

        $this->assertSame( $custom_option_service, $container->get( Option_Service::class ) );

        $this->assertSame( $custom_asset_manager, $container->get( Asset_Manager::class ) );

        $this->assertSame( $custom_template_loader, $container->get( Template_Loader::class ) );

        $page_title_service = $container->get( Page_Title_Service_Interface::class );
        $this->assertInstanceOf( Page_Title_Service::class, $page_title_service );
        $ref = new ReflectionProperty( Page_Title_Service::class, 'site_name' );
        $this->assertSame( 'Custom Site Name', $ref->getValue( $page_title_service ) );
    }

    public function test_resolves_with_null_app_fallback(): void {
        $provider  = new Core_Service_Provider( null );
        $container = new Simple_Container();
        $provider->register( $container );

        $option_service = $container->get( Option_Service::class );
        $this->assertInstanceOf( Option_Service::class, $option_service );
        $this->assertSame( $option_service, $container->get( Option_Service::class ) );

        $asset_manager = $container->get( Asset_Manager::class );
        $this->assertInstanceOf( Asset_Manager::class, $asset_manager );
        $this->assertSame( $asset_manager, $container->get( Asset_Manager::class ) );

        $template_loader = $container->get( Template_Loader::class );
        $this->assertInstanceOf( Template_Loader::class, $template_loader );
        $this->assertSame( $template_loader, $container->get( Template_Loader::class ) );

        $page_title_service = $container->get( Page_Title_Service_Interface::class );
        $this->assertInstanceOf( Page_Title_Service::class, $page_title_service );
        $ref = new ReflectionProperty( Page_Title_Service::class, 'site_name' );
        $this->assertNull( $ref->getValue( $page_title_service ) );
    }

    public function test_resolve_wpdb_throws_when_no_connection_is_available(): void {
        $saved = $GLOBALS['wpdb'] ?? null;
        unset( $GLOBALS['wpdb'] );
        try {
            $this->expectException( \RuntimeException::class );
            Core_Service_Provider::resolve_wpdb( new Simple_Container() );
        } finally {
            $GLOBALS['wpdb'] = $saved;
        }
    }

    public function test_resolve_wpdb_prefers_explicit_container_definition(): void {
        $connection = \Racketmanager\Tests\Support\Wpdb_Stub_Factory::create();
        $container  = new Simple_Container();
        $container->set( \wpdb::class, $connection );

        $this->assertSame( $connection, Core_Service_Provider::resolve_wpdb( $container ) );
    }

    public function test_wpdb_binding_returns_current_connection(): void {
        $this->assertSame( $GLOBALS['wpdb'], $this->container->get( wpdb::class ) );
    }

    public function test_wpdb_binding_throws_when_no_connection(): void {
        unset( $GLOBALS['wpdb'] );
        $this->expectException( \Racketmanager\Exceptions\Plugin_Exception::class );
        $this->container->get( wpdb::class );
    }

    public function test_migration_service_resolves_wpdb_identity(): void {
        $wpdb_stub = $GLOBALS['wpdb'];
        $service = $this->container->get( \Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service::class );

        $this->assertInstanceOf( \Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service::class, $service );
        $property = ( new \ReflectionClass( $service ) )->getProperty( 'wpdb' );
        $this->assertSame( $wpdb_stub, $property->getValue( $service ) );
    }
}
