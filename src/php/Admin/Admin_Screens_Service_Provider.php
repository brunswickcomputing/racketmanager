<?php
declare( strict_types=1 );
/**
 * Admin Screens Service Provider
 *
 * Registers admin screen controllers, view models, and bridges in the container.
 *
 * @package RacketManager
 * @subpackage Admin
 */

namespace Racketmanager\Admin;

use LogicException;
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
use Racketmanager\Admin\Flash\Admin_Flash_Message_Store;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Assets\Asset_Manager;
use Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Repositories\Interfaces\Event_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Fixture_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Club_Repository_Interface;
use Racketmanager\Repositories\Interfaces\League_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Player_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Results_Checker_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Team_Repository_Interface;
use Racketmanager\Repositories\Interfaces\League_Team_Repository_Interface;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Racketmanager\Services\Admin\Event\Event_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Import_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Index_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Options_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Results_Checker_Action_Dispatcher_Interface;
use Racketmanager\Services\Admin\Season\Season_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Competition\Ports\Event_Query_Service_Interface;
use Racketmanager\Services\Championship_Manager;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Season_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Fixture\Fixture_Detail_Service;
use Racketmanager\Services\Fixture\Fixture_Relation_Loader;
use Racketmanager\Services\Admin\Club\Club_Action_Dispatcher;
use Racketmanager\Services\Admin\Club\Club_Player_Action_Dispatcher;
use Racketmanager\Services\Admin\Club\Club_Role_Action_Dispatcher;
use Racketmanager\Services\Admin\Club\Club_Team_Action_Dispatcher;
use Racketmanager\Services\Admin\Competition\Competition_Action_Dispatcher;
use Racketmanager\Services\Admin\Competition\Competition_Season_Action_Dispatcher;
use Racketmanager\Services\Admin\Finance\Finance_Charge_Action_Dispatcher;
use Racketmanager\Services\Admin\Finance\Finance_Invoice_Action_Dispatcher;
use Racketmanager\Services\Admin\Championship\Draw_Action_Dispatcher;
use Racketmanager\Services\Admin\Cup\Cup_Plan_Action_Dispatcher;
use Racketmanager\Services\Admin\Cup\Cup_Setup_Action_Dispatcher;
use Racketmanager\Services\Admin\League\Event_Setup_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Constitution_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Contact_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Event_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Match_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Schedule_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Setup_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Team_Action_Dispatcher;
use Racketmanager\Services\Admin\League\Season_Delete_Action_Dispatcher;
use Racketmanager\Services\Admin\Tournament\Tournament_Contact_Action_Dispatcher;
use Racketmanager\Services\Admin\Tournament\Tournament_Action_Dispatcher;
use Racketmanager\Services\Admin\Tournament\Tournament_Fixtures_Admin_Service;
use Racketmanager\Services\Admin\Tournament\Tournament_Information_Action_Dispatcher;
use Racketmanager\Services\Admin\Overview\Tournament_Overview_Action_Dispatcher;
use Racketmanager\Services\Standings\Standings_Service;
use Racketmanager\Services\Admin\Player\Player_Action_Dispatcher;
use Racketmanager\Services\Admin\Player\Player_Error_Action_Dispatcher;
use Racketmanager\Services\Admin\Player\Player_Request_Action_Dispatcher;
use Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter;
use Racketmanager\Admin\Presenters\Admin_Competition_Page_Presenter;
use Racketmanager\Admin\Presenters\Admin_Date_Presenter;
use Racketmanager\Admin\Presenters\Admin_Entry_Link_Presenter;
use Racketmanager\Admin\Presenters\Admin_League_Matches_Presenter;
use Racketmanager\Admin\Presenters\Admin_League_Schedule_Presenter;
use Racketmanager\Admin\Presenters\Admin_Plan_Presenter;
use Racketmanager\Admin\Presenters\Admin_Results_Match_Presenter;
use Racketmanager\Application\Admin\Ports\Championship_Finals_Presenter_Interface;
use Racketmanager\Presentation\Presenters\Invoice_Presenter;
use Racketmanager\Presentation\Presenters\Results_Checker_Presenter;
use Racketmanager\Application\Admin\Ports\Flash_Message_Store_Interface;
use Racketmanager\Services\Admin\League_Team_Admin_Service;
use Racketmanager\Admin\Controllers\Player_Admin_Controller;
use Racketmanager\Admin\Controllers\Player_Errors_Admin_Controller;
use Racketmanager\Admin\Controllers\Player_Requests_Admin_Controller;
use Racketmanager\Admin\Controllers\Players_Admin_Controller;
use Racketmanager\RacketManager;
use Racketmanager\Services\Container\Providers\Service_Provider_Interface;
use Racketmanager\Services\Container\Simple_Container;

