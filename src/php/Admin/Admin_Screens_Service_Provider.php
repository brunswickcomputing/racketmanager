<?php
declare( strict_types=1 );

namespace Racketmanager\Admin;

use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use LogicException;
use Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup;
use Racketmanager\Application\Competition\Ports\Event_Match_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Constitution_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_League_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_League_Club_Query_Interface;
use Racketmanager\Application\Player\Ports\Player_Directory_Interface;
use Racketmanager\Application\Player\Ports\Player_Error_Reader_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Admin;
use Racketmanager\Admin\Controllers\Admin_Redirect_Url_Builder;
use Racketmanager\Admin\Controllers\Championship_Admin_Controller;
use Racketmanager\Admin\Controllers\Clubs_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Players_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Roles_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Team_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Teams_Admin_Controller;
use Racketmanager\Admin\Controllers\Competition_Config_Admin_Controller;
use Racketmanager\Admin\Controllers\Competition_Season_Modify_Admin_Controller;
use Racketmanager\Admin\Controllers\Competition_Seasons_Admin_Controller;
use Racketmanager\Admin\Controllers\Contact_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Competitions_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Draw_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Match_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Matches_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Overview_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Plan_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Setup_Admin_Controller;
use Racketmanager\Admin\Controllers\Cup_Setup_Event_Admin_Controller;
use Racketmanager\Admin\Controllers\Finances_Charge_Admin_Controller;
use Racketmanager\Admin\Controllers\Finances_Charges_Admin_Controller;
use Racketmanager\Admin\Controllers\Finances_Home_Admin_Controller;
use Racketmanager\Admin\Controllers\Finances_Invoice_Admin_Controller;
use Racketmanager\Admin\Controllers\Finances_Invoices_Admin_Controller;
use Racketmanager\Admin\Controllers\Import_Admin_Controller;
use Racketmanager\Admin\Controllers\Index_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Competitions_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Constitution_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Event_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Match_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Matches_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Overview_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Schedule_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Setup_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Setup_Event_Admin_Controller;
use Racketmanager\Admin\Controllers\League_Standings_Admin_Controller;
use Racketmanager\Admin\Controllers\Options_Admin_Controller;
use Racketmanager\Admin\Controllers\Results_Admin_Controller;
use Racketmanager\Admin\Controllers\Results_Checker_Tab_Handler;
use Racketmanager\Admin\Controllers\Results_Fixtures_Tab_Handler;
use Racketmanager\Admin\Controllers\Seasons_Admin_Controller;
use Racketmanager\Admin\Controllers\Teams_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Competition_Config_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Competitions_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Draw_Admin_Controller;
use Racketmanager\Application\Admin\Ports\Tournament_Draw_Admin_Controller_Interface;
use Racketmanager\Admin\Controllers\Tournament_Event_Config_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Fixtures_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Information_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Overview_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Plan_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Setup_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Setup_Event_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Team_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Tournaments_Admin_Controller;
use Racketmanager\Admin\Controllers\Upgrade_Admin_Controller;
use Racketmanager\Application\Admin\Ports\Database_Upgrade_Runner_Interface;
use Racketmanager\Infrastructure\Migration\Migration_Runner;
use Racketmanager\Infrastructure\Wordpress\Admin\Database_Upgrade_Runner;
use Racketmanager\Admin\Flash\Admin_Flash_Message_Store;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Assets\Asset_Manager;
use Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Application\Player\Ports\Player_Rating_Scheduler_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Application\Admin\Ports\Admin_Message_Service_Interface;
use Racketmanager\Application\Admin\Ports\Event_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Import_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Index_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Options_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Results_Checker_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Season_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Tournament\Ports\Championship_Manager_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Role_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Finder_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\League\Ports\League_Team_Admin_Service_Interface;
use Racketmanager\Application\Competition\Ports\Season_Service_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Draw_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Config_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Plan_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Setup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Listing_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Season_Entry_Count_Interface;
use Racketmanager\Application\League\Ports\League_Season_Match_Count_Interface;
use Racketmanager\Application\League\Ports\League_Team_Query_Interface;
use Racketmanager\Application\League\Ports\League_View_State_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Relation_Loader_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Admin\Ports\Club_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Club_Player_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Club_Role_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Club_Team_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Competition_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Competition_Season_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Finance_Charge_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Finance_Invoice_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Draw_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Cup_Plan_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Cup_Setup_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Event_Setup_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Constitution_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Contact_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Event_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Match_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Schedule_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Setup_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Team_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Season_Delete_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Contact_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Action_Dispatcher_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Fixtures_Admin_Service_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Information_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Overview_Action_Dispatcher_Interface;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Application\Admin\Ports\Player_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Player_Error_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Player_Request_Action_Dispatcher_Interface;
use Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter;
use Racketmanager\Admin\Presenters\Admin_Competition_Page_Presenter;
use Racketmanager\Admin\Presenters\Admin_Date_Presenter;
use Racketmanager\Admin\Presenters\Admin_Entry_Link_Presenter;
use Racketmanager\Admin\Presenters\Season_Modify_Form_Builder;
use Racketmanager\Admin\Presenters\Admin_League_Matches_Presenter;
use Racketmanager\Admin\Presenters\Admin_League_Schedule_Presenter;
use Racketmanager\Admin\Presenters\Admin_Plan_Presenter;
use Racketmanager\Admin\Presenters\Admin_Results_Match_Presenter;
use Racketmanager\Application\Admin\Ports\Championship_Finals_Presenter_Interface;
use Racketmanager\Presentation\Presenters\Invoice_Presenter;
use Racketmanager\Application\Result\Queries\Get_Results_Checker_Rows_Handler;
use Racketmanager\Presentation\Presenters\Results_Checker_Presenter;
use Racketmanager\Application\Admin\Ports\Flash_Message_Store_Interface;
use Racketmanager\Admin\Controllers\Player_Admin_Controller;
use Racketmanager\Admin\Controllers\Player_Errors_Admin_Controller;
use Racketmanager\Admin\Controllers\Player_Requests_Admin_Controller;
use Racketmanager\Admin\Controllers\Players_Admin_Controller;
use Racketmanager\Services\Container\Providers\Service_Provider_Interface;
use Racketmanager\Application\Admin\Ports\Controller_Locator_Interface;
use Racketmanager\Infrastructure\Wordpress\Admin\Container_Controller_Locator;
use Racketmanager\Services\Container\Simple_Container;
use Throwable;

