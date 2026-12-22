<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Container\Providers;

use Racketmanager\Application\Competition\Queries\Resolve_Valid_Target_Season;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Application\Ports\Invoice_Command_Service_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Competition\Ports\Admin_Notification_Sender_Interface;
use Racketmanager\Infrastructure\Wordpress\Notifications\Legacy_Admin_Notification_Sender;
use Racketmanager\Application\Competition\Ports\Competition_Season_Command_Interface;
use Racketmanager\Application\Competition\Ports\Event_Primary_League_Interface;
use Racketmanager\Application\Player\Ports\Player_Rating_Scheduler_Interface;
use Racketmanager\Application\Competition\Ports\Competition_League_Setup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Config_Interface;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Application\Admin\Commands\Club_Handler;
use Racketmanager\Application\Admin\Commands\Club_Player_Handler;
use Racketmanager\Application\Admin\Commands\Club_Role_Handler;
use Racketmanager\Application\Admin\Commands\Club_Team_Handler;
use Racketmanager\Application\Admin\Commands\Competition_Handler;
use Racketmanager\Application\Admin\Commands\Competition_Season_Handler;
use Racketmanager\Application\Admin\Commands\League_Constitution_Handler;
use Racketmanager\Application\Admin\Commands\League_Match_Handler;
use Racketmanager\Application\Admin\Commands\League_Setup_Handler;
use Racketmanager\Application\Admin\Commands\League_Team_Handler;
use Racketmanager\Application\Admin\Commands\Results_Checker_Handler;
use Racketmanager\Application\Admin\Ports\Club_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Club_Player_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Club_Role_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Club_Team_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Competition_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Competition_Season_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Cup_Plan_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Cup_Setup_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Draw_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Event_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Event_Setup_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Finance_Charge_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Finance_Invoice_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Constitution_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Contact_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Event_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Match_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Schedule_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Setup_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Team_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Player_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Player_Error_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Player_Request_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Season_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Season_Delete_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Contact_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Information_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Overview_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface;
use Racketmanager\Application\Admin\Ports\Draw_Action_Handler_Interface;
use Racketmanager\Application\Admin\Ports\Flash_Message_Store_Interface;
use Racketmanager\Application\Admin\Ports\Import_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Index_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Options_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Results_Checker_Action_Dispatcher_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Command_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Role_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Validator_Factory_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Commands\Submit_Cup_Entry_Handler;
use Racketmanager\Application\Competition\Commands\Submit_League_Entry_Handler;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Application\Finance\Commands\Action_Invoice_Handler;
use Racketmanager\Application\Finance\Commands\Set_Invoice_Status_Handler;
use Racketmanager\Application\Finance\Commands\Generate_Charge_Invoices_Handler;
use Racketmanager\Application\Fixture\Ports\Fixture_Maintenance_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Manager_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Results_Checker_Manager_Interface;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Schedule_Service_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\League\Ports\Promotion_Relegation_Service_Interface;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Application\Player\Commands\Create_Player_Handler;
use Racketmanager\Application\Player\Commands\Update_Player_Handler;
use Racketmanager\Services\Player_Service;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Player\Queries\Get_Player_Details_Handler;
use Racketmanager\Application\Player\Queries\Search_Players_Handler;
use Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface;
use Racketmanager\Application\Ports\Logger_Interface;
use Racketmanager\Application\Ports\Scheduler_Interface;
use Racketmanager\Application\Ports\Transaction_Manager_Interface;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Application\Tournament\Commands\Generate_Tournament_Bracket_Handler;
use Racketmanager\Services\Container\Exceptions\Interface_Exception;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Flash_Error_Mapper;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Infrastructure\Wordpress\Admin\Wp_Admin_Redirector;
use Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Portal\Portal_Auth_Guard;
use Racketmanager\Infrastructure\Wordpress\Portal\Portal_Page_Router;
use Racketmanager\Infrastructure\Wordpress\Portal\Portal_Screen_Presenter;
use Racketmanager\Infrastructure\Wordpress\Portal\Portal_Section_Registry;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Shortcode_View_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Racketmanager\Services\Admin\Championship\Draw_Action_Dispatcher;
use Racketmanager\Services\Admin\Championship_Admin_Service;
use Racketmanager\Services\Admin\Club\Club_Action_Dispatcher;
use Racketmanager\Services\Admin\Club\Club_Player_Action_Dispatcher;
use Racketmanager\Services\Admin\Club\Club_Role_Action_Dispatcher;
use Racketmanager\Services\Admin\Club\Club_Team_Action_Dispatcher;
use Racketmanager\Services\Admin\Competition\Competition_Action_Dispatcher;
use Racketmanager\Services\Admin\Competition\Competition_Season_Action_Dispatcher;
use Racketmanager\Services\Admin\Cup\Cup_Plan_Action_Dispatcher;
use Racketmanager\Services\Admin\Cup\Cup_Setup_Action_Dispatcher;
use Racketmanager\Services\Admin\Event\Event_Action_Dispatcher;
use Racketmanager\Services\Admin\Finance\Finance_Charge_Action_Dispatcher;
use Racketmanager\Services\Admin\Finance\Finance_Invoice_Action_Dispatcher;
use Racketmanager\Services\Admin\Import\Import_Action_Dispatcher;
use Racketmanager\Services\Admin\Index\Index_Action_Dispatcher;
use Racketmanager\Services\Admin\League\Event_Setup_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Constitution_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Contact_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Event_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Match_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Schedule_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Schedule_Service;
use Racketmanager\Services\Admin\League\League_Setup_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Team_Action_Dispatcher;
use Racketmanager\Services\Admin\League\Season_Delete_Action_Dispatcher;
use Racketmanager\Services\Admin\Options\Options_Action_Dispatcher;
use Racketmanager\Services\Admin\Overview\Tournament_Overview_Action_Dispatcher;
use Racketmanager\Services\Admin\Player\Player_Action_Dispatcher;
use Racketmanager\Services\Admin\Player\Player_Error_Action_Dispatcher;
use Racketmanager\Services\Admin\Player\Player_Request_Action_Dispatcher;
use Racketmanager\Services\Admin\Result\Results_Checker_Action_Dispatcher;
use Racketmanager\Services\Admin\Season\Season_Action_Dispatcher;
use Racketmanager\Services\Admin\Security\Wp_Action_Guard;
use Racketmanager\Services\Admin\Tournament\Tournament_Action_Dispatcher;
use Racketmanager\Services\Admin\Tournament\Tournament_Contact_Action_Dispatcher;
use Racketmanager\Application\Tournament\Ports\Tournament_Fixtures_Admin_Service_Interface;
use Racketmanager\Application\League\Ports\League_Team_Admin_Service_Interface;
use Racketmanager\Services\Admin\League_Team_Admin_Service;
use Racketmanager\Services\Admin\Tournament\Tournament_Fixtures_Admin_Service;
use Racketmanager\Services\Admin\Tournament\Tournament_Information_Action_Dispatcher;
use Racketmanager\Services\Championship_Manager;
use Racketmanager\Services\Competition\Competition_Notification_Service;
use Racketmanager\Services\Competition\Competition_Schedule_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Notification\Notification_Service;
use Racketmanager\Services\Season_Service;

