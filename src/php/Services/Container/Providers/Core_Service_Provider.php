<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Container\Providers;

use Racketmanager\Application\Competition\Ports\Season_Service_Interface;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Notification\Queries\Get_Notification_Fixture_Data_Handler;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Finance\Commands\Set_Purchase_Order_Handler;
use Racketmanager\Application\Finance\Commands\Update_Payment_Handler;
use Racketmanager\Application\Finance\Commands\Cancel_Invoice_Handler;
use Racketmanager\Application\Finance\Commands\Set_Invoice_Status_Handler;
use Racketmanager\Application\Finance\Listeners\Invoice_Cancelled_Listener;
use Racketmanager\Application\Finance\Listeners\Invoice_Issued_Listener;
use Racketmanager\Application\Finance\Notifications\Send_Invoice_Cancelled_Email_Handler;
use Racketmanager\Application\Tournament\Ports\Tournament_Notification_Mailer_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Cancelled_Event;
use Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Payment_Receipt_Email_Handler;
use Racketmanager\Domain\Finance\Events\Invoice_Issued_Event;
use Racketmanager\Application\General\Queries\Get_Alert_Handler;
use Racketmanager\Application\General\Queries\Get_Favourites_Handler;
use Racketmanager\Application\General\Queries\Get_Invoice_Handler;
use Racketmanager\Application\General\Queries\Get_Memberships_Handler;
use Racketmanager\Application\General\Queries\Get_Player_Handler;
use Racketmanager\Application\General\Queries\Get_Player_Search_Handler;
use Racketmanager\Application\General\Queries\Get_Players_Handler;
use Racketmanager\Application\General\Queries\Get_Purchase_Order_Handler;
use Racketmanager\Application\General\Queries\Get_Team_Order_Handler;
use Racketmanager\Application\Login\Queries\Get_Login_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Member_Account_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Password_Lost_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Password_Reset_Form_Handler;
use Racketmanager\Application\Login\Services\Auth_Service;
use Racketmanager\Application\Message\Queries\Get_Message_Handler;
use Racketmanager\Application\Message\Queries\Get_Messages_Handler;
use Racketmanager\Application\Export\Ports\Data_Exporter_Interface;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Command_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Payment_Service_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Domain_Event_Serializer_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Ports\Rating_Gateway_Interface;
use Racketmanager\Application\Account\Ports\User_Favourites_Gateway_Interface;
use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;
use Racketmanager\Application\Ports\Current_Post_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\League_Mode_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Ports\Event_Dispatcher_Interface;
use Racketmanager\Application\Ports\Filter_Gateway_Interface;
use Racketmanager\Infrastructure\Wordpress\Wp_Current_Post;
use Racketmanager\Application\Ports\Logger_Interface;
use Racketmanager\Application\Ports\Transaction_Manager_Interface;
use Racketmanager\Application\Ports\Translator_Interface;
use Racketmanager\Infrastructure\Wordpress\Wp_Current_User;
use Racketmanager\Infrastructure\Wordpress\Auth\Wp_Redirect_Gateway;
use Racketmanager\Infrastructure\Wordpress\Auth\Wp_User_Account_Gateway;
use Racketmanager\Infrastructure\Wordpress\Auth\Wp_User_Capability;
use Racketmanager\Application\Login\Ports\User_Account_Gateway_Interface;
use Racketmanager\Application\Ports\Redirect_Gateway_Interface;
use Racketmanager\Application\Ports\User_Capability_Interface;
use Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher;
use Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway;
use Racketmanager\Infrastructure\Wordpress\Wp_Logger;
use Racketmanager\Infrastructure\Wordpress\Wp_Translator;
use Racketmanager\Infrastructure\Wordpress\Wpdb_Transaction_Manager;
use Racketmanager\Infrastructure\Events\Json_Domain_Event_Serializer;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;
use Racketmanager\Infrastructure\Events\Wordpress_Async_Domain_Event_Queue;
use Racketmanager\Infrastructure\Migration\Migration_Runner;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_0;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_1;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_2;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_3;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_4;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_5;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_6;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_7;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_8;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_9;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_10;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_11;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_12;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_13;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_14;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_15;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_16;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_17;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_24;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_18;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_19;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_20;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_21;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_22;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_23;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_25;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_26;
use Racketmanager\Infrastructure\Migration\Checked_Database;
use Racketmanager\Application\Club\Ports\Club_Role_Service_Interface;
use Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service;
use Racketmanager\Infrastructure\Wordpress\Database\Wpdb_Connection;
use Racketmanager\Infrastructure\Gateways\Account\Wp_User_Favourites_Gateway;
use Racketmanager\Infrastructure\Gateways\Mail\Wp_Mailer;
use Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway;
use Racketmanager\Infrastructure\Gateways\Payment\Stripe_Payment_Gateway;
use Racketmanager\Infrastructure\Gateways\Rating\Lta_Wtn_Gateway_Adapter;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Repositories\Charge_Repository;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Communication\Ports\Message_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Season\Ports\Season_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Repositories\Invoice_Repository;
use Racketmanager\Repositories\League_Repository;
use Racketmanager\Repositories\Message_Repository;
use Racketmanager\Repositories\Season_Repository;
use Racketmanager\Repositories\User_Repository;
use Racketmanager\Infrastructure\Security\Security_Service;
use Racketmanager\Infrastructure\Time\Wordpress_Clock;
use Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Request_Guard;
use Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Assets\Asset_Manager;
use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use Racketmanager\Infrastructure\Wordpress\Component\Component_Coordinator;
use Racketmanager\Infrastructure\Wordpress\Component\Component_Coordinator_Interface;
use Racketmanager\Infrastructure\Wordpress\Auth\Auth_Email_Filter_Adapter;
use Racketmanager\Infrastructure\Wordpress\Auth\Login_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Auth\Password_Reset_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Export\Export_Delivery_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Request_Context;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Query_Vars;
use Racketmanager\Infrastructure\Wordpress\Response\Json_Response_Factory;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Email_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\General_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Login_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Message_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Shortcode_Registrar;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Email_Shortcode_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Invoice_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Message_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Player_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Shortcode_View_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Rewrites\Rewrite_Rules;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Loader;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Export\Export_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Fixture\Fixture_Detail_Service;
use Racketmanager\Services\Mail\Mail_Filter_Service;
use Racketmanager\Application\Mail\Ports\Mail_Filter_Service_Interface;
use Racketmanager\Application\Notification\Ports\Notification_Presenter_Interface;
use Racketmanager\Services\Notification\Notification_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Result\Result_Reporting_Service;
use Racketmanager\Services\Season_Service;
use Racketmanager\Services\Seo\Page_Title_Service;
use Racketmanager\Application\Ports\Page_Title_Service_Interface;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Services\Validator\Competition_Config_Validator_Factory;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Application\Ports\Locale_Currency_Interface;
use Racketmanager\Infrastructure\Wordpress\Locale\Locale_Adapter;
use Racketmanager\Application\Ports\Billing_Settings_Interface;
use Racketmanager\Application\Ports\Competition_Rules_Settings_Interface;
use Racketmanager\Application\Ports\Display_Settings_Interface;
use Racketmanager\Application\Ports\Integration_Keys_Interface;
use Racketmanager\Application\Ports\Plugin_Version_Interface;
use Racketmanager\Application\Ports\Roster_Policy_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Billing_Settings_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Competition_Rules_Settings_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Display_Settings_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Integration_Keys_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Plugin_Version_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Racketmanager_Option_Reader;
use Racketmanager\Infrastructure\Wordpress\Options\Roster_Policy_Adapter;
use wpdb;