/**
 * Admin Screens Service Provider.
 */
final readonly class Admin_Screens_Service_Provider implements Service_Provider_Interface {

    /**
     * @param Simple_Container $container container.
     *
     * @throws LogicException Logic exception.
     *
     * @return void
     */
    public function register( Simple_Container $container ): void {
        $this->register_infrastructure_and_presenters( $container );
        $this->register_competition_and_club_controllers( $container );
        $this->register_finance_and_player_controllers( $container );
        $this->register_cup_controllers( $container );
        $this->register_league_controllers( $container );
        $this->register_tournament_controllers( $container );
        $this->register_admin_screens_and_core( $container );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @return void
     */
    private function register_infrastructure_and_presenters( Simple_Container $container ): void {
        if ( $container->has( Manage_Url_Resolver_Interface::class ) ) {
            Admin_Redirect_Url_Builder::set_resolver(
                $container->get( Manage_Url_Resolver_Interface::class )
            );
        }

        // Flash message store.
        $container->set( Admin_Flash_Message_Store::class, fn(): Flash_Message_Store_Interface => new Admin_Flash_Message_Store() );
        $container->set( Flash_Message_Store_Interface::class, fn( Simple_Container $c ): Flash_Message_Store_Interface => $c->get( Admin_Flash_Message_Store::class ) );

        // Admin Presenters.
        $container->set( Admin_Date_Presenter::class, fn( Simple_Container $c ) => new Admin_Date_Presenter( $c->get( Option_Gateway_Interface::class ) ) );
        $container->set( Admin_Entry_Link_Presenter::class, fn() => new Admin_Entry_Link_Presenter() );

        $container->set(
            Admin_League_Matches_Presenter::class,
            fn( Simple_Container $c ) => new Admin_League_Matches_Presenter(
                $c->get( Admin_Date_Presenter::class )
            )
        );

        $container->set(
            Admin_Championship_Finals_Presenter::class,
            fn( Simple_Container $c ): Championship_Finals_Presenter_Interface => new Admin_Championship_Finals_Presenter(
                $c->get( Admin_Date_Presenter::class ),
                $c->get( Manage_Url_Resolver_Interface::class )
            )
        );
        $container->set( Championship_Finals_Presenter_Interface::class, fn( Simple_Container $c ) => $c->get( Admin_Championship_Finals_Presenter::class ) );

        $container->set(
            Admin_Results_Match_Presenter::class,
            fn( Simple_Container $c ) => new Admin_Results_Match_Presenter(
                $c->get( Admin_Date_Presenter::class ),
                $c->get( League_Repository_Interface::class )
            )
        );

        $container->set(
            Admin_Competition_Page_Presenter::class,
            fn( Simple_Container $c ) => new Admin_Competition_Page_Presenter(
                $c->get( Competition_Event_Query_Interface::class ),
                $c->get( Competition_Overview_Query_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Season_Service_Interface::class ),
                $c->get( Charge_Service_Interface::class ),
                $c->get( Sport_Lookup::class ),
                $c->get( Point_Format_Lookup::class ),
                $c->get( Season_Modify_Form_Builder::class )
            )
        );

        $container->set(
            Admin_Plan_Presenter::class,
            fn( Simple_Container $c ) => new Admin_Plan_Presenter(
                $c->get( Fixture_Detail_Service_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Fixture_Relation_Loader_Interface::class ),
            )
        );

        $container->set(
            Admin_League_Schedule_Presenter::class,
            fn( Simple_Container $c ) => new Admin_League_Schedule_Presenter(
                $c->has( Manage_Url_Resolver_Interface::class ) ? $c->get( Manage_Url_Resolver_Interface::class ) : null
            )
        );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @return void
     */
    private function register_competition_and_club_controllers( Simple_Container $container ): void {
        $container->set(
            Competition_Config_Admin_Controller::class,
            fn( Simple_Container $c ) => new Competition_Config_Admin_Controller(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( Competition_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Admin_Competition_Page_Presenter::class )
            )
        );

        $container->set(
            Competition_Season_Modify_Admin_Controller::class,
            fn( Simple_Container $c ) => new Competition_Season_Modify_Admin_Controller(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Competition_Season_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Admin_Competition_Page_Presenter::class ),
                $c->get( Admin_Message_Service_Interface::class )
            )
        );

        $container->set(
            Clubs_Admin_Controller::class,
            fn( Simple_Container $c ) => new Clubs_Admin_Controller(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Club_Admin_Controller::class,
            fn( Simple_Container $c ) => new Club_Admin_Controller(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Club_Players_Admin_Controller::class,
            fn( Simple_Container $c ) => new Club_Players_Admin_Controller(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Registration_Service_Interface::class ),
                $c->get( Club_Player_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Club_Teams_Admin_Controller::class,
            fn( Simple_Container $c ) => new Club_Teams_Admin_Controller(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Club_Team_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Club_Team_Admin_Controller::class,
            fn( Simple_Container $c ) => new Club_Team_Admin_Controller(
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( League_Team_Query_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Club_Roles_Admin_Controller::class,
            fn( Simple_Container $c ) => new Club_Roles_Admin_Controller(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Role_Service_Interface::class ),
                $c->get( Registration_Service_Interface::class ),
                $c->get( Club_Role_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @return void
     */
    private function register_finance_and_player_controllers( Simple_Container $container ): void {
        $container->set(
            Finances_Charges_Admin_Controller::class,
            fn( Simple_Container $c ) => new Finances_Charges_Admin_Controller(
                $c->get( Charge_Service_Interface::class ),
                $c->get( Invoice_Query_Service_Interface::class ),
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Season_Service_Interface::class ),
                $c->get( Finance_Charge_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Invoice_Presenter::class )
            )
        );

        $container->set(
            Finances_Home_Admin_Controller::class,
            fn( Simple_Container $c ) => new Finances_Home_Admin_Controller(
                $c->get( Finances_Charges_Admin_Controller::class )
            )
        );

        $container->set(
            Finances_Invoices_Admin_Controller::class,
            fn( Simple_Container $c ) => new Finances_Invoices_Admin_Controller(
                $c->get( Charge_Service_Interface::class ),
                $c->get( Invoice_Query_Service_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Finance_Invoice_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Invoice_Presenter::class )
            )
        );

        $container->set(
            Finances_Charge_Admin_Controller::class,
            fn( Simple_Container $c ) => new Finances_Charge_Admin_Controller(
                $c->get( Charge_Service_Interface::class ),
                $c->get( Invoice_Query_Service_Interface::class ),
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Season_Service_Interface::class ),
                $c->get( Finance_Charge_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Invoice_Presenter::class )
            )
        );

        $container->set(
            Finances_Invoice_Admin_Controller::class,
            fn( Simple_Container $c ) => new Finances_Invoice_Admin_Controller(
                $c->get( Invoice_Query_Service_Interface::class ),
                $c->get( Finance_Invoice_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Invoice_Presenter::class )
            )
        );

        $container->set(
            Player_Admin_Controller::class,
            fn( Simple_Container $c ) => new Player_Admin_Controller(
                $c->get( Player_Reader_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Player_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Player_Errors_Admin_Controller::class,
            fn( Simple_Container $c ) => new Player_Errors_Admin_Controller(
                $c->get( Player_Error_Reader_Interface::class ),
                $c->get( Player_Error_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Player_Requests_Admin_Controller::class,
            fn( Simple_Container $c ) => new Player_Requests_Admin_Controller(
                $c->get( Registration_Service_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Player_Request_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Players_Admin_Controller::class,
            fn( Simple_Container $c ) => new Players_Admin_Controller(
                $c->get( Player_Directory_Interface::class ),
                $c->get( Player_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @return void
     */
    private function register_cup_controllers( Simple_Container $container ): void {
        $container->set(
            Cup_Competitions_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Competitions_Admin_Controller(
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Index_Action_Dispatcher_Interface::class )
            )
        );

        $container->set(
            Cup_Overview_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Overview_Admin_Controller(
                $c->get( Competition_Event_Query_Interface::class ),
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Competition_Overview_Query_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Event_League_Club_Query_Interface::class ),
                $c->get( League_Season_Match_Count_Interface::class ),
                $c->get( Admin_Entry_Link_Presenter::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Season_Entry_Count_Interface::class ),
                $c->get( \Racketmanager\Domain\Ports\Clock_Interface::class )
            )
        );

        $container->set(
            Cup_Setup_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Setup_Admin_Controller(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Cup_Setup_Action_Dispatcher_Interface::class )
            )
        );

        $container->set(
            Cup_Setup_Event_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Setup_Event_Admin_Controller(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Cup_Setup_Action_Dispatcher_Interface::class )
            )
        );

        $container->set(
            Cup_Draw_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Draw_Admin_Controller(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( Fixture_Detail_Service_Interface::class ),
                $c->get( Championship_Finals_Presenter_Interface::class ),
                $c->get( Draw_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class ),
                $c->get( League_View_State_Interface::class ),
                $c->get( \Racketmanager\Application\League\Ports\League_Standings_Reader_Interface::class )
            )
        );

        $container->set(
            Cup_Matches_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Matches_Admin_Controller(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( Draw_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Cup_Match_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Match_Admin_Controller(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Draw_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Cup_Plan_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Plan_Admin_Controller(
                $c->get( Competition_Event_Query_Interface::class ),
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Competition_Participant_Query_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Admin_Plan_Presenter::class ),
                $c->get( Cup_Plan_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @return void
     */
    private function register_league_controllers( Simple_Container $container ): void {
        $this->register_league_setup_controllers( $container );
        $this->register_league_team_and_match_controllers( $container );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @return void
     */
    private function register_league_setup_controllers( Simple_Container $container ): void {
        $container->set(
            League_Competitions_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Competitions_Admin_Controller(
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Index_Action_Dispatcher_Interface::class )
            )
        );

        $container->set(
            League_Overview_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Overview_Admin_Controller(
                $c->get( Competition_Event_Query_Interface::class ),
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Competition_Overview_Query_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Admin_Entry_Link_Presenter::class ),
                $c->get( League_Contact_Action_Dispatcher_Interface::class )
            )
        );

        $container->set(
            League_Setup_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Setup_Admin_Controller(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Setup_Action_Dispatcher_Interface::class )
            )
        );

        $container->set(
            League_Setup_Event_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Setup_Event_Admin_Controller(
                $c->get( Event_Repository_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Event_Setup_Action_Dispatcher_Interface::class )
            )
        );

        $container->set(
            League_Event_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Event_Admin_Controller(
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Event_League_Reader_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Event_Action_Dispatcher_Interface::class ),
                $c->get( League_Season_Entry_Count_Interface::class )
            )
        );

        $container->set(
            League_Constitution_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Constitution_Admin_Controller(
                $c->get( Event_Repository_Interface::class ),
                $c->get( Season_Service_Interface::class ),
                $c->get( Event_Constitution_Query_Interface::class ),
                $c->get( League_Team_Query_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Constitution_Action_Dispatcher_Interface::class )
            )
        );

        $container->set(
            League_Schedule_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Schedule_Admin_Controller(
                $c->get( Competition_Event_Query_Interface::class ),
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Admin_League_Schedule_Presenter::class ),
                $c->get( League_Schedule_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @return void
     */
    private function register_league_team_and_match_controllers( Simple_Container $container ): void {
        $container->set(
            League_Matches_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Matches_Admin_Controller(
                $c->get( Event_Repository_Interface::class ),
                $c->get( Event_Match_Reader_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            League_Match_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Match_Admin_Controller(
                $c->get( League_Service_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( League_Team_Query_Interface::class ),
                $c->get( League_View_State_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            League_Standings_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Standings_Admin_Controller(
                $c->get( League_Service_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( League_Team_Query_Interface::class ),
                $c->get( League_View_State_Interface::class ),
                $c->get( League_Team_Action_Dispatcher_Interface::class ),
                $c->get( League_Match_Action_Dispatcher_Interface::class ),
                $c->get( League_Contact_Action_Dispatcher_Interface::class ),
                $c->get( Championship_Finals_Presenter_Interface::class ),
                $c->get( Admin_League_Matches_Presenter::class ),
                $c->get( Fixture_Detail_Service_Interface::class ),
                $c->get( Standings_Service_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Teams_Admin_Controller::class,
            fn( Simple_Container $c ) => new Teams_Admin_Controller(
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( League_Team_Admin_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Contact_Admin_Controller::class,
            fn( Simple_Container $c ) => new Contact_Admin_Controller(
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( Tournament_Overview_Query_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Competition_Overview_Query_Interface::class ),
                $c->get( Tournament_Contact_Action_Dispatcher_Interface::class ),
                $c->get( League_Contact_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Competition_Seasons_Admin_Controller::class,
            fn( Simple_Container $c ) => new Competition_Seasons_Admin_Controller(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Season_Delete_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @return void
     */
    private function register_tournament_controllers( Simple_Container $container ): void {
        $this->register_tournament_setup_controllers( $container );
        $this->register_tournament_fixture_and_draw_controllers( $container );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @return void
     */
    private function register_tournament_setup_controllers( Simple_Container $container ): void {
        $container->set(
            Tournament_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Admin_Controller(
                $c->get( Tournament_Overview_Query_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Competition_Event_Query_Interface::class ),
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Season_Service_Interface::class ),
                $c->get( Tournament_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Tournament_Tournaments_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Tournaments_Admin_Controller(
                $c->get( Tournament_Listing_Interface::class ),
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Season_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );

        $container->set(
            Tournament_Competitions_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Competitions_Admin_Controller(
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Index_Action_Dispatcher_Interface::class )
            )
        );

        $container->set(
            Tournament_Overview_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Overview_Admin_Controller(
                $c->get( Tournament_Draw_Query_Interface::class ),
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( Tournament_Overview_Query_Interface::class ),
                $c->get( Tournament_Player_Query_Interface::class ),
                $c->get( Tournament_Overview_Action_Dispatcher_Interface::class ),
                $c->get( Admin_Entry_Link_Presenter::class )
            )
        );

        $container->set(
            Tournament_Setup_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Setup_Admin_Controller(
                $c->get( Tournament_Setup_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Tournament_Competition_Config_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Competition_Config_Admin_Controller(
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( Competition_Config_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class ),
                $c->get( Sport_Lookup::class ),
                $c->get( Point_Format_Lookup::class )
            )
        );

        $container->set(
            Tournament_Plan_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Plan_Admin_Controller(
                $c->get( Tournament_Plan_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Admin_Plan_Presenter::class ),
            )
        );

        $container->set(
            Tournament_Event_Config_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Event_Config_Admin_Controller(
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Event_Action_Dispatcher_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Tournament_Team_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Team_Admin_Controller(
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Team_Query_Interface::class )
            )
        );

        $container->set(
            Tournament_Setup_Event_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Setup_Event_Admin_Controller(
                $c->get( Tournament_Draw_Query_Interface::class ),
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Draw_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @return void
     */
    private function register_tournament_fixture_and_draw_controllers( Simple_Container $container ): void {
        $container->set(
            Tournament_Information_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Information_Admin_Controller(
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( Tournament_Information_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Tournament_Fixtures_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Fixtures_Admin_Controller(
                $c->get( Tournament_Fixtures_Admin_Service_Interface::class ),
                $c->get( Draw_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );

        $container->set(
            Tournament_Draw_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Draw_Admin_Controller(
                $c->get( Tournament_Draw_Query_Interface::class ),
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Draw_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Championship_Finals_Presenter_Interface::class ),
                $c->get( Http_Request_Interface::class )
            )
        );
        $container->alias( Tournament_Draw_Admin_Controller_Interface::class, Tournament_Draw_Admin_Controller::class );
    }

    /**
     * @param Simple_Container $container container.
     *
     * @throws LogicException Logic exception.
     *
     * @return void
     */
    private function register_admin_screens_and_core( Simple_Container $container ): void {
        $this->register_admin_screens( $container );
        $this->register_admin_secondary_controllers( $container );
        $this->register_admin_core( $container );
    }

    /**
     * Register lazy controller locator.
     *
     * @param Simple_Container $container Container.
     *
     * @return void
     */
    private function register_locator( Simple_Container $container ): void {
        $container->set( Controller_Locator_Interface::class, fn( Simple_Container $c ) => new Container_Controller_Locator( $c ) );
    }

    /**
     * Register standard admin screen with standard constructor signature.
     *
     * @param Simple_Container $container    Container.
     * @param class-string     $screen_class Screen class name.
     *
     * @return void
     */
    private function register_standard_screen( Simple_Container $container, string $screen_class ): void {
        $container->set(
            $screen_class,
            fn( Simple_Container $c ) => new $screen_class(
                $c->get( Controller_Locator_Interface::class ),
                $c->get( Admin_Message_Service_Interface::class ),
                $c->get( Admin_Action_Adapter::class ),
                $c->get( Admin_Screen_Presenter::class )
            )
        );
    }

    /**
     * Register admin screen services.
     *
     * @param Simple_Container $container Container.
     *
     * @throws LogicException If application instance is missing for Admin_Tournament.
     *
     * @return void
     */
    private function register_admin_screens( Simple_Container $container ): void {
        $container->set(
            Admin_Competition::class,
            fn( Simple_Container $c ) => new Admin_Competition(
                $c->get( Controller_Locator_Interface::class ),
                $c->get( Admin_Message_Service_Interface::class ),
                $c->get( Admin_Action_Adapter::class ),
                $c->get( Admin_Screen_Presenter::class )
            )
        );

        $this->register_standard_screen( $container, Admin_Club::class );

        $this->register_standard_screen( $container, Admin_Finances::class );

        $this->register_standard_screen( $container, Admin_Player::class );

        $container->set(
            Admin_Event::class,
            fn( Simple_Container $c ) => new Admin_Event(
                $c->get( Controller_Locator_Interface::class ),
                $c->get( Admin_Action_Adapter::class ),
                $c->get( Admin_Screen_Presenter::class )
            )
        );

        $container->set(
            Admin_League::class,
            fn( Simple_Container $c ) => new Admin_League(
                $c->get( Admin_Message_Service_Interface::class ),
                $c->get( Admin_Action_Adapter::class ),
                $c->get( Admin_Screen_Presenter::class ),
                fn() => $c->get( League_Competitions_Admin_Controller::class ),
                fn() => $c->get( League_Overview_Admin_Controller::class ),
                fn() => $c->get( League_Setup_Admin_Controller::class ),
                fn() => $c->get( League_Setup_Event_Admin_Controller::class ),
                fn() => $c->get( League_Event_Admin_Controller::class ),
                fn() => $c->get( League_Constitution_Admin_Controller::class ),
                fn() => $c->get( League_Standings_Admin_Controller::class ),
                fn() => $c->get( League_Matches_Admin_Controller::class ),
                fn() => $c->get( League_Match_Admin_Controller::class ),
                fn() => $c->get( League_Schedule_Admin_Controller::class ),
                fn() => $c->get( Teams_Admin_Controller::class ),
                fn() => $c->get( Contact_Admin_Controller::class ),
                fn() => $c->get( Competition_Seasons_Admin_Controller::class ),
                fn() => $c->get( Admin_Competition::class ),
                fn() => $c->get( Admin_Club::class ),
                fn() => $c->get( Admin_Event::class ),
            )
        );

        $container->set(
            Admin_Cup::class,
            fn( Simple_Container $c ) => new Admin_Cup(
                $c->get( Admin_Message_Service_Interface::class ),
                $c->get( Admin_Action_Adapter::class ),
                $c->get( Admin_Screen_Presenter::class ),
                fn() => $c->get( Cup_Competitions_Admin_Controller::class ),
                fn() => $c->get( Cup_Overview_Admin_Controller::class ),
                fn() => $c->get( Cup_Setup_Admin_Controller::class ),
                fn() => $c->get( Cup_Setup_Event_Admin_Controller::class ),
                fn() => $c->get( Cup_Draw_Admin_Controller::class ),
                fn() => $c->get( Cup_Matches_Admin_Controller::class ),
                fn() => $c->get( Cup_Match_Admin_Controller::class ),
                fn() => $c->get( Cup_Plan_Admin_Controller::class ),
                fn() => $c->get( Teams_Admin_Controller::class ),
                fn() => $c->get( Contact_Admin_Controller::class ),
                fn() => $c->get( Competition_Seasons_Admin_Controller::class ),
                fn() => $c->get( Admin_Competition::class ),
                fn() => $c->get( Admin_Club::class ),
                fn() => $c->get( Admin_Event::class ),
            )
        );

        $container->set(
            Admin_Tournament::class,
            fn( Simple_Container $c ) => new Admin_Tournament(
                $c->get( Admin_Message_Service_Interface::class ),
                $c->get( Admin_Action_Adapter::class ),
                $c->get( Admin_Screen_Presenter::class ),
                fn() => $c->get( Teams_Admin_Controller::class ),
                fn() => $c->get( Tournament_Competition_Config_Admin_Controller::class ),
                fn() => $c->get( Admin_Event::class ),
                fn() => $c->get( Tournament_Team_Admin_Controller::class ),
                fn() => $c->get( Tournament_Tournaments_Admin_Controller::class ),
                fn() => $c->get( Tournament_Competitions_Admin_Controller::class ),
                fn() => $c->get( Tournament_Overview_Admin_Controller::class ),
                fn() => $c->get( Tournament_Draw_Admin_Controller_Interface::class ),
                fn() => $c->get( Tournament_Setup_Admin_Controller::class ),
                fn() => $c->get( Tournament_Setup_Event_Admin_Controller::class ),
                fn() => $c->get( Tournament_Admin_Controller::class ),
                fn() => $c->get( Tournament_Plan_Admin_Controller::class ),
                fn() => $c->get( Tournament_Fixtures_Admin_Controller::class ),
                fn() => $c->get( Contact_Admin_Controller::class ),
                fn() => $c->get( Tournament_Information_Admin_Controller::class ),
            )
        );

        $this->register_standard_screen( $container, Admin_Upgrade::class );
        $this->register_standard_screen( $container, Admin_Season::class );
        $this->register_standard_screen( $container, Admin_Options::class );
        $this->register_standard_screen( $container, Admin_Import::class );
        $this->register_standard_screen( $container, Admin_Championship::class );
        $this->register_standard_screen( $container, Admin_Index::class );
        $this->register_standard_screen( $container, Admin_Result::class );
    }

    /**
     * Register secondary controllers and tab handlers used within admin screens.
     *
     * @param Simple_Container $container Container.
     *
     * @return void
     */
    private function register_admin_secondary_controllers( Simple_Container $container ): void {
        $container->set(
            Database_Upgrade_Runner_Interface::class,
            fn( Simple_Container $c ) => new Database_Upgrade_Runner( $c->get( Migration_Runner::class ) )
        );

        $container->set(
            Upgrade_Admin_Controller::class,
            fn( Simple_Container $c ) => new Upgrade_Admin_Controller(
                $c->get( Option_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Database_Upgrade_Runner_Interface::class ),
            )
        );

        $container->set(
            Seasons_Admin_Controller::class,
            fn( Simple_Container $c ) => new Seasons_Admin_Controller(
                $c->get( Season_Service_Interface::class ),
                $c->get( Season_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
            )
        );

        $container->set(
            Options_Admin_Controller::class,
            fn( Simple_Container $c ) => new Options_Admin_Controller(
                $c->get( Option_Service::class ),
                $c->get( Options_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
            )
        );

        $container->set(
            Import_Admin_Controller::class,
            fn( Simple_Container $c ) => new Import_Admin_Controller(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Import_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
            )
        );

        $container->set(
            Championship_Admin_Controller::class,
            fn( Simple_Container $c ) => new Championship_Admin_Controller(
                $c->has_definition( Championship_Manager_Interface::class ) ? $c->get( Championship_Manager_Interface::class ) : null,
                $c->get( League_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
            )
        );

        $container->set(
            Index_Admin_Controller::class,
            fn( Simple_Container $c ) => new Index_Admin_Controller(
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Index_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
            )
        );

        $container->set(
            Results_Checker_Tab_Handler::class,
            fn( Simple_Container $c ) => new Results_Checker_Tab_Handler(
                $c->get( Results_Checker_Repository_Interface::class ),
                $c->get( Results_Checker_Presenter::class ),
                $c->get( Get_Results_Checker_Rows_Handler::class ),
                $c->get( Competition_Event_Query_Interface::class ),
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Season_Service_Interface::class ),
                $c->get( Results_Checker_Action_Dispatcher_Interface::class ),
            )
        );

        $container->set(
            Results_Fixtures_Tab_Handler::class,
            fn( Simple_Container $c ) => new Results_Fixtures_Tab_Handler(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Admin_Results_Match_Presenter::class ),
                $c->get( Option_Service::class ),
                $c->get( Fixture_Relation_Loader_Interface::class ),
                $c->get( Fixture_Link_Service_Interface::class ),
            )
        );

        $container->set(
            Results_Admin_Controller::class,
            fn( Simple_Container $c ) => new Results_Admin_Controller(
                $c->get( Results_Checker_Tab_Handler::class ),
                $c->get( Results_Fixtures_Tab_Handler::class ),
                $c->get( Action_Guard_Interface::class ),
            )
        );
    }

    /**
     * Register admin core application and router.
     *
     * @param Simple_Container $container Container.
     *
     * @throws LogicException If application instance is missing.
     *
     * @return void
     */
    private function register_admin_core( Simple_Container $container ): void {
        $this->register_locator( $container );
        $container->set(
            Admin_Page_Router::class,
            fn( Simple_Container $c ): Admin_Page_Router => $this->create_admin_page_router( $c )
        );

        $container->set(
            Admin::class,
            fn( Simple_Container $c ): Admin => $this->create_admin( $c )
        );
    }

    /**
     * Create Admin_Page_Router instance.
     *
     * @param Simple_Container $container Container.
     *
     * @return Admin_Page_Router
     */
    private function create_admin_page_router( Simple_Container $container ): Admin_Page_Router {
        return new Admin_Page_Router(
            $container->get( Controller_Locator_Interface::class ),
            $container->get( Option_Service::class ),
            $container->get( Admin_Screen_Presenter::class ),
            $container->get( Http_Request_Interface::class )
        );
    }

    /**
     * Create Admin instance.
     *
     * @param Simple_Container $container Container.
     *
     * @return Admin
     * @throws LogicException | Throwable If application instance is missing.
     */
    private function create_admin( Simple_Container $container ): Admin {
        $current_instance = Admin::get_current_instance();
        if ( null !== $current_instance ) {
            return $current_instance;
        }

        $optional = static fn( string $id ): ?object => $container->has( $id ) ? $container->get( $id ) : null;
        $request  = $container->get( Http_Request_Interface::class );

        return new Admin(
            $container->get( Option_Service::class ),
            $container->get( Admin_Page_Router::class ),
            $optional( Asset_Manager::class ),
            $optional( Admin_Ajax_Controller::class ),
            $optional( Ajax_Registry::class ),
            $optional( Player_Rating_Scheduler_Interface::class ),
            new Admin_Match_Report(
                $request,
                $optional( League_Repository_Interface::class ),
                $optional( Fixture_Repository_Interface::class )
            ),
        );
    }
}