/**
 * Service provider for Administration, Controllers, and Action Dispatchers.
 */
final readonly class Admin_Service_Provider implements Service_Provider_Interface {
    /**
     * Registers admin-related services, guards, handlers, and action dispatchers in the service container.
     *
     * @param Simple_Container $container Container used to define services and aliases.
     *
     * @return void
     */
    public function register( Simple_Container $container ): void {
        $this->register_infrastructure_and_guards( $container );
        $this->register_tournament_and_cup_dispatchers( $container );
        $this->register_league_services_and_dispatchers( $container );
        $this->register_club_dispatchers( $container );
        $this->register_competition_and_finance_dispatchers( $container );
        $this->register_player_and_general_dispatchers( $container );
        $this->register_ajax_controllers( $container );
    }

    /**
     * Registers message services, redirectors, presentation and portal routing infrastructure, and action guards.
     *
     * @param Simple_Container $container Container used to define services and aliases.
     *
     * @return void
     */
    private function register_infrastructure_and_guards( Simple_Container $container ): void {
        // Message & Redirector infrastructure.
        $container->set(
            Admin_Message_Service::class,
            fn( Simple_Container $c ) => new Admin_Message_Service(
                $c->get( Flash_Message_Store_Interface::class )
            )
        );
        $container->alias( \Racketmanager\Application\Admin\Ports\Admin_Message_Service_Interface::class, Admin_Message_Service::class );

        $container->set( Admin_Redirector_Interface::class, fn() => new Wp_Admin_Redirector() );
        $container->alias( Wp_Admin_Redirector::class, Admin_Redirector_Interface::class );

        $container->set(
            Admin_Action_Adapter::class,
            fn( Simple_Container $c ) => new Admin_Action_Adapter(
                $c->get( Admin_Message_Service::class ),
                $c->get( Admin_Redirector_Interface::class ),
                $c->get( Http_Request_Interface::class ),
                new Admin_Flash_Error_Mapper()
            )
        );

        $container->set(
            Admin_Screen_Presenter::class,
            fn( Simple_Container $c ) => new Admin_Screen_Presenter(
                $c->get( View_Renderer_Interface::class ),
                $c->get( Admin_Message_Service::class )
            )
        );

        // Management portal routing and presentation infrastructure.
        $container->set( Manage_Route_Mapper::class, fn(): Manage_Route_Mapper => new Manage_Route_Mapper() );

        $container->set(
            Manage_Url_Resolver_Interface::class,
            fn( Simple_Container $c ): Manage_Url_Resolver_Interface => new Manage_Url_Resolver(
                $c->get( Manage_Route_Mapper::class ),
                $c->has( Query_Vars_Interface::class ) ? $c->get( Query_Vars_Interface::class ) : null
            )
        );
        $container->alias( Manage_Url_Resolver::class, Manage_Url_Resolver_Interface::class );

        $container->set( Portal_Section_Registry::class, fn(): Portal_Section_Registry => new Portal_Section_Registry() );

        $container->set( Portal_Auth_Guard::class, fn(): Portal_Auth_Guard => new Portal_Auth_Guard() );

        $container->set(
            Portal_Screen_Presenter::class,
            fn( Simple_Container $c ): Portal_Screen_Presenter => new Portal_Screen_Presenter(
                $c->get( View_Renderer_Interface::class ),
                $c->get( Admin_Message_Service::class ),
                $c->get( Portal_Section_Registry::class ),
                $c->get( Manage_Url_Resolver_Interface::class ),
                $c->get( Portal_Auth_Guard::class )
            )
        );

        $container->set(
            Portal_Page_Router::class,
            fn( Simple_Container $c ): Portal_Page_Router => new Portal_Page_Router(
                $c,
                $c->get( Portal_Section_Registry::class ),
                $c->get( Manage_Route_Mapper::class ),
                $c->get( Manage_Url_Resolver_Interface::class ),
                $c->get( Portal_Auth_Guard::class ),
                $c->get( Portal_Screen_Presenter::class ),
                $c->has( Query_Vars_Interface::class ) ? $c->get( Query_Vars_Interface::class ) : null,
                $c->get( Http_Request_Interface::class )
            )
        );

        // Guards & Handlers.
        $container->set( Wp_Action_Guard::class, fn() => new Wp_Action_Guard() );

        $container->set(
            Action_Guard_Interface::class,
            concrete: function ( Simple_Container $c ) {
                $guard = $c->get( Wp_Action_Guard::class );
                if ( ! ( $guard instanceof Action_Guard_Interface ) ) {
                    throw new Interface_Exception( esc_html__( 'Action guard must implement Action_Guard_Interface', 'racketmanager' ) );
                }

                return $guard;
            }
        );
    }

    /**
     * Registers championship services, draw action handlers/dispatchers, tournament services, and cup dispatchers.
     *
     * @param Simple_Container $container Container used to define services and aliases.
     *
     * @return void
     */
    private function register_tournament_and_cup_dispatchers( Simple_Container $container ): void {
        $container->set(
            Championship_Admin_Service::class,
            fn( Simple_Container $c ) => new Championship_Admin_Service(
                $c->get( League_Service_Interface::class ),
                $c->get( Fixture_Service_Interface::class ),
                $c->get( Tournament_Service::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Championship_Manager::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Query_Service::class )
            )
        );

        $container->set(
            Draw_Action_Handler_Interface::class,
            function ( Simple_Container $c ) {
                $handler = $c->get( Championship_Admin_Service::class );
                if ( ! ( $handler instanceof Draw_Action_Handler_Interface ) ) {
                    throw new Interface_Exception( esc_html__( 'Draw action handler must implement Draw_Action_Handler_Interface', 'racketmanager' ) );
                }

                return $handler;
            }
        );

        $container->set(
            Draw_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Draw_Action_Dispatcher(
                $c->get( Draw_Action_Handler_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Generate_Tournament_Bracket_Handler::class )
            )
        );

        $container->alias( League_Team_Admin_Service_Interface::class, League_Team_Admin_Service::class );

        $container->set(
            League_Team_Admin_Service::class,
            fn( Simple_Container $c ) => new League_Team_Admin_Service(
                $c->get( League_Service_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Team_Repository_Interface::class )
            )
        );

        $container->alias( Tournament_Fixtures_Admin_Service_Interface::class, Tournament_Fixtures_Admin_Service::class );

        $container->set(
            Tournament_Fixtures_Admin_Service::class,
            fn( Simple_Container $c ) => new Tournament_Fixtures_Admin_Service(
                $c->get( Tournament_Service::class ),
                $c->get( Fixture_Service_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( League_Query_Service::class )
            )
        );

        $container->set(
            Tournament_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Tournament_Action_Dispatcher(
                $c->get( Tournament_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Tournament_Overview_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Tournament_Overview_Action_Dispatcher(
                $c->get( Championship_Admin_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Tournament_Contact_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Tournament_Contact_Action_Dispatcher(
                $c->get( Tournament_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Tournament_Information_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Tournament_Information_Action_Dispatcher(
                $c->get( Tournament_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Cup_Setup_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Cup_Setup_Action_Dispatcher(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Generate_Tournament_Bracket_Handler::class )
            )
        );

        $container->set(
            Cup_Plan_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Cup_Plan_Action_Dispatcher(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
    }

    /**
     * Registers league services, handlers, and league action dispatchers.
     *
     * @param Simple_Container $container Container used to define services and aliases.
     *
     * @return void
     */
    private function register_league_services_and_dispatchers( Simple_Container $container ): void {
        $container->set(
            League_Schedule_Service::class,
            fn( Simple_Container $c ) => new League_Schedule_Service(
                $c->get( Fixture_Maintenance_Service_Interface::class ),
                $c->get( Competition_Schedule_Service::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Event_Query_Service::class ),
                $c->get( League_Query_Service::class )
            )
        );
        $container->set(
            Admin_Notification_Sender_Interface::class,
            fn( Simple_Container $c ) => new Legacy_Admin_Notification_Sender(
                $c->get( Notification_Service::class ),
                $c->get( Competition_Notification_Service::class )
            )
        );

        $container->set(
            League_Contact_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new League_Contact_Action_Dispatcher(
                $c->get( League_Service_Interface::class ),
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Admin_Notification_Sender_Interface::class )
            )
        );

        $container->set(
            League_Setup_Handler::class,
            fn( Simple_Container $c ) => new League_Setup_Handler(
                $c->get( Competition_League_Setup_Interface::class ),
                $c->get( Event_Repository_Interface::class )
            )
        );

        $container->set(
            League_Setup_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new League_Setup_Action_Dispatcher(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                commands: $c->get( League_Setup_Handler::class )
            )
        );

        $container->set(
            Event_Setup_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Event_Setup_Action_Dispatcher(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Event_Repository_Interface::class )
            )
        );

        $container->set(
            Season_Delete_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Season_Delete_Action_Dispatcher(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            League_Team_Handler::class,
            fn( Simple_Container $c ) => new League_Team_Handler(
                $c->get( League_Service_Interface::class ),
                $c->get( Standings_Service_Interface::class ),
                $c->get( Team_Repository_Interface::class )
            )
        );

        $container->set(
            League_Team_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new League_Team_Action_Dispatcher(
                $c->get( League_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Standings_Service_Interface::class ),
                commands: $c->get( League_Team_Handler::class )
            )
        );

        $container->set(
            League_Match_Handler::class,
            fn( Simple_Container $c ) => new League_Match_Handler(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Fixture_Maintenance_Service_Interface::class ),
                $c->get( Fixture_Result_Manager_Interface::class ),
                $c->get( Fixture_Service_Interface::class ),
                $c->get( League_Match_Query_Interface::class )
            )
        );

        $container->set(
            League_Match_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new League_Match_Action_Dispatcher(
                action_guard: $c->get( Action_Guard_Interface::class ),
                commands: $c->get( League_Match_Handler::class ),
                league_repository: $c->get( League_Repository_Interface::class )
            )
        );

        $container->set(
            League_Constitution_Handler::class,
            fn( Simple_Container $c ) => new League_Constitution_Handler(
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( League_Schedule_Service_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Promotion_Relegation_Service_Interface::class )
            )
        );

        $container->set(
            League_Constitution_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new League_Constitution_Action_Dispatcher(
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( League_Schedule_Service_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Promotion_Relegation_Service_Interface::class ),
                commands: $c->get( League_Constitution_Handler::class )
            )
        );

        $container->set(
            League_Event_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new League_Event_Action_Dispatcher(
                $c->get( League_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Query_Service::class )
            )
        );

        $container->set(
            League_Schedule_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new League_Schedule_Action_Dispatcher(
                $c->get( League_Schedule_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
    }

    /**
     * Registers club handlers and club action dispatchers.
     *
     * @param Simple_Container $container Container used to define services and aliases.
     *
     * @return void
     */
    private function register_club_dispatchers( Simple_Container $container ): void {
        $container->set(
            Club_Handler::class,
            fn( Simple_Container $c ) => new Club_Handler(
                $c->get( Club_Command_Service_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Player_Rating_Scheduler_Interface::class ),
                $c->get( Club_Validator_Factory_Interface::class )
            )
        );

        $container->set(
            Club_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Club_Action_Dispatcher(
                $c->get( Action_Guard_Interface::class ),
                commands: $c->get( Club_Handler::class )
            )
        );

        $container->set(
            Club_Player_Handler::class,
            fn( Simple_Container $c ) => new Club_Player_Handler(
                $c->get( Registration_Service_Interface::class ),
                $c->get( Player_Rating_Scheduler_Interface::class )
            )
        );

        $container->set(
            Club_Player_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Club_Player_Action_Dispatcher(
                $c->get( Registration_Service_Interface::class ),
                $c->get( Player_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                commands: $c->get( Club_Player_Handler::class )
            )
        );

        $container->set(
            Club_Team_Handler::class,
            fn( Simple_Container $c ) => new Club_Team_Handler(
                $c->get( Club_Command_Service_Interface::class ),
                $c->get( Team_Service_Interface::class )
            )
        );

        $container->set(
            Club_Team_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Club_Team_Action_Dispatcher(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                commands: $c->get( Club_Team_Handler::class )
            )
        );

        $container->set(
            Club_Role_Handler::class,
            fn( Simple_Container $c ) => new Club_Role_Handler(
                $c->get( Club_Role_Service_Interface::class )
            )
        );

        $container->set(
            Club_Role_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Club_Role_Action_Dispatcher(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                commands: $c->get( Club_Role_Handler::class )
            )
        );
    }

    /**
     * Registers competition, season, and finance handlers and action dispatchers.
     *
     * @param Simple_Container $container Container used to define services and aliases.
     *
     * @return void
     */
    private function register_competition_and_finance_dispatchers( Simple_Container $container ): void {
        $container->set(
            Season_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Season_Action_Dispatcher(
                $c->get( Season_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Competition_Handler::class,
            fn( Simple_Container $c ) => new Competition_Handler(
                $c->get( Competition_Event_Removal_Interface::class ),
                $c->get( Competition_Config_Interface::class ),
                $c->get( Event_Repository_Interface::class )
            )
        );

        $container->set(
            Competition_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Competition_Action_Dispatcher(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                commands: $c->get( Competition_Handler::class )
            )
        );

        $container->set( Scheduler_Interface::class, fn(): Scheduler_Interface => new Wp_Scheduler() );

        $container->set(
            Competition_Season_Handler::class,
            fn( Simple_Container $c ) => new Competition_Season_Handler(
                $c->get( Competition_Season_Command_Interface::class ),
                $c->get( Charge_Service_Interface::class ),
                $c->get( Competition_Season_Service_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Competition_Config_Validator_Factory_Interface::class ),
                $c->get( Scheduler_Interface::class ),
                $c->get( Logger_Interface::class ),
                $c->get( Transaction_Manager_Interface::class )
            )
        );

        $container->set(
            Competition_Season_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Competition_Season_Action_Dispatcher(
                $c->get( Competition_Service::class ),
                $c->get( Finance_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Competition_Season_Service_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                commands: $c->get( Competition_Season_Handler::class )
            )
        );

        $container->set(
            Event_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Event_Action_Dispatcher(
                $c->get( Competition_Service::class ),
                $c->get( Competition_Season_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Event_Primary_League_Interface::class )
            )
        );

        $container->set(
            Generate_Charge_Invoices_Handler::class,
            fn( Simple_Container $c ) => new Generate_Charge_Invoices_Handler(
                $c->get( Invoice_Command_Service_Interface::class )
            )
        );

        $container->set(
            Action_Invoice_Handler::class,
            fn( Simple_Container $c ) => new Action_Invoice_Handler(
                $c->get( Invoice_Command_Service_Interface::class )
            )
        );

        $container->set(
            Finance_Charge_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Finance_Charge_Action_Dispatcher(
                $c->get( Finance_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Generate_Charge_Invoices_Handler::class )
            )
        );

        $container->set(
            Finance_Invoice_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Finance_Invoice_Action_Dispatcher(
                $c->get( Finance_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Action_Invoice_Handler::class ),
                $c->get( Set_Invoice_Status_Handler::class )
            )
        );
    }

    /**
     * Registers player action dispatchers, results checker, and general admin action dispatchers.
     *
     * @param Simple_Container $container Container used to define services and aliases.
     *
     * @return void
     */
    private function register_player_and_general_dispatchers( Simple_Container $container ): void {
        $container->set(
            Player_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Player_Action_Dispatcher(
                $c->get( Player_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                update_player_handler: $c->get( Update_Player_Handler::class ),
                create_player_handler: $c->get( Create_Player_Handler::class )
            )
        );

        $container->set(
            Player_Error_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Player_Error_Action_Dispatcher(
                $c->get( Player_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Player_Request_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Player_Request_Action_Dispatcher(
                $c->get( Registration_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Results_Checker_Handler::class,
            fn( Simple_Container $c ) => new Results_Checker_Handler(
                $c->get( Results_Checker_Manager_Interface::class ),
                $c->get( Results_Checker_Repository_Interface::class )
            )
        );

        $container->set(
            Results_Checker_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Results_Checker_Action_Dispatcher(
                $c->get( Results_Checker_Manager_Interface::class ),
                $c->get( Results_Checker_Repository_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                commands: $c->get( Results_Checker_Handler::class )
            )
        );
        $container->alias( Results_Checker_Action_Dispatcher_Interface::class, Results_Checker_Action_Dispatcher::class );

        $container->set(
            Index_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Index_Action_Dispatcher(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( Index_Action_Dispatcher_Interface::class, Index_Action_Dispatcher::class );

        $container->set(
            Import_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Import_Action_Dispatcher(
                $c->get( Action_Guard_Interface::class ),
                $c->get( Fixture_Service_Interface::class ),
                $c->get( Player_Service::class ),
                $c->get( Registration_Service_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Standings_Service_Interface::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( League_Repository_Interface::class )
            )
        );
        $container->alias( Import_Action_Dispatcher_Interface::class, Import_Action_Dispatcher::class );

        $container->set(
            Options_Action_Dispatcher::class,
            fn( Simple_Container $c ) => new Options_Action_Dispatcher(
                $c->get( Action_Guard_Interface::class ),
                $c->get( Option_Service::class )
            )
        );
        $container->alias( Options_Action_Dispatcher_Interface::class, Options_Action_Dispatcher::class );
    }

    /**
     * Registers admin and frontend AJAX controllers and adapters.
     *
     * @param Simple_Container $container Container used to define services and aliases.
     *
     * @return void
     */
    private function register_ajax_controllers( Simple_Container $container ): void {
        $container->set(
            Admin_Ajax_Adapter::class,
            fn( Simple_Container $c ) => new Admin_Ajax_Adapter(
                $c->get( Security_Service_Interface::class ),
                $c->get( Json_Response_Factory_Interface::class ),
                $c->get( Competition_Service::class ),
                $c->get( Competition_Entry_Service_Interface::class ),
                $c->get( Admin_Notification_Sender_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Settings_Service_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Standings_Service_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class )
            )
        );
        $container->set( Admin_Ajax_Controller::class, fn( Simple_Container $c ) => new Admin_Ajax_Controller( $c->get( Admin_Ajax_Adapter::class ), $c->get( Http_Request_Interface::class ) ) );

        $container->set(
            Frontend_Ajax_Adapter::class,
            fn( Simple_Container $c ) => new Frontend_Ajax_Adapter(
                $c->get( Security_Service_Interface::class ),
                $c->get( Json_Response_Factory_Interface::class ),
                $c->get( Competition_Service::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Registration_Service_Interface::class ),
                $c->get( Tournament_Service::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                search_players_handler: $c->get( Search_Players_Handler::class ),
                get_player_details_handler: $c->get( Get_Player_Details_Handler::class ),
                submit_cup_entry_handler: $c->get( Submit_Cup_Entry_Handler::class ),
                submit_league_entry_handler: $c->get( Submit_League_Entry_Handler::class ),
                update_player_handler: $c->get( Update_Player_Handler::class ),
                team_repository: $c->get( Team_Repository_Interface::class ),
                player_repository: $c->get( Player_Repository_Interface::class ),
                season_resolver: $c->get( Resolve_Valid_Target_Season::class ),
                league_repository: $c->get( League_Repository_Interface::class ),
                event_repository: $c->get( Event_Repository_Interface::class ),
                view_presenter: $c->get( Shortcode_View_Presenter_Interface::class )
            )
        );
        $container->set( Frontend_Ajax_Controller::class, fn( Simple_Container $c ): Frontend_Ajax_Controller => new Frontend_Ajax_Controller( $c->get( Frontend_Ajax_Adapter::class ), $c->get( Http_Request_Interface::class ) ) );
        $container->alias( Club_Action_Dispatcher_Interface::class, Club_Action_Dispatcher::class );
        $container->alias( Club_Player_Action_Dispatcher_Interface::class, Club_Player_Action_Dispatcher::class );
        $container->alias( Club_Role_Action_Dispatcher_Interface::class, Club_Role_Action_Dispatcher::class );
        $container->alias( Club_Team_Action_Dispatcher_Interface::class, Club_Team_Action_Dispatcher::class );
        $container->alias( Competition_Action_Dispatcher_Interface::class, Competition_Action_Dispatcher::class );
        $container->alias( Competition_Season_Action_Dispatcher_Interface::class, Competition_Season_Action_Dispatcher::class );
        $container->alias( Cup_Plan_Action_Dispatcher_Interface::class, Cup_Plan_Action_Dispatcher::class );
        $container->alias( Cup_Setup_Action_Dispatcher_Interface::class, Cup_Setup_Action_Dispatcher::class );
        $container->alias( Draw_Action_Dispatcher_Interface::class, Draw_Action_Dispatcher::class );
        $container->alias( Event_Action_Dispatcher_Interface::class, Event_Action_Dispatcher::class );
        $container->alias( Event_Setup_Action_Dispatcher_Interface::class, Event_Setup_Action_Dispatcher::class );
        $container->alias( Finance_Charge_Action_Dispatcher_Interface::class, Finance_Charge_Action_Dispatcher::class );
        $container->alias( Finance_Invoice_Action_Dispatcher_Interface::class, Finance_Invoice_Action_Dispatcher::class );
        $container->alias( League_Constitution_Action_Dispatcher_Interface::class, League_Constitution_Action_Dispatcher::class );
        $container->alias( League_Contact_Action_Dispatcher_Interface::class, League_Contact_Action_Dispatcher::class );
        $container->alias( League_Event_Action_Dispatcher_Interface::class, League_Event_Action_Dispatcher::class );
        $container->alias( League_Match_Action_Dispatcher_Interface::class, League_Match_Action_Dispatcher::class );
        $container->alias( League_Schedule_Action_Dispatcher_Interface::class, League_Schedule_Action_Dispatcher::class );
        $container->alias( League_Setup_Action_Dispatcher_Interface::class, League_Setup_Action_Dispatcher::class );
        $container->alias( League_Team_Action_Dispatcher_Interface::class, League_Team_Action_Dispatcher::class );
        $container->alias( Player_Action_Dispatcher_Interface::class, Player_Action_Dispatcher::class );
        $container->alias( Player_Error_Action_Dispatcher_Interface::class, Player_Error_Action_Dispatcher::class );
        $container->alias( Player_Request_Action_Dispatcher_Interface::class, Player_Request_Action_Dispatcher::class );
        $container->alias( Season_Action_Dispatcher_Interface::class, Season_Action_Dispatcher::class );
        $container->alias( Season_Delete_Action_Dispatcher_Interface::class, Season_Delete_Action_Dispatcher::class );
        $container->alias( Tournament_Action_Dispatcher_Interface::class, Tournament_Action_Dispatcher::class );
        $container->alias( Tournament_Contact_Action_Dispatcher_Interface::class, Tournament_Contact_Action_Dispatcher::class );
        $container->alias( Tournament_Information_Action_Dispatcher_Interface::class, Tournament_Information_Action_Dispatcher::class );
        $container->alias( Tournament_Overview_Action_Dispatcher_Interface::class, Tournament_Overview_Action_Dispatcher::class );
    }
}