/**
 * Admin Screens Service Provider.
 */
final readonly class Admin_Screens_Service_Provider implements Service_Provider_Interface {

    /**
     * @param RacketManager|null $app application instance.
     *
     * @return void
     */
    public function __construct(
        private ?RacketManager $app = null
    ) {
    }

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
        $container->alias( 'admin_flash_message_store', Admin_Flash_Message_Store::class );

        // Admin Presenters.
        $container->set( Admin_Date_Presenter::class, fn() => new Admin_Date_Presenter() );
        $container->alias( 'admin_date_presenter', Admin_Date_Presenter::class );
        $container->set( Admin_Entry_Link_Presenter::class, fn() => new Admin_Entry_Link_Presenter() );
        $container->alias( 'admin_entry_link_presenter', Admin_Entry_Link_Presenter::class );

        $container->set(
            Admin_League_Matches_Presenter::class,
            fn( Simple_Container $c ) => new Admin_League_Matches_Presenter(
                $c->get( Admin_Date_Presenter::class )
            )
        );
        $container->alias( 'admin_league_matches_presenter', Admin_League_Matches_Presenter::class );

        $container->set(
            Admin_Championship_Finals_Presenter::class,
            fn( Simple_Container $c ): Championship_Finals_Presenter_Interface => new Admin_Championship_Finals_Presenter(
                $c->get( Admin_Date_Presenter::class )
            )
        );
        $container->set( Championship_Finals_Presenter_Interface::class, fn( Simple_Container $c ) => $c->get( Admin_Championship_Finals_Presenter::class ) );
        $container->alias( 'admin_championship_finals_presenter', Admin_Championship_Finals_Presenter::class );

        $container->set(
            Admin_Results_Match_Presenter::class,
            fn( Simple_Container $c ) => new Admin_Results_Match_Presenter(
                $c->get( Admin_Date_Presenter::class ),
                $c->get( League_Repository_Interface::class )
            )
        );
        $container->alias( 'admin_results_match_presenter', Admin_Results_Match_Presenter::class );

        $container->set(
            Admin_Competition_Page_Presenter::class,
            fn( Simple_Container $c ) => new Admin_Competition_Page_Presenter(
                $c->get( Competition_Service::class ),
                $c->get( Club_Service::class ),
                $c->get( Season_Service::class ),
                $c->get( Finance_Service::class )
            )
        );
        $container->alias( 'admin_competition_page_presenter', Admin_Competition_Page_Presenter::class );

        $container->set(
            Admin_Plan_Presenter::class,
            fn( Simple_Container $c ) => new Admin_Plan_Presenter(
                $c->get( Fixture_Detail_Service::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Fixture_Relation_Loader::class ),
            )
        );
        $container->alias( 'admin_plan_presenter', Admin_Plan_Presenter::class );

        $container->set( Admin_League_Schedule_Presenter::class, fn() => new Admin_League_Schedule_Presenter() );
        $container->alias( 'admin_league_schedule_presenter', Admin_League_Schedule_Presenter::class );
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
                $c->get( Competition_Service::class ),
                $c->get( Tournament_Service::class ),
                $c->get( Competition_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Admin_Competition_Page_Presenter::class )
            )
        );
        $container->alias( 'competition_config_admin_controller', Competition_Config_Admin_Controller::class );

        $container->set(
            Competition_Season_Modify_Admin_Controller::class,
            fn( Simple_Container $c ) => new Competition_Season_Modify_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( Competition_Season_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Admin_Competition_Page_Presenter::class )
            )
        );
        $container->alias( 'competition_season_modify_admin_controller', Competition_Season_Modify_Admin_Controller::class );

        $container->set(
            Clubs_Admin_Controller::class,
            fn( Simple_Container $c ) => new Clubs_Admin_Controller(
                $c->get( Club_Service::class ),
                $c->get( Club_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'clubs_admin_controller', Clubs_Admin_Controller::class );

        $container->set(
            Club_Admin_Controller::class,
            fn( Simple_Container $c ) => new Club_Admin_Controller(
                $c->get( Club_Service::class ),
                $c->get( Club_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'club_admin_controller', Club_Admin_Controller::class );

        $container->set(
            Club_Players_Admin_Controller::class,
            fn( Simple_Container $c ) => new Club_Players_Admin_Controller(
                $c->get( Club_Service::class ),
                $c->get( Registration_Service::class ),
                $c->get( Club_Player_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'club_players_admin_controller', Club_Players_Admin_Controller::class );

        $container->set(
            Club_Teams_Admin_Controller::class,
            fn( Simple_Container $c ) => new Club_Teams_Admin_Controller(
                $c->get( Club_Service::class ),
                $c->get( Team_Service::class ),
                $c->get( Club_Team_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'club_teams_admin_controller', Club_Teams_Admin_Controller::class );

        $container->set(
            Club_Team_Admin_Controller::class,
            fn( Simple_Container $c ) => new Club_Team_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( League_Service::class ),
                $c->get( Team_Service::class ),
                $c->get( Club_Service::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'club_team_admin_controller', Club_Team_Admin_Controller::class );

        $container->set(
            Club_Roles_Admin_Controller::class,
            fn( Simple_Container $c ) => new Club_Roles_Admin_Controller(
                $c->get( Club_Service::class ),
                $c->get( Registration_Service::class ),
                $c->get( Club_Role_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'club_roles_admin_controller', Club_Roles_Admin_Controller::class );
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
                $c->get( Finance_Service::class ),
                $c->get( Competition_Service::class ),
                $c->get( Season_Service::class ),
                $c->get( Finance_Charge_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Invoice_Presenter::class )
            )
        );
        $container->alias( 'finances_charges_admin_controller', Finances_Charges_Admin_Controller::class );

        $container->set(
            Finances_Home_Admin_Controller::class,
            fn( Simple_Container $c ) => new Finances_Home_Admin_Controller(
                $c->get( Finances_Charges_Admin_Controller::class )
            )
        );
        $container->alias( 'finances_home_admin_controller', Finances_Home_Admin_Controller::class );

        $container->set(
            Finances_Invoices_Admin_Controller::class,
            fn( Simple_Container $c ) => new Finances_Invoices_Admin_Controller(
                $c->get( Finance_Service::class ),
                $c->get( Club_Service::class ),
                $c->get( Finance_Invoice_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Invoice_Presenter::class )
            )
        );
        $container->alias( 'finances_invoices_admin_controller', Finances_Invoices_Admin_Controller::class );

        $container->set(
            Finances_Charge_Admin_Controller::class,
            fn( Simple_Container $c ) => new Finances_Charge_Admin_Controller(
                $c->get( Finance_Service::class ),
                $c->get( Competition_Service::class ),
                $c->get( Season_Service::class ),
                $c->get( Finance_Charge_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Invoice_Presenter::class )
            )
        );
        $container->alias( 'finances_charge_admin_controller', Finances_Charge_Admin_Controller::class );

        $container->set(
            Finances_Invoice_Admin_Controller::class,
            fn( Simple_Container $c ) => new Finances_Invoice_Admin_Controller(
                $c->get( Finance_Service::class ),
                $c->get( Finance_Invoice_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Invoice_Presenter::class )
            )
        );
        $container->alias( 'finances_invoice_admin_controller', Finances_Invoice_Admin_Controller::class );

        $container->set(
            Player_Admin_Controller::class,
            fn( Simple_Container $c ) => new Player_Admin_Controller(
                $c->get( Player_Service::class ),
                $c->get( Club_Service::class ),
                $c->get( Player_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'player_admin_controller', Player_Admin_Controller::class );

        $container->set(
            Player_Errors_Admin_Controller::class,
            fn( Simple_Container $c ) => new Player_Errors_Admin_Controller(
                $c->get( Player_Service::class ),
                $c->get( Player_Error_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'player_errors_admin_controller', Player_Errors_Admin_Controller::class );

        $container->set(
            Player_Requests_Admin_Controller::class,
            fn( Simple_Container $c ) => new Player_Requests_Admin_Controller(
                $c->get( Registration_Service::class ),
                $c->get( Club_Service::class ),
                $c->get( Player_Request_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'player_requests_admin_controller', Player_Requests_Admin_Controller::class );

        $container->set(
            Players_Admin_Controller::class,
            fn( Simple_Container $c ) => new Players_Admin_Controller(
                $c->get( Player_Service::class ),
                $c->get( Player_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'players_admin_controller', Players_Admin_Controller::class );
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
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Index_Action_Dispatcher_Interface::class )
            )
        );
        $container->alias( 'cup_competitions_admin_controller', Cup_Competitions_Admin_Controller::class );

        $container->set(
            Cup_Overview_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Overview_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( Club_Service::class ),
                $c->get( Event_Query_Service_Interface::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Admin_Entry_Link_Presenter::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'cup_overview_admin_controller', Cup_Overview_Admin_Controller::class );

        $container->set(
            Cup_Setup_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Setup_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Cup_Setup_Action_Dispatcher::class )
            )
        );
        $container->alias( 'cup_setup_admin_controller', Cup_Setup_Admin_Controller::class );

        $container->set(
            Cup_Setup_Event_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Setup_Event_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Cup_Setup_Action_Dispatcher::class )
            )
        );
        $container->alias( 'cup_setup_event_admin_controller', Cup_Setup_Event_Admin_Controller::class );

        $container->set(
            Cup_Draw_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Draw_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Fixture_Detail_Service::class ),
                $c->get( Championship_Finals_Presenter_Interface::class ),
                $c->get( Draw_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'cup_draw_admin_controller', Cup_Draw_Admin_Controller::class );

        $container->set(
            Cup_Matches_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Matches_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Draw_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'cup_matches_admin_controller', Cup_Matches_Admin_Controller::class );

        $container->set(
            Cup_Match_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Match_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Draw_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'cup_match_admin_controller', Cup_Match_Admin_Controller::class );

        $container->set(
            Cup_Plan_Admin_Controller::class,
            fn( Simple_Container $c ) => new Cup_Plan_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Admin_Plan_Presenter::class ),
                $c->get( Cup_Plan_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'cup_plan_admin_controller', Cup_Plan_Admin_Controller::class );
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
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Index_Action_Dispatcher_Interface::class )
            )
        );
        $container->alias( 'league_competitions_admin_controller', League_Competitions_Admin_Controller::class );

        $container->set(
            League_Overview_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Overview_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Admin_Entry_Link_Presenter::class ),
                $c->get( League_Contact_Action_Dispatcher::class )
            )
        );
        $container->alias( 'league_overview_admin_controller', League_Overview_Admin_Controller::class );

        $container->set(
            League_Setup_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Setup_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Setup_Action_Dispatcher::class )
            )
        );
        $container->alias( 'league_setup_admin_controller', League_Setup_Admin_Controller::class );

        $container->set(
            League_Setup_Event_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Setup_Event_Admin_Controller(
                $c->get( Event_Repository_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Event_Setup_Action_Dispatcher::class )
            )
        );
        $container->alias( 'league_setup_event_admin_controller', League_Setup_Event_Admin_Controller::class );

        $container->set(
            League_Event_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Event_Admin_Controller(
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Service::class ),
                $c->get( Event_Query_Service_Interface::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Event_Action_Dispatcher::class )
            )
        );
        $container->alias( 'league_event_admin_controller', League_Event_Admin_Controller::class );

        $container->set(
            League_Constitution_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Constitution_Admin_Controller(
                $c->get( Event_Repository_Interface::class ),
                $c->get( Season_Service::class ),
                $c->get( Event_Query_Service_Interface::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Constitution_Action_Dispatcher::class )
            )
        );
        $container->alias( 'league_constitution_admin_controller', League_Constitution_Admin_Controller::class );

        $container->set(
            League_Schedule_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Schedule_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Admin_League_Schedule_Presenter::class ),
                $c->get( League_Schedule_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'league_schedule_admin_controller', League_Schedule_Admin_Controller::class );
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
                $c->get( Event_Query_Service_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'league_matches_admin_controller', League_Matches_Admin_Controller::class );

        $container->set(
            League_Match_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Match_Admin_Controller(
                $c->get( League_Service::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Team_Service::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'league_match_admin_controller', League_Match_Admin_Controller::class );

        $container->set(
            League_Standings_Admin_Controller::class,
            fn( Simple_Container $c ) => new League_Standings_Admin_Controller(
                $c->get( League_Service::class ),
                $c->get( League_Query_Service::class ),
                $c->get( League_Team_Action_Dispatcher::class ),
                $c->get( League_Match_Action_Dispatcher::class ),
                $c->get( League_Contact_Action_Dispatcher::class ),
                $c->get( Championship_Finals_Presenter_Interface::class ),
                $c->get( Admin_League_Matches_Presenter::class ),
                $c->get( Fixture_Detail_Service::class ),
                $c->get( Standings_Service::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'league_standings_admin_controller', League_Standings_Admin_Controller::class );

        $container->set(
            League_Team_Admin_Service::class,
            fn( Simple_Container $c ) => new League_Team_Admin_Service(
                $c->get( League_Service::class ),
                $c->get( Team_Service::class ),
                $c->get( Team_Repository_Interface::class )
            )
        );
        $container->alias( 'league_team_admin_service', League_Team_Admin_Service::class );

        $container->set(
            Teams_Admin_Controller::class,
            fn( Simple_Container $c ) => new Teams_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( League_Service::class ),
                $c->get( League_Team_Admin_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'teams_admin_controller', Teams_Admin_Controller::class );

        $container->set(
            Contact_Admin_Controller::class,
            fn( Simple_Container $c ) => new Contact_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( League_Service::class ),
                $c->get( Competition_Service::class ),
                $c->get( Tournament_Contact_Action_Dispatcher::class ),
                $c->get( League_Contact_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'contact_admin_controller', Contact_Admin_Controller::class );

        $container->set(
            Competition_Seasons_Admin_Controller::class,
            fn( Simple_Container $c ) => new Competition_Seasons_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( Season_Delete_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'competition_seasons_admin_controller', Competition_Seasons_Admin_Controller::class );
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
                $c->get( Tournament_Service::class ),
                $c->get( Club_Service::class ),
                $c->get( Competition_Service::class ),
                $c->get( Season_Service::class ),
                $c->get( Tournament_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'tournament_admin_controller', Tournament_Admin_Controller::class );

        $container->set(
            Tournament_Tournaments_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Tournaments_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( Competition_Service::class ),
                $c->get( Season_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'tournament_tournaments_admin_controller', Tournament_Tournaments_Admin_Controller::class );

        $container->set(
            Tournament_Competitions_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Competitions_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Index_Action_Dispatcher_Interface::class )
            )
        );
        $container->alias( 'tournament_competitions_admin_controller', Tournament_Competitions_Admin_Controller::class );

        $container->set(
            Tournament_Overview_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Overview_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( Tournament_Overview_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Admin_Entry_Link_Presenter::class )
            )
        );
        $container->alias( 'tournament_overview_admin_controller', Tournament_Overview_Admin_Controller::class );

        $container->set(
            Tournament_Setup_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Setup_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'tournament_setup_admin_controller', Tournament_Setup_Admin_Controller::class );

        $container->set(
            Tournament_Competition_Config_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Competition_Config_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( Competition_Service::class ),
                $c->get( Club_Service::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'tournament_competition_config_admin_controller', Tournament_Competition_Config_Admin_Controller::class );

        $container->set(
            Tournament_Plan_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Plan_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Admin_Plan_Presenter::class ),
            )
        );
        $container->alias( 'tournament_plan_admin_controller', Tournament_Plan_Admin_Controller::class );

        $container->set(
            Tournament_Event_Config_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Event_Config_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( Competition_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Event_Action_Dispatcher::class )
            )
        );

        $container->alias( 'tournament_event_config_admin_controller', Tournament_Event_Config_Admin_Controller::class );

        $container->set(
            Tournament_Team_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Team_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( League_Service::class ),
                $c->get( Team_Service::class ),
                $c->get( Club_Service::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Query_Service::class )
            )
        );
        $container->alias( 'tournament_team_admin_controller', Tournament_Team_Admin_Controller::class );

        $container->set(
            Tournament_Setup_Event_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Setup_Event_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( League_Service::class ),
                $c->get( Draw_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( League_Query_Service::class )
            )
        );
        $container->alias( 'tournament_setup_event_admin_controller', Tournament_Setup_Event_Admin_Controller::class );

        $container->alias( 'tournament_contact_admin_controller', Contact_Admin_Controller::class );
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
                $c->get( Tournament_Service::class ),
                $c->get( Tournament_Information_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'tournament_information_admin_controller', Tournament_Information_Admin_Controller::class );

        $container->set(
            Tournament_Fixtures_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Fixtures_Admin_Controller(
                $c->get( Tournament_Fixtures_Admin_Service::class ),
                $c->get( Draw_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class )
            )
        );
        $container->alias( 'tournament_fixtures_admin_controller', Tournament_Fixtures_Admin_Controller::class );

        $container->set(
            Tournament_Draw_Admin_Controller::class,
            fn( Simple_Container $c ) => new Tournament_Draw_Admin_Controller(
                $c->get( Tournament_Service::class ),
                $c->get( League_Service::class ),
                $c->get( Draw_Action_Dispatcher::class ),
                $c->get( Action_Guard_Interface::class ),
                $c->get( Championship_Finals_Presenter_Interface::class )
            )
        );
        $container->alias( 'tournament_draw_admin_controller', Tournament_Draw_Admin_Controller::class );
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
                $c,
                $c->get( Admin_Message_Service::class ),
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
        $app = $this->app;

        $container->set(
            Admin_Competition::class,
            fn( Simple_Container $c ) => new Admin_Competition(
                $c,
                $c->get( Admin_Message_Service::class ),
                $c->get( Admin_Action_Adapter::class ),
                $c->get( Admin_Screen_Presenter::class )
            )
        );
        $container->alias( 'admin_competition_screen', Admin_Competition::class );

        $this->register_standard_screen( $container, Admin_Club::class );
        $container->alias( 'admin_club_screen', Admin_Club::class );

        $this->register_standard_screen( $container, Admin_Finances::class );
        $container->alias( 'admin_finances_screen', Admin_Finances::class );

        $this->register_standard_screen( $container, Admin_Player::class );
        $container->alias( 'admin_player_screen', Admin_Player::class );

        $container->set(
            Admin_Event::class,
            fn( Simple_Container $c ) => new Admin_Event(
                $c,
                $c->get( Admin_Action_Adapter::class ),
                $c->get( Admin_Screen_Presenter::class )
            )
        );
        $container->alias( 'admin_event_screen', Admin_Event::class );

        $container->set(
            Admin_League::class,
            fn( Simple_Container $c ) => new Admin_League(
                $c->get( Admin_Message_Service::class ),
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
        $container->alias( 'admin_league_screen', Admin_League::class );

        $container->set(
            Admin_Cup::class,
            fn( Simple_Container $c ) => new Admin_Cup(
                $c->get( Admin_Message_Service::class ),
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
        $container->alias( 'admin_cup_screen', Admin_Cup::class );

        $container->set(
            Admin_Tournament::class,
            fn( Simple_Container $c ) => new Admin_Tournament(
                $c->get( Admin_Message_Service::class ),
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
        $container->alias( 'admin_tournament_screen', Admin_Tournament::class );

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
     * @throws LogicException If application instance is missing for Upgrade_Admin_Controller.
     *
     * @return void
     */
    private function register_admin_secondary_controllers( Simple_Container $container ): void {
        $app = $this->app;

        $container->set(
            Upgrade_Admin_Controller::class,
            fn( Simple_Container $c ) => new Upgrade_Admin_Controller(
                $app ?? throw new LogicException( 'RacketManager instance required for upgrade_admin_controller' ),
                $c->get( Action_Guard_Interface::class ),
            )
        );

        $container->set(
            Seasons_Admin_Controller::class,
            fn( Simple_Container $c ) => new Seasons_Admin_Controller(
                $c->get( Season_Service::class ),
                $c->get( Season_Action_Dispatcher::class ),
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
                $c->get( Club_Service::class ),
                $c->get( Competition_Service::class ),
                $c->get( Import_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
            )
        );

        $container->set(
            Championship_Admin_Controller::class,
            fn( Simple_Container $c ) => new Championship_Admin_Controller(
                $c->has_definition( Championship_Manager::class ) ? $c->get( Championship_Manager::class ) : null,
                $c->get( League_Service::class ),
                $c->get( Action_Guard_Interface::class ),
            )
        );

        $container->set(
            Index_Admin_Controller::class,
            fn( Simple_Container $c ) => new Index_Admin_Controller(
                $c->get( Competition_Service::class ),
                $c->get( Index_Action_Dispatcher_Interface::class ),
                $c->get( Action_Guard_Interface::class ),
            )
        );

        $container->set(
            Results_Checker_Tab_Handler::class,
            fn( Simple_Container $c ) => new Results_Checker_Tab_Handler(
                $c->get( Results_Checker_Repository_Interface::class ),
                $c->get( Results_Checker_Presenter::class ),
                $c->get( Competition_Service::class ),
                $c->get( Season_Service::class ),
                $c->get( Results_Checker_Action_Dispatcher_Interface::class ),
            )
        );

        $container->set(
            Results_Fixtures_Tab_Handler::class,
            fn( Simple_Container $c ) => new Results_Fixtures_Tab_Handler(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Admin_Results_Match_Presenter::class ),
                $c->get( Option_Service::class ),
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
        $app = $this->app;

        $container->set(
            Admin_Page_Router::class,
            function ( Simple_Container $c ) use ( $app ) {
                if ( null === $app ) {
                    throw new LogicException( 'Admin_Page_Router service requires a valid RacketManager application instance.' );
                }
                return new Admin_Page_Router(
                    $c,
                    $app,
                    $c->get( Admin_Screen_Presenter::class )
                );
            }
        );

        $container->set(
            Admin::class,
            function ( Simple_Container $c ) use ( $app ) {
                if ( null !== Admin::get_current_instance() ) {
                    return Admin::get_current_instance();
                }
                if ( null === $app ) {
                    throw new LogicException( 'Admin service requires a valid RacketManager application instance.' );
                }
                return new Admin(
                    $c,
                    $app,
                    $c->get( Admin_Page_Router::class ),
                    $c->has_definition( Asset_Manager::class ) ? $c->get( Asset_Manager::class ) : null,
                    $c->has_definition( Admin_Ajax_Controller::class ) ? $c->get( Admin_Ajax_Controller::class ) : null,
                    $c->has( League_Repository_Interface::class ) ? $c->get( League_Repository_Interface::class ) : null,
                    $c->has( Fixture_Repository_Interface::class ) ? $c->get( Fixture_Repository_Interface::class ) : null,
                    $c->has_definition( Ajax_Registry::class ) ? $c->get( Ajax_Registry::class ) : null,
                );
            }
        );
        $container->alias( 'admin', Admin::class );
    }
}