/**
 * Service provider for core infrastructure, gateways, shared repositories, and general handlers.
 */
final readonly class Core_Service_Provider implements Service_Provider_Interface {

    /**
     * @param Simple_Container $container a Simple_Container instance.
     *
     * @return void
     */
    public function register( Simple_Container $container ): void {
        $this->register_gateways_and_infrastructure( $container );
        $this->register_core_services( $container );
        $this->register_repositories( $container );
        $this->register_services_and_exports( $container );
        $this->register_ajax_controllers( $container );
        $this->register_shortcodes_and_handlers( $container );

        Request_Context::set_query_vars( $container->get( Query_Vars_Interface::class ) );
    }

    /**
     * @param Simple_Container $container a Simple_Container instance.
     *
     * @return void
     */
    private function register_gateways_and_infrastructure( Simple_Container $container ): void {

        $container->set( Domain_Event_Dispatcher_Interface::class, fn(): Domain_Event_Dispatcher_Interface => new Simple_Domain_Event_Dispatcher() );
        $container->alias( Simple_Domain_Event_Dispatcher::class, Domain_Event_Dispatcher_Interface::class );

        $container->set( Domain_Event_Serializer_Interface::class, fn(): Domain_Event_Serializer_Interface => new Json_Domain_Event_Serializer() );
        $container->alias( Json_Domain_Event_Serializer::class, Domain_Event_Serializer_Interface::class );

        $container->set( Async_Domain_Event_Queue_Interface::class, fn( Simple_Container $c ): Async_Domain_Event_Queue_Interface => new Wordpress_Async_Domain_Event_Queue( $c->get( Domain_Event_Dispatcher_Interface::class ), $c->get( Domain_Event_Serializer_Interface::class ) ) );
        $container->alias( Wordpress_Async_Domain_Event_Queue::class, Async_Domain_Event_Queue_Interface::class );

        $container->set( Rating_Gateway_Interface::class, fn(): Rating_Gateway_Interface => new Lta_Wtn_Gateway_Adapter() );
        $container->alias( Lta_Wtn_Gateway_Adapter::class, Rating_Gateway_Interface::class );
        $container->set( \Racketmanager\Domain\Ports\Lta_Player_Lookup_Interface::class, fn( Simple_Container $c ): \Racketmanager\Domain\Ports\Lta_Player_Lookup_Interface => $c->get( Lta_Wtn_Gateway_Adapter::class ) );

        $container->set( Mailer_Interface::class, fn( Simple_Container $c ): Mailer_Interface => new Wp_Mailer( $c->get( Logger_Interface::class ) ) );
        $container->alias( Wp_Mailer::class, Mailer_Interface::class );

        $container->set( Clock_Interface::class, fn(): Clock_Interface => new Wordpress_Clock() );
        $container->alias( Wordpress_Clock::class, Clock_Interface::class );

        $container->set( Option_Gateway_Interface::class, fn(): Option_Gateway_Interface => new Wp_Option_Gateway() );
        $container->alias( Wp_Option_Gateway::class, Option_Gateway_Interface::class );

        $container->set( Query_Vars_Interface::class, fn(): Query_Vars_Interface => new Wp_Query_Vars() );
        $container->alias( Wp_Query_Vars::class, Query_Vars_Interface::class );

        $container->set( Http_Request_Interface::class, fn(): Http_Request_Interface => new Wp_Http_Request() );
        $container->alias( Wp_Http_Request::class, Http_Request_Interface::class );

        $container->set( Option_Service::class, fn( Simple_Container $c ): Option_Service => new Option_Service( $c->get( Option_Gateway_Interface::class ) ) );
        $container->alias( Player_Roster_Policy_Interface::class, Option_Service::class );
        $container->alias( Site_Info_Interface::class, Option_Service::class );

        $container->set( Asset_Manager::class, fn( Simple_Container $c ): Asset_Manager => new Asset_Manager( $c->get( Http_Request_Interface::class ) ) );

        $container->set( Template_Loader::class, fn(): Template_Loader => new Template_Loader() );

        $container->set( Plugin_Bootstrap::class, fn( Simple_Container $c ): Plugin_Bootstrap => new Plugin_Bootstrap( $c ) );

        $container->set( Shortcode_Registrar::class, fn( Simple_Container $c ): Shortcode_Registrar => new Shortcode_Registrar( $c ) );

        $container->set( Rewrite_Rules::class, fn(): Rewrite_Rules => new Rewrite_Rules() );

        $container->set( Racketmanager_Option_Reader::class, fn( Simple_Container $c ): Racketmanager_Option_Reader => new Racketmanager_Option_Reader( $c->get( Option_Gateway_Interface::class ) ) );
        $container->set( Billing_Settings_Interface::class, fn( Simple_Container $c ): Billing_Settings_Interface => new Billing_Settings_Adapter( $c->get( Racketmanager_Option_Reader::class ) ) );
        $container->set( Integration_Keys_Interface::class, fn( Simple_Container $c ): Integration_Keys_Interface => new Integration_Keys_Adapter( $c->get( Racketmanager_Option_Reader::class ) ) );
        $container->set( Roster_Policy_Interface::class, fn( Simple_Container $c ): Roster_Policy_Interface => new Roster_Policy_Adapter( $c->get( Racketmanager_Option_Reader::class ) ) );
        $container->set( Display_Settings_Interface::class, fn( Simple_Container $c ): Display_Settings_Interface => new Display_Settings_Adapter( $c->get( Racketmanager_Option_Reader::class ) ) );
        $container->set( Competition_Rules_Settings_Interface::class, fn( Simple_Container $c ): Competition_Rules_Settings_Interface => new Competition_Rules_Settings_Adapter( $c->get( Racketmanager_Option_Reader::class ) ) );
        $container->set( Plugin_Version_Interface::class, fn( Simple_Container $c ): Plugin_Version_Interface => new Plugin_Version_Adapter( $c->get( Racketmanager_Option_Reader::class ) ) );

        $container->set( Payment_Gateway_Interface::class, fn( Simple_Container $c ): Payment_Gateway_Interface => new Stripe_Payment_Gateway( null, $c->get( Billing_Settings_Interface::class )->billing()->secret_key() ) );
        $container->alias( Stripe_Payment_Gateway::class, Payment_Gateway_Interface::class );

        $container->set( User_Favourites_Gateway_Interface::class, fn( Simple_Container $c ): User_Favourites_Gateway_Interface => new Wp_User_Favourites_Gateway( $c->get( Security_Service_Interface::class ) ) );
        $container->alias( Wp_User_Favourites_Gateway::class, User_Favourites_Gateway_Interface::class );
    }

    /**
     * @param Simple_Container $container a Simple_Container instance.
     *
     * @return void
     */
    private function register_core_services( Simple_Container $container ): void {

        $container->set( Settings_Service_Interface::class, fn( Simple_Container $c ): Settings_Service_Interface => new Settings_Service( $c->get( Option_Service::class )->get_options(), $c->get( Option_Gateway_Interface::class ) ) );
        $container->alias( Settings_Service::class, Settings_Service_Interface::class );

        $container->set( Security_Service_Interface::class, fn(): Security_Service_Interface => new Security_Service() );
        $container->alias( Security_Service::class, Security_Service_Interface::class );

        $container->set( Json_Response_Factory_Interface::class, fn(): Json_Response_Factory_Interface => new Json_Response_Factory() );
        $container->alias( Json_Response_Factory::class, Json_Response_Factory_Interface::class );

        $container->set(
            Ajax_Request_Guard::class,
            fn( Simple_Container $c ): Ajax_Request_Guard => new Ajax_Request_Guard(
                $c->get( Security_Service_Interface::class ),
                $c->get( Json_Response_Factory_Interface::class )
            )
        );

        $container->set(
            Ajax_Registry::class,
            fn( Simple_Container $c ): Ajax_Registry => new Ajax_Registry(
                $c->get( Ajax_Request_Guard::class )
            )
        );

        $container->set( View_Renderer_Interface::class, fn(): View_Renderer_Interface => new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ) );
        $container->alias( Php_View_Renderer::class, View_Renderer_Interface::class );

        $container->set( Page_Title_Service_Interface::class, fn( Simple_Container $c ): Page_Title_Service_Interface => new Page_Title_Service( $c->get( Site_Info_Interface::class )->get_site_name(), $c->get( Query_Vars_Interface::class ) ) );
        $container->alias( Page_Title_Service::class, Page_Title_Service_Interface::class );

        $container->set(
            Auth_Service::class,
            fn( Simple_Container $c ): Auth_Service => new Auth_Service(
                $c->get( Site_Info_Interface::class ),
                $c->get( Current_User_Interface::class ),
                $c->get( Template_Renderer_Interface::class ),
                $c->get( User_Account_Gateway_Interface::class ),
                $c->get( Redirect_Gateway_Interface::class ),
                $c->get( User_Capability_Interface::class )
            )
        );

        $container->set(
            Password_Reset_Action_Adapter::class,
            fn( Simple_Container $c ): Password_Reset_Action_Adapter => new Password_Reset_Action_Adapter(
                $c->get( Auth_Service::class )
            )
        );

        $container->set(
            Auth_Email_Filter_Adapter::class,
            fn( Simple_Container $c ): Auth_Email_Filter_Adapter => new Auth_Email_Filter_Adapter(
                $c->get( Auth_Service::class )
            )
        );

        $container->set(
            Login_Action_Adapter::class,
            fn( Simple_Container $c ): Login_Action_Adapter => new Login_Action_Adapter(
                $c->get( Auth_Service::class ),
                $c->get( Option_Service::class ),
                $c->get( Password_Reset_Action_Adapter::class ),
                $c->get( Auth_Email_Filter_Adapter::class )
            )
        );

        $container->set( Mail_Filter_Service_Interface::class, fn( Simple_Container $c ): Mail_Filter_Service_Interface => new Mail_Filter_Service( $c->get( Message_Repository_Interface::class ) ) );
        $container->alias( Mail_Filter_Service::class, Mail_Filter_Service_Interface::class );

        $container->set(
            Component_Coordinator_Interface::class,
            fn( Simple_Container $c ): Component_Coordinator_Interface => new Component_Coordinator(
                $c,
                $c->get( Ajax_Registry::class ),
                $c->get( Http_Request_Interface::class )
            )
        );
        $container->alias( Component_Coordinator::class, Component_Coordinator_Interface::class );
    }

    /**
     * @param Simple_Container $container a Simple_Container instance.
     *
     * @return void
     */
    private function register_repositories( Simple_Container $container ): void {

        $container->set( wpdb::class, static fn(): wpdb => self::current_wpdb() );
        $container->set( Translator_Interface::class, static fn(): Translator_Interface => new Wp_Translator() );
        $container->set( Current_User_Interface::class, static fn(): Current_User_Interface => new Wp_Current_User() );
        $container->set( User_Account_Gateway_Interface::class, static fn(): User_Account_Gateway_Interface => new Wp_User_Account_Gateway() );
        $container->set( Redirect_Gateway_Interface::class, static fn(): Redirect_Gateway_Interface => new Wp_Redirect_Gateway() );
        $container->set( User_Capability_Interface::class, static fn(): User_Capability_Interface => new Wp_User_Capability() );
        $container->set( Current_Post_Interface::class, static fn(): Current_Post_Interface => new Wp_Current_Post() );
        $container->set( Logger_Interface::class, static fn(): Logger_Interface => new Wp_Logger() );
        $container->set( Event_Dispatcher_Interface::class, static fn(): Event_Dispatcher_Interface => new Wp_Event_Dispatcher() );
        $container->set( Filter_Gateway_Interface::class, static fn(): Filter_Gateway_Interface => new Wp_Filter_Gateway() );
        $container->set( League_Mode_Lookup::class, static fn( Simple_Container $c ): League_Mode_Lookup => new League_Mode_Lookup( $c->get( Filter_Gateway_Interface::class ) ) );
        $container->set( Sport_Lookup::class, static fn( Simple_Container $c ): Sport_Lookup => new Sport_Lookup( $c->get( Filter_Gateway_Interface::class ) ) );
        $container->set( Point_Format_Lookup::class, static fn( Simple_Container $c ): Point_Format_Lookup => new Point_Format_Lookup( $c->get( Filter_Gateway_Interface::class ) ) );
        $container->set( Transaction_Manager_Interface::class, fn( Simple_Container $c ): Transaction_Manager_Interface => new Wpdb_Transaction_Manager( self::resolve_wpdb( $c ) ) );
        $container->set( Migration_Runner::class, fn( Simple_Container $c ): Migration_Runner => new Migration_Runner( $c->get( Option_Service::class ), self::resolve_wpdb( $c ), self::build_migrations( $c ), (string) constant( 'RACKETMANAGER_DBVERSION' ) ) );
        $container->set( Season_Repository_Interface::class, fn( Simple_Container $c ): Season_Repository_Interface => new Season_Repository( self::resolve_wpdb( $c ) ) );
        $container->alias( Season_Repository::class, Season_Repository_Interface::class );

        $container->set( Charge_Repository_Interface::class, fn( Simple_Container $c ): Charge_Repository_Interface => new Charge_Repository( self::resolve_wpdb( $c ) ) );
        $container->alias( Charge_Repository::class, Charge_Repository_Interface::class );

        $container->set(
            Invoice_Repository_Interface::class,
            fn( Simple_Container $c ): Invoice_Repository_Interface => new Invoice_Repository(
                self::resolve_wpdb( $c ),
                $c->has( Domain_Event_Dispatcher_Interface::class ) ? $c->get( Domain_Event_Dispatcher_Interface::class ) : null
            )
        );
        $container->alias( Invoice_Repository::class, Invoice_Repository_Interface::class );

        $container->set(
            User_Repository_Interface::class,
            fn( Simple_Container $c ): User_Repository_Interface => new User_Repository(
                self::resolve_wpdb( $c ),
                $c->get( Clock_Interface::class ),
                fn() => $c->get( League_Repository::class ),
                fn() => $c->get( Club_Repository_Interface::class ),
                fn() => $c->get( Event_Repository_Interface::class ),
                fn() => $c->get( Player_Repository_Interface::class ),
                fn() => $c->get( Team_Repository_Interface::class )
            )
        );
        $container->alias( User_Repository::class, User_Repository_Interface::class );

        $container->set( Message_Repository_Interface::class, fn( Simple_Container $c ): Message_Repository_Interface => new Message_Repository( self::resolve_wpdb( $c ) ) );
        $container->alias( Message_Repository::class, Message_Repository_Interface::class );
    }

    /**
     * Resolves the WordPress database connection injected into repositories.
     *
     * Uses an explicit `wpdb` container definition when present, otherwise the Infrastructure connection boundary.
     *
     * @param Simple_Container $c Container instance.
     *
     * @return wpdb Database connection.
     * @throws Plugin_Exception When no database connection is available.
     */
    public static function resolve_wpdb( Simple_Container $c ): wpdb {
        return $c->has_definition( wpdb::class ) ? $c->get( wpdb::class ) : self::current_wpdb();
    }

    /**
     * Returns the active database connection.
     *
     * @return wpdb
     * @throws Plugin_Exception When no connection is available.
     */
    private static function current_wpdb(): wpdb {
        $connection = Wpdb_Connection::current();
        if ( ! $connection instanceof wpdb ) {
            throw new Plugin_Exception( 'No wpdb database connection is available.' );
        }
        return $connection;
    }

    /**
     * @param Simple_Container $container a Simple_Container instance.
     *
     * @return void
     */
    private function register_services_and_exports( Simple_Container $container ): void {

        $container->set(
            Season_Service::class,
            fn( Simple_Container $c ): Season_Service => new Season_Service(
                $c->get( Season_Repository_Interface::class )
            )
        );

        $container->alias( Season_Service_Interface::class, Season_Service::class );

        $container->set(
            Finance_Service::class,
            fn( Simple_Container $c ): Finance_Service => new Finance_Service(
                $c->get( Charge_Repository_Interface::class ),
                $c->get( Invoice_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Tournament_Repository_Interface::class ),
                $c->get( Competition_Service::class ),
                $c->get( Player_Service::class ),
                $c->get( Payment_Gateway_Interface::class ),
                $c->get( Mailer_Interface::class ),
                $c->get( Option_Service::class ),
                $c->get( Locale_Currency_Interface::class ),
                $c->get( View_Renderer_Interface::class ),
                $c->get( Clock_Interface::class ),
                $c->has( Domain_Event_Dispatcher_Interface::class ) ? $c->get( Domain_Event_Dispatcher_Interface::class ) : null,
                $c->has( Send_Tournament_Payment_Receipt_Email_Handler::class ) ? $c->get( Send_Tournament_Payment_Receipt_Email_Handler::class ) : null
            )
        );
        $container->alias( Locale_Currency_Interface::class, Locale_Adapter::class );
        $container->alias( Invoice_Query_Service_Interface::class, Finance_Service::class );
        $container->alias( Invoice_Command_Service_Interface::class, Finance_Service::class );
        $container->alias( Charge_Service_Interface::class, Finance_Service::class );
        $container->alias( Payment_Service_Interface::class, Finance_Service::class );

        $container->set(
            Cancel_Invoice_Handler::class,
            fn( Simple_Container $c ): Cancel_Invoice_Handler => new Cancel_Invoice_Handler(
                $c->get( Invoice_Repository_Interface::class ),
                $c->get( Payment_Gateway_Interface::class ),
                $c->get( Transaction_Manager_Interface::class ),
                $c->get( Clock_Interface::class ),
                $c->get( Domain_Event_Dispatcher_Interface::class )
            )
        );
        $container->set(
            Set_Invoice_Status_Handler::class,
            fn( Simple_Container $c ): Set_Invoice_Status_Handler => new Set_Invoice_Status_Handler(
                $c->get( Invoice_Repository_Interface::class ),
                $c->get( Cancel_Invoice_Handler::class )
            )
        );
        $container->set(
            Send_Invoice_Cancelled_Email_Handler::class,
            fn( Simple_Container $c ): Send_Invoice_Cancelled_Email_Handler => new Send_Invoice_Cancelled_Email_Handler(
                $c->get( Player_Repository_Interface::class ),
                $c->get( Site_Info_Interface::class ),
                $c->get( Tournament_Notification_Mailer_Interface::class )
            )
        );
        $container->set(
            Invoice_Cancelled_Listener::class,
            fn( Simple_Container $c ): Invoice_Cancelled_Listener => new Invoice_Cancelled_Listener(
                $c->get( Event_Dispatcher_Interface::class ),
                $c->get( Send_Invoice_Cancelled_Email_Handler::class )
            )
        );

        $container->set(
            Invoice_Issued_Listener::class,
            fn( Simple_Container $c ): Invoice_Issued_Listener => new Invoice_Issued_Listener( $c->get( Event_Dispatcher_Interface::class ) )
        );

        if ( $container->has( Domain_Event_Dispatcher_Interface::class ) ) {
            /** @var Domain_Event_Dispatcher_Interface $dispatcher */
            $dispatcher = $container->get( Domain_Event_Dispatcher_Interface::class );
            $dispatcher->subscribe(
                Invoice_Issued_Event::class,
                function ( Invoice_Issued_Event $event ) use ( $container ): void {
                    /** @var Invoice_Issued_Listener $listener */
                    $listener = $container->get( Invoice_Issued_Listener::class );
                    $listener( $event );
                }
            );
            $dispatcher->subscribe(
                Invoice_Cancelled_Event::class,
                function ( Invoice_Cancelled_Event $event ) use ( $container ): void {
                    /** @var Invoice_Cancelled_Listener $listener */
                    $listener = $container->get( Invoice_Cancelled_Listener::class );
                    $listener( $event );
                }
            );
        }

        $container->set(
            Competition_Config_Validator_Factory_Interface::class,
            fn( Simple_Container $c ): Competition_Config_Validator_Factory_Interface => new Competition_Config_Validator_Factory(
                $c->get( Competition_Lookup_Interface::class )
            )
        );
        $container->alias( Competition_Config_Validator_Factory::class, Competition_Config_Validator_Factory_Interface::class );

        $container->set(
            Update_Payment_Handler::class,
            fn( Simple_Container $c ): Update_Payment_Handler => new Update_Payment_Handler(
                $c->get( Payment_Service_Interface::class )
            )
        );

        $container->set(
            Notification_Service::class,
            fn( Simple_Container $c ): Notification_Service => new Notification_Service(
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Settings_Service::class ),
                $c->get( Notification_Presenter_Interface::class ),
                $c->get( View_Renderer_Interface::class ),
                $c->get( Mailer_Interface::class ),
                $c->get( Option_Service::class ),
                $c->get( Get_Notification_Fixture_Data_Handler::class ),
                $c->get( Event_Query_Service::class ),
                fn() => $c->get( League_Query_Service::class )
            )
        );

        $container->set(
            Data_Exporter_Interface::class,
            fn( Simple_Container $c ): Data_Exporter_Interface => new Export_Service(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Result_Reporting_Service::class ),
                $c->get( Fixture_Detail_Service::class ),
                $c->get( Club_Repository_Interface::class )
            )
        );
        $container->alias( Export_Service::class, Data_Exporter_Interface::class );

        $container->set(
            Rest_Controller_Adapter::class,
            fn( Simple_Container $c ): Rest_Controller_Adapter => new Rest_Controller_Adapter(
                $c->get( Http_Request_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Competition_Service::class )
            )
        );

        $container->set(
            Export_Delivery_Adapter::class,
            fn( Simple_Container $c ): Export_Delivery_Adapter => new Export_Delivery_Adapter(
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Serialized_Data_Migration_Service::class,
            fn( Simple_Container $c ): Serialized_Data_Migration_Service => new Serialized_Data_Migration_Service(
                self::resolve_wpdb( $c )
            )
        );
    }

    /**
     * Ordered database migrations.
     *
     * @param Simple_Container $c Container.
     *
     * @return array
     */
    private static function build_migrations( Simple_Container $c ): array {
        $db = new Checked_Database( self::resolve_wpdb( $c ) );
        return array(
            new Migration_10_0_0( $db ),
            new Migration_10_0_1( $db ),
            new Migration_10_0_2( $db ),
            new Migration_10_0_3( $db ),
            new Migration_10_0_4( $db ),
            new Migration_10_0_5( $db ),
            new Migration_10_0_6( $db ),
            new Migration_10_0_7( $db ),
            new Migration_10_0_8( $db ),
            new Migration_10_0_9( $db ),
            new Migration_10_0_10( $db ),
            new Migration_10_0_11( $db ),
            new Migration_10_0_12( $db ),
            new Migration_10_0_13( $db ),
            new Migration_10_0_14( $db ),
            new Migration_10_0_15( $db ),
            new Migration_10_0_16( $db ),
            new Migration_10_0_17( $db ),
            new Migration_10_0_18( $db ),
            new Migration_10_0_19( $db ),
            new Migration_10_0_20( $db ),
            new Migration_10_0_21( $db ),
            new Migration_10_0_22( $db ),
            new Migration_10_0_23( $db ),
            new Migration_10_0_24( $db ),
            new Migration_10_0_25( $db, static fn(): Club_Role_Service_Interface => $c->get( Club_Role_Service_Interface::class ) ),
            new Migration_10_0_26( $db ),
        );
    }

    /**
     * @param Simple_Container $container a Simple_Container instance.
     *
     * @return void
     */
    private function register_ajax_controllers( Simple_Container $container ): void {
        $container->set(
            Account_Ajax_Adapter::class,
            fn( Simple_Container $c ): Account_Ajax_Adapter => new Account_Ajax_Adapter(
                $c->get( Security_Service_Interface::class ),
                $c->get( Json_Response_Factory::class ),
                $c->get( Message_Repository_Interface::class ),
                $c->get( User_Repository_Interface::class ),
                $c->get( Clock_Interface::class ),
                $c->get( Option_Service::class )
            )
        );

        $container->set( Account_Ajax_Controller::class, fn( Simple_Container $c ): Account_Ajax_Controller => new Account_Ajax_Controller( $c->get( Account_Ajax_Adapter::class ), $c->get( Http_Request_Interface::class ) ) );

        $container->set(
            Set_Purchase_Order_Handler::class,
            fn( Simple_Container $c ): Set_Purchase_Order_Handler => new Set_Purchase_Order_Handler(
                $c->get( Invoice_Command_Service_Interface::class )
            )
        );

        $container->set(
            Finance_Ajax_Adapter::class,
            fn( Simple_Container $c ): Finance_Ajax_Adapter => new Finance_Ajax_Adapter(
                security_service: $c->get( Security_Service_Interface::class ),
                response_factory: $c->get( Json_Response_Factory::class ),
                set_purchase_order_handler: $c->get( Set_Purchase_Order_Handler::class ),
                get_purchase_order_handler: $c->get( Get_Purchase_Order_Handler::class ),
                view_presenter: $c->get( Shortcode_View_Presenter_Interface::class )
            )
        );

        $container->set( Finance_Ajax_Controller::class, fn( Simple_Container $c ): Finance_Ajax_Controller => new Finance_Ajax_Controller( $c->get( Finance_Ajax_Adapter::class ), $c->get( Http_Request_Interface::class ) ) );
    }

    /**
     * @param Simple_Container $container a Simple_Container instance.
     *
     * @return void
     */
    private function register_shortcodes_and_handlers( Simple_Container $container ): void {
        $container->set(
            Email_Shortcode_Adapter::class,
            fn( Simple_Container $c ): Email_Shortcode_Adapter => new Email_Shortcode_Adapter(
                fixture_repository: $c->get( Fixture_Repository_Interface::class ),
                presenter: $c->get( Email_Shortcode_Presenter_Interface::class ),
                template_renderer: $c->get( Template_Renderer_Interface::class ),
                event_query_service: $c->get( Event_Query_Service::class ),
                league_query_service: $c->get( League_Query_Service::class ),
                team_repository: $c->get( Team_Repository_Interface::class ),
                league_repository: $c->get( League_Repository_Interface::class ),
                event_repository: $c->get( Event_Repository_Interface::class ),
                competition_repository: $c->get( Competition_Repository_Interface::class ),
                fixture_row_handler: $c->get( Get_Fixture_Presentation_Row_Handler::class ),
                tournament_lookup: $c->get( Tournament_Lookup_Interface::class )
            )
        );

        $container->set( Get_Login_Form_Handler::class, fn( Simple_Container $c ): Get_Login_Form_Handler => new Get_Login_Form_Handler( $c->get( Option_Gateway_Interface::class ), $c->get( Settings_Service_Interface::class ), $c->get( Redirect_Gateway_Interface::class ), $c->get( Site_Info_Interface::class ) ) );

        $container->set( Get_Password_Lost_Form_Handler::class, fn(): Get_Password_Lost_Form_Handler => new Get_Password_Lost_Form_Handler() );

        $container->set( Get_Password_Reset_Form_Handler::class, fn(): Get_Password_Reset_Form_Handler => new Get_Password_Reset_Form_Handler() );

        $container->set( Get_Member_Account_Form_Handler::class, fn( Simple_Container $c ): Get_Member_Account_Form_Handler => new Get_Member_Account_Form_Handler( $c->get( User_Repository_Interface::class ) ) );

        $container->set(
            Login_Shortcode_Adapter::class,
            fn( Simple_Container $c ): Login_Shortcode_Adapter => new Login_Shortcode_Adapter(
                view_presenter: $c->get( Shortcode_View_Presenter_Interface::class ),
                login_form_handler: $c->get( Get_Login_Form_Handler::class ),
                password_lost_form_handler: $c->get( Get_Password_Lost_Form_Handler::class ),
                password_reset_form_handler: $c->get( Get_Password_Reset_Form_Handler::class ),
                member_account_form_handler: $c->get( Get_Member_Account_Form_Handler::class ),
                request: $c->get( Http_Request_Interface::class ),
                security_service: $c->get( Security_Service_Interface::class ),
                query_vars: $c->get( Query_Vars_Interface::class )
            )
        );

        $container->set( Get_Messages_Handler::class, fn( Simple_Container $c ): Get_Messages_Handler => new Get_Messages_Handler( $c->get( User_Repository_Interface::class ), $c->get( Message_Repository_Interface::class ) ) );

        $container->set( Get_Message_Handler::class, fn( Simple_Container $c ): Get_Message_Handler => new Get_Message_Handler( $c->get( Message_Repository_Interface::class ) ) );

        $container->set(
            Message_Shortcode_Adapter::class,
            fn( Simple_Container $c ): Message_Shortcode_Adapter => new Message_Shortcode_Adapter(
                view_presenter: $c->get( Shortcode_View_Presenter_Interface::class ),
                messages_handler: $c->get( Get_Messages_Handler::class ),
                message_handler: $c->get( Get_Message_Handler::class ),
                message_presenter: $c->get( Message_Presenter_Interface::class ),
                request: $c->get( Http_Request_Interface::class ),
                security_service: $c->get( Security_Service_Interface::class ),
                query_vars: $c->get( Query_Vars_Interface::class )
            )
        );

        $container->set(
            Get_Favourites_Handler::class,
            fn( Simple_Container $c ): Get_Favourites_Handler => new Get_Favourites_Handler(
                $c->get( User_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class )
            )
        );

        $container->set(
            Get_Invoice_Handler::class,
            fn( Simple_Container $c ): Get_Invoice_Handler => new Get_Invoice_Handler(
                $c->get( Invoice_Query_Service_Interface::class ),
                $c->get( Settings_Service_Interface::class ),
                $c->get( Option_Gateway_Interface::class ),
                $c->get( Current_User_Interface::class ),
                $c->get( Redirect_Gateway_Interface::class ),
                $c->get( Site_Info_Interface::class )
            )
        );

        $container->set(
            Get_Purchase_Order_Handler::class,
            fn( Simple_Container $c ): Get_Purchase_Order_Handler => new Get_Purchase_Order_Handler(
                $c->get( Invoice_Query_Service_Interface::class )
            )
        );

        $container->set(
            Get_Memberships_Handler::class,
            fn( Simple_Container $c ): Get_Memberships_Handler => new Get_Memberships_Handler(
                $c->get( Player_Reader_Interface::class ),
                $c->get( Registration_Service_Interface::class )
            )
        );

        $container->set( Get_Alert_Handler::class, fn(): Get_Alert_Handler => new Get_Alert_Handler() );

        $container->set(
            General_Shortcode_Adapter::class,
            fn( Simple_Container $c ): General_Shortcode_Adapter => new General_Shortcode_Adapter(
                view_presenter: $c->get( Shortcode_View_Presenter_Interface::class ),
                players_handler: $c->get( Get_Players_Handler::class ),
                player_handler: $c->get( Get_Player_Handler::class ),
                favourites_handler: $c->get( Get_Favourites_Handler::class ),
                invoice_handler: $c->get( Get_Invoice_Handler::class ),
                purchase_order_handler: $c->get( Get_Purchase_Order_Handler::class ),
                memberships_handler: $c->get( Get_Memberships_Handler::class ),
                player_search_handler: $c->get( Get_Player_Search_Handler::class ),
                team_order_handler: $c->get( Get_Team_Order_Handler::class ),
                alert_handler: $c->get( Get_Alert_Handler::class ),
                player_presenter: $c->get( Player_Presenter_Interface::class ),
                invoice_presenter: $c->get( Invoice_Presenter_Interface::class ),
                request: $c->get( Http_Request_Interface::class ),
                template_renderer: $c->get( Template_Renderer_Interface::class ),
                security_service: $c->get( Security_Service_Interface::class ),
                query_vars: $c->get( Query_Vars_Interface::class )
            )
        );
    }
}
