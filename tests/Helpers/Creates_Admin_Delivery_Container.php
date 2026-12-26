<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Helpers;

use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Application\Competition\Ports\Competition_League_Setup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Config_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Command_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Finder_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Rating_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Reader_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Admin\Controllers\Tournament_Draw_Admin_Controller;
use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Maintenance_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Manager_Interface;
use Racketmanager\Admin\Admin_Player;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Team_Query_Interface;
use Racketmanager\Application\League\Ports\League_View_State_Interface;
use PHPUnit\Framework\MockObject\Exception;
use Racketmanager\Admin\Admin_Screens_Service_Provider;
use Racketmanager\Admin\Flash\Admin_Flash_Message_Store;
use Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter;
use Racketmanager\Admin\Presenters\Admin_Competition_Page_Presenter;
use Racketmanager\Admin\Presenters\Admin_Date_Presenter;
use Racketmanager\Admin\Presenters\Admin_Entry_Link_Presenter;
use Racketmanager\Admin\Presenters\Admin_League_Matches_Presenter;
use Racketmanager\Admin\Presenters\Admin_League_Schedule_Presenter;
use Racketmanager\Admin\Presenters\Admin_Plan_Presenter;
use Racketmanager\Admin\Presenters\Admin_Results_Match_Presenter;
use Racketmanager\Application\Admin\Commands\Club_Handler;
use Racketmanager\Application\Admin\Commands\Club_Player_Handler;
use Racketmanager\Application\Admin\Commands\Club_Role_Handler;
use Racketmanager\Application\Admin\Commands\Club_Team_Handler;
use Racketmanager\Application\Admin\Commands\Competition_Handler;
use Racketmanager\Application\Admin\Commands\Competition_Season_Handler;
use Racketmanager\Application\Admin\Commands\League_Constitution_Handler;
use Racketmanager\Application\Admin\Commands\League_Match_Handler;
use Racketmanager\Application\Admin\Commands\League_Setup_Handler;
use Racketmanager\Application\Admin\Commands\Results_Checker_Handler;
use Racketmanager\Application\Admin\Ports\Draw_Action_Handler_Interface;
use Racketmanager\Application\Admin\Ports\Import_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Index_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Options_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Results_Checker_Action_Dispatcher_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Club_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_League_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Selector_Interface;
use Racketmanager\Application\Competition\Ports\Event_League_Club_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Club_Team_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Constitution_Interface;
use Racketmanager\Application\Competition\Ports\Event_Match_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Primary_League_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Team_Roster_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Constitution_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Match_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Team_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Team_Order_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_League_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Player_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Club_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Player_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Fixture_Query_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Application\Finance\Commands\Action_Invoice_Handler;
use Racketmanager\Application\Finance\Commands\Generate_Charge_Invoices_Handler;
use Racketmanager\Application\Player\Commands\Create_Player_Handler;
use Racketmanager\Application\Player\Commands\Update_Player_Handler;
use Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Command_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Payment_Service_Interface;
use Racketmanager\Application\Tournament\Commands\Generate_Tournament_Bracket_Handler;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Finder_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Event_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Draw_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Fixture_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Plan_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Setup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Listing_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Scheduled_Tasks_Interface;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Flash_Error_Mapper;
use Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Presentation\Presenters\Invoice_Presenter;
use Racketmanager\Presentation\Presenters\Results_Checker_Presenter;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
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
use Racketmanager\Services\Admin\Player\Player_Action_Dispatcher;
use Racketmanager\Services\Admin\Player\Player_Error_Action_Dispatcher;
use Racketmanager\Services\Admin\Player\Player_Request_Action_Dispatcher;
use Racketmanager\Services\Admin\Result\Results_Checker_Action_Dispatcher;
use Racketmanager\Services\Admin\Season\Season_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Admin\Tournament\Tournament_Contact_Action_Dispatcher;
use Racketmanager\Services\Club_Service;
use Racketmanager\Application\Competition\Ports\Admin_Notification_Sender_Interface;
use Racketmanager\Services\Competition\Competition_Schedule_Service;
use Racketmanager\Services\Competition\Competition_Season_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Competition\Promotion_Relegation_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Fixture\Fixture_Detail_Service;
use Racketmanager\Services\Fixture\Fixture_Maintenance_Service;
use Racketmanager\Application\Fixture\Ports\Fixture_Relation_Loader_Interface;
use Racketmanager\Services\Fixture\Fixture_Relation_Loader;
use Racketmanager\Services\Fixture\Fixture_Relation_Lookup;
use Racketmanager\Services\Fixture\Fixture_Result_Manager;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Player\Ports\Player_Lookup_Interface;
use Racketmanager\Application\Player\Ports\Player_Directory_Interface;
use Racketmanager\Application\Player\Ports\Player_Competition_Roster_Interface;
use Racketmanager\Application\Player\Ports\Player_Error_Reader_Interface;
use Racketmanager\Application\Player\Ports\Player_Club_Association_Interface;
use Racketmanager\Application\Player\Ports\Player_Rating_Scheduler_Interface;
use Racketmanager\Application\Player\Ports\Player_Registration_Interface;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Result\Results_Checker_Manager;
use Racketmanager\Application\Competition\Ports\Season_Service_Interface;
use Racketmanager\Application\Admin\Ports\Admin_Message_Service_Interface;
use Racketmanager\Services\Season_Service;
use Racketmanager\Services\Standings\Standings_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\Validator\Competition_Config_Validator_Factory;
use Racketmanager\Services\Validator\Score_Validation_Service;
use Racketmanager\Application\Ports\View_Renderer_Interface;

trait Creates_Admin_Delivery_Container {

    /**
     * Creates a test admin delivery service container populated with the supplied service instances or suitable stubs.
     *
     * @param array<string, mixed> $services Optional service overrides keyed by container service identifier.
     * @param Action_Guard_Interface|null $guard Optional action guard instance to register in the container.
     * @param Admin_Redirector_Interface|null $redirector Optional admin redirector instance used by admin action services.
     * @param View_Renderer_Interface|null $renderer Optional view renderer instance to register in the container.
     * @param Admin_Flash_Message_Store|null $flash_store Optional flash message store used by admin message services.
     *
     * @return Simple_Container Configured container containing admin delivery services, repositories, presenters, and supporting dependencies.
     * @throws Exception Exception thrown if the container cannot be configured.
     */
    protected function create_admin_delivery_container(
        array $services = [],
        ?Action_Guard_Interface $guard = null,
        ?Admin_Redirector_Interface $redirector = null,
        ?View_Renderer_Interface $renderer = null,
        ?Admin_Flash_Message_Store $flash_store = null,
    ): Simple_Container {
        $container = new Simple_Container();

        $guard_instance       = $guard ?? $this->createStub( Action_Guard_Interface::class );
        $redirector_instance  = $redirector ?? $this->createStub( Admin_Redirector_Interface::class );
        $renderer_instance    = $renderer ?? $this->createStub( View_Renderer_Interface::class );
        $flash_store_instance = $flash_store ?? $this->createStub( Admin_Flash_Message_Store::class );

        $club_service         = $services['club_service'] ?? $this->createStub( Club_Service::class );
        $player_service       = $services['player_service'] ?? $this->createStub( Player_Service::class );
        $registration_service = $services['registration_service'] ?? $this->createStub( Registration_Service::class );
        $team_service         = $services['team_service'] ?? $this->createStub( Team_Service::class );
        $league_service       = $services['league_service'] ?? null;
        if ( null === $league_service ) {
            $league_service = $this->createStub( League_Service::class );
            $league_service->method( 'get_league' )->willReturnCallback(
                static fn( int|string $id ) => $GLOBALS['wp_stubs_leagues'][ (int) $id ] ?? null
            );
        }
        $standings_service    = $services['standings_service'] ?? $this->createStub( Standings_Service::class );
        $competition_service  = $services['competition_service'] ?? $this->createStub( Competition_Service::class );
        $finance_service      = $services['finance_service'] ?? $this->createStub( Finance_Service::class );
        $season_service       = $services['season_service'] ?? $this->createStub( Season_Service::class );
        $tournament_service   = $services['tournament_service'] ?? $this->createStub( Tournament_Service::class );
        $fixture_service      = $services['fixture_service'] ?? $this->createStub( Fixture_Service::class );
        $fixture_detail_serv  = $services['fixture_detail_service'] ?? $this->createStub( Fixture_Detail_Service::class );
        $fixture_maintenance  = $services['fixture_maintenance_service'] ?? $this->createStub( Fixture_Maintenance_Service::class );
        $fixture_repository   = $services['fixture_repository'] ?? $this->createStub( Fixture_Repository_Interface::class );
        $event_repo           = $services['event_repository'] ?? null;
        if ( null === $event_repo ) {
            $event_repo = $this->createStub( Event_Repository_Interface::class );
            $event_repo->method( 'find_by_id' )->willReturnCallback(
                static fn( int|string $id ) => $GLOBALS['wp_stubs_events'][ (int) $id ] ?? null
            );
        }
        $league_team_repo     = $services['league_team_repository'] ?? $this->createStub( League_Team_Repository_Interface::class );
        $league_repo          = $services['league_repository'] ?? $this->createStub( League_Repository_Interface::class );
        $team_repo            = $services['team_repository'] ?? $this->createStub( Team_Repository_Interface::class );
        $club_repo            = $services['club_repository'] ?? $this->createStub( Club_Repository_Interface::class );
        $player_repo          = $services['player_repository'] ?? $this->createStub( Player_Repository_Interface::class );
        $fixture_relation_ldr = $services['fixture_relation_loader'] ?? new Fixture_Relation_Loader( $league_repo );
        $fixture_link_srv     = $services['fixture_link_service'] ?? new \Racketmanager\Services\Fixture\Fixture_Link_Service();
        $score_validation     = $services['score_validation_service'] ?? $this->createStub( Score_Validation_Service::class );
        $fixture_result_mgr   = $services['fixture_result_manager'] ?? $this->createStub( Fixture_Result_Manager::class );

        $http_request         = $services['http_request'] ?? new Wp_Http_Request();
        $message_service      = $services['admin_message_service'] ?? new Admin_Message_Service( $flash_store_instance );
        $action_adapter       = $services['admin_action_adapter'] ?? new Admin_Action_Adapter( $message_service, $redirector_instance, $http_request, new Admin_Flash_Error_Mapper() );
        $screen_presenter     = $services['admin_screen_presenter'] ?? new Admin_Screen_Presenter( $renderer_instance, $message_service );

        $container->set( View_Renderer_Interface::class, fn() => $renderer_instance );
        $container->set( Http_Request_Interface::class, fn() => $http_request );
        $container->set( \Racketmanager\Application\Ports\Filter_Gateway_Interface::class, fn() => new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() );
        $container->alias( Wp_Http_Request::class, Http_Request_Interface::class );
        $container->set( Club_Query_Service_Interface::class, fn() => $club_service );
        $container->alias( \Racketmanager\Application\Club\Ports\Club_Command_Service_Interface::class, Club_Query_Service_Interface::class );
        $container->alias( \Racketmanager\Application\Club\Ports\Club_Role_Service_Interface::class, Club_Query_Service_Interface::class );
        $container->alias( \Racketmanager\Application\Club\Ports\Club_Authorization_Service_Interface::class, Club_Query_Service_Interface::class );
        $container->set( Player_Service::class, fn() => $player_service );
        $container->set( Registration_Service_Interface::class, fn() => $registration_service );
        $container->set( Team_Service_Interface::class, fn() => $team_service );
        $container->set( League_Service_Interface::class, fn() => $league_service );
        $container->set( Standings_Service_Interface::class, fn() => $standings_service );
        $container->set( Competition_Service::class, fn() => $competition_service );
        $container->set( Competition_Event_Reader_Interface::class, fn() => $competition_service );
        $container->set( Competition_Event_Removal_Interface::class, fn() => $competition_service );
        $container->set( Competition_Rating_Interface::class, fn() => $competition_service );
        $container->set( Competition_Event_Lookup_Interface::class, fn() => $competition_service );
        $container->set( Competition_Lookup_Interface::class, fn() => $competition_service );
        $container->set( Competition_Finder_Interface::class, fn() => $competition_service );
        $container->set( Competition_Event_Query_Interface::class, fn() => $competition_service );
        $container->set( Competition_Overview_Query_Interface::class, fn() => $competition_service );
        $container->set( Competition_Participant_Query_Interface::class, fn() => $competition_service );
        $container->set( Competition_Config_Interface::class, fn() => $competition_service );
        $container->set( Competition_Season_Command_Interface::class, fn() => $competition_service );
        $container->set( Competition_League_Setup_Interface::class, fn() => $competition_service );
        $container->set( Finance_Service::class, fn() => $finance_service );
        $container->alias( Invoice_Query_Service_Interface::class, Finance_Service::class );
        $container->alias( Invoice_Command_Service_Interface::class, Finance_Service::class );
        $container->alias( Charge_Service_Interface::class, Finance_Service::class );
        $container->alias( Payment_Service_Interface::class, Finance_Service::class );
        $container->set( Season_Service::class, fn() => $season_service );
        $container->set( Tournament_Lookup_Interface::class, fn() => $tournament_service );
        $container->set( Tournament_Finder_Interface::class, fn() => $tournament_service );
        $container->set( Tournament_Overview_Query_Interface::class, fn() => $tournament_service );
        $container->set( Tournament_Event_Query_Interface::class, fn() => $tournament_service );
        $container->set( Tournament_Draw_Query_Interface::class, fn() => $tournament_service );
        $container->set( Tournament_Player_Query_Interface::class, fn() => $tournament_service );
        $container->set( Tournament_Fixture_Query_Interface::class, fn() => $tournament_service );
        $container->set( Tournament_Scheduled_Tasks_Interface::class, fn() => $tournament_service );
        $container->set( Tournament_Plan_Interface::class, fn() => $tournament_service );
        $container->set( Tournament_Setup_Interface::class, fn() => $tournament_service );
        $container->set( Tournament_Listing_Interface::class, fn() => $tournament_service );
        $container->set( Fixture_Service_Interface::class, fn() => $fixture_service );
        $container->set( Fixture_Detail_Service_Interface::class, fn() => $fixture_detail_serv );
        $container->set( Fixture_Maintenance_Service_Interface::class, fn() => $fixture_maintenance );

        $container->set( Fixture_Repository_Interface::class, fn() => $fixture_repository );
        $container->set( Event_Repository_Interface::class, fn() => $event_repo );
        $container->set( Admin_League_Schedule_Presenter::class, fn() => $services['admin_league_schedule_presenter'] ?? new Admin_League_Schedule_Presenter() );
        $container->set( \Racketmanager\Application\Ports\Option_Gateway_Interface::class, fn() => new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() );
        $container->set( Admin_Date_Presenter::class, fn() => $services['admin_date_presenter'] ?? new Admin_Date_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() ) );
        $container->set( Admin_League_Matches_Presenter::class, fn( Simple_Container $c ) => $services['admin_league_matches_presenter'] ?? new Admin_League_Matches_Presenter( $c->get( Admin_Date_Presenter::class ) ) );
        $container->set( Player_Repository_Interface::class, fn() => $player_repo );
        $container->set( Fixture_Relation_Loader::class, fn() => $fixture_relation_ldr );
        $container->set( Fixture_Link_Service_Interface::class, fn() => $fixture_link_srv );
        $container->set(
            Admin_Plan_Presenter::class,
            fn( Simple_Container $c ) => $services['admin_plan_presenter'] ?? new Admin_Plan_Presenter(
                $c->get( Fixture_Detail_Service_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Fixture_Relation_Loader::class ),
            )
        );
        $container->set( Admin_Entry_Link_Presenter::class, fn() => $services['admin_entry_link_presenter'] ?? new Admin_Entry_Link_Presenter() );
        $container->set( League_Team_Repository_Interface::class, fn() => $league_team_repo );
        $container->set( League_Repository_Interface::class, fn() => $league_repo );
        $container->set( Team_Repository_Interface::class, fn() => $team_repo );
        $container->set( Club_Repository_Interface::class, fn() => $club_repo );
        $container->set(
            League_Query_Service::class,
            fn( Simple_Container $c ) => $services['league_query_service'] ?? new League_Query_Service(
                $c->get( League_Repository_Interface::class ),
                fn() => $c->get( Fixture_Repository_Interface::class ),
                fn() => $services['rubber_repository'] ?? $this->createStub( Rubber_Repository_Interface::class ),
                fn() => $services['team_repository'] ?? $this->createStub( Team_Repository_Interface::class ),
                fn() => $c->get( League_Team_Repository_Interface::class ),
                fn() => $services['club_repository'] ?? $this->createStub( Club_Repository_Interface::class ),
                fn() => $services['player_repository'] ?? $this->createStub( Player_Repository_Interface::class ),
                fn() => $services['fixture_lookup'] ?? new Fixture_Relation_Lookup( $c->get( Fixture_Repository_Interface::class ), $c->get( Fixture_Relation_Loader::class ) ),
            )
        );
        $container->set(
            Event_Query_Service::class,
            fn( Simple_Container $c ) => $services['event_query_service'] ?? new Event_Query_Service(
                $c->get( Event_Repository_Interface::class ),
                fn() => $c->get( Fixture_Repository_Interface::class ),
                fn() => $services['rubber_repository'] ?? $this->createStub( Rubber_Repository_Interface::class ),
                fn() => $c->get( League_Repository_Interface::class ),
                fn() => $services['team_repository'] ?? $this->createStub( Team_Repository_Interface::class ),
                fn() => $services['club_repository'] ?? $this->createStub( Club_Repository_Interface::class ),
                fn() => $services['player_repository'] ?? $this->createStub( Player_Repository_Interface::class ),
                fn() => $services['fixture_lookup'] ?? new Fixture_Relation_Lookup( $c->get( Fixture_Repository_Interface::class ), $c->get( Fixture_Relation_Loader::class ) ),
            )
        );
        $container->set( Score_Validation_Service::class, fn() => $score_validation );
        $container->set( Fixture_Result_Manager_Interface::class, fn() => $fixture_result_mgr );

        $container->set( Admin_Message_Service::class, fn() => $message_service );
        $container->set( Admin_Action_Adapter::class, fn() => $action_adapter );
        $container->set( Admin_Screen_Presenter::class, fn() => $screen_presenter );
        $container->set( Action_Guard_Interface::class, fn() => $guard_instance );
        $container->set( Admin_Competition_Page_Presenter::class, fn() => $services['admin_competition_page_presenter'] ?? new Admin_Competition_Page_Presenter( $competition_service, $competition_service, $club_service, $season_service, $finance_service, new \Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ), new \Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ), new \Racketmanager\Admin\Presenters\Season_Modify_Form_Builder() ) );
        if ( ! array_key_exists( 'admin_results_match_presenter', $services ) || false !== $services['admin_results_match_presenter'] ) {
            $container->set( Admin_Results_Match_Presenter::class, fn() => $services['admin_results_match_presenter'] ?? new Admin_Results_Match_Presenter( new Admin_Date_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() ), $this->createStub( League_Repository_Interface::class ) ) );
        }

        $container->set( League_Contact_Action_Dispatcher::class, fn() => $services['league_contact_action_dispatcher'] ?? new League_Contact_Action_Dispatcher( $league_service, $competition_service, $guard_instance, $services['competition_notification_service'] ?? $this->createStub( Admin_Notification_Sender_Interface::class ) ) );
        $container->set( League_Setup_Action_Dispatcher::class, fn() => $services['league_setup_action_dispatcher'] ?? new League_Setup_Action_Dispatcher( $competition_service, $guard_instance, $event_repo, $services['league_setup_handler'] ?? new League_Setup_Handler( $competition_service, $event_repo ) ) );
        $container->set( Event_Setup_Action_Dispatcher::class, fn() => $services['event_setup_action_dispatcher'] ?? new Event_Setup_Action_Dispatcher( $competition_service, $guard_instance, $event_repo ) );
        $container->set( Season_Delete_Action_Dispatcher::class, fn() => $services['season_delete_action_dispatcher'] ?? new Season_Delete_Action_Dispatcher( $competition_service, $guard_instance ) );
        $container->set( League_Team_Action_Dispatcher::class, fn( Simple_Container $c ) => $services['league_team_action_dispatcher'] ?? new League_Team_Action_Dispatcher( $league_service, $guard_instance, $standings_service, team_repository: $c->get( Team_Repository_Interface::class ) ) );
        $container->set( League_Match_Action_Dispatcher::class, fn( Simple_Container $c ) => $services['league_match_action_dispatcher'] ?? new League_Match_Action_Dispatcher( $guard_instance, commands: $services['league_match_handler'] ?? new League_Match_Handler( $fixture_repository, $fixture_maintenance, $fixture_result_mgr, $fixture_service, $c->get( League_Query_Service::class ) ), league_repository: $league_repo ) );
        $container->set( League_Constitution_Action_Dispatcher::class, fn() => $services['league_constitution_action_dispatcher'] ?? new League_Constitution_Action_Dispatcher( $guard_instance, $league_team_repo, $league_service, $services['competition_league_schedule_service'] ?? $this->createStub( \Racketmanager\Services\Competition\League_Schedule_Service::class ), $league_repo, $event_repo, $services['team_repository'] ?? $this->createStub( Team_Repository_Interface::class ), $services['promotion_relegation_service'] ?? $this->createStub( Promotion_Relegation_Service::class ), commands: $services['league_constitution_handler'] ?? new League_Constitution_Handler( $league_team_repo, $league_service, $services['competition_league_schedule_service'] ?? $this->createStub( \Racketmanager\Services\Competition\League_Schedule_Service::class ), $league_repo, $event_repo, $services['team_repository'] ?? $this->createStub( Team_Repository_Interface::class ), $services['promotion_relegation_service'] ?? $this->createStub( Promotion_Relegation_Service::class ) ) ) );
        $container->set( League_Event_Action_Dispatcher::class, fn( Simple_Container $c ) => $services['league_event_action_dispatcher'] ?? new League_Event_Action_Dispatcher( $league_service, $guard_instance, $c->get( League_Query_Service::class ) ) );
        $container->set(
            League_Schedule_Action_Dispatcher::class,
            fn( Simple_Container $c ) => $services['league_schedule_action_dispatcher'] ?? new League_Schedule_Action_Dispatcher(
                $services['league_schedule_service'] ?? new League_Schedule_Service(
                    $fixture_maintenance,
                    $services['competition_schedule_service'] ?? $this->createStub( Competition_Schedule_Service::class ),
                    $event_repo,
                    $league_repo,
                    $league_team_repo,
                    $services['event_query_service'] ?? $this->createStub( Event_Query_Service::class ),
                    $c->get( League_Query_Service::class )
                ),
                $guard_instance
            )
        );

        $container->set( Club_Action_Dispatcher::class, fn() => $services['club_action_dispatcher'] ?? new Club_Action_Dispatcher( $guard_instance, $services['club_handler'] ?? new Club_Handler( $club_service, $club_service, $player_service ) ) );
        $container->set( Club_Player_Action_Dispatcher::class, fn() => $services['club_player_action_dispatcher'] ?? new Club_Player_Action_Dispatcher( $registration_service, $player_service, $guard_instance, $services['club_player_handler'] ?? new Club_Player_Handler( $registration_service, $player_service ) ) );
        $container->set( Club_Team_Action_Dispatcher::class, fn() => $services['club_team_action_dispatcher'] ?? new Club_Team_Action_Dispatcher( $club_service, $team_service, $guard_instance, $services['club_team_handler'] ?? new Club_Team_Handler( $club_service, $team_service ) ) );
        $container->set( Club_Role_Action_Dispatcher::class, fn() => $services['club_role_action_dispatcher'] ?? new Club_Role_Action_Dispatcher( $club_service, $guard_instance, $services['club_role_handler'] ?? new Club_Role_Handler( $club_service ) ) );
        $container->set( Season_Action_Dispatcher::class, fn() => $services['season_action_dispatcher'] ?? new Season_Action_Dispatcher( $season_service, $guard_instance ) );

        $competition_season_service = $services['competition_season_service'] ?? new Competition_Season_Service( new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ), $league_team_repo, $this->createStub( Club_Repository_Interface::class ), $event_repo, $league_repo );
        $container->set( Competition_Season_Service_Interface::class, fn() => $competition_season_service );
        $validator_factory          = $services['competition_config_validator_factory'] ?? new Competition_Config_Validator_Factory( $competition_service );
        $container->set( Competition_Config_Validator_Factory_Interface::class, fn() => $validator_factory );
        $container->alias( Competition_Config_Validator_Factory::class, Competition_Config_Validator_Factory_Interface::class );

        $container->set( Competition_Season_Handler::class, fn() => $services['competition_season_handler'] ?? new Competition_Season_Handler( $competition_service, $finance_service, $competition_season_service, $event_repo, $validator_factory, new \Racketmanager\Infrastructure\Wordpress\Wp_Scheduler(), new \Racketmanager\Tests\Support\Null_Logger(), new \Racketmanager\Tests\Support\Passthrough_Transaction_Manager() ) );
        $container->set( Competition_Action_Dispatcher::class, fn() => $services['competition_action_dispatcher'] ?? new Competition_Action_Dispatcher( $competition_service, $guard_instance, $event_repo, $services['competition_handler'] ?? new Competition_Handler( $competition_service, $competition_service, $event_repo ) ) );
        $container->set( Competition_Season_Action_Dispatcher::class, fn( Simple_Container $c ) => $services['competition_season_action_dispatcher'] ?? new Competition_Season_Action_Dispatcher( $competition_service, $finance_service, $guard_instance, $competition_season_service, $event_repo, commands: $c->get( Competition_Season_Handler::class ) ) );
        $container->set( Event_Action_Dispatcher::class, fn( Simple_Container $c ) => $services['event_action_dispatcher'] ?? new Event_Action_Dispatcher( $competition_service, $services['competition_season_service'] ?? $this->createStub( Competition_Season_Service::class ), $guard_instance, $services['event_repository'] ?? $this->createStub( Event_Repository_Interface::class ), $league_service, $services['event_query_service'] ?? $c->get( Event_Query_Service::class ) ) );
        $container->set( Finance_Charge_Action_Dispatcher::class, fn() => $services['finance_charge_action_dispatcher'] ?? new Finance_Charge_Action_Dispatcher( $finance_service, $guard_instance, $services['generate_charge_invoices_handler'] ?? new Generate_Charge_Invoices_Handler( $finance_service ) ) );
        $container->set( Finance_Invoice_Action_Dispatcher::class, fn() => $services['finance_invoice_action_dispatcher'] ?? new Finance_Invoice_Action_Dispatcher( $finance_service, $guard_instance, $services['action_invoice_handler'] ?? new Action_Invoice_Handler( $finance_service ), $services['set_invoice_status_handler'] ?? $this->createStub( \Racketmanager\Application\Finance\Commands\Set_Invoice_Status_Handler::class ) ) );
        $container->set( Player_Action_Dispatcher::class, fn() => $services['player_action_dispatcher'] ?? new Player_Action_Dispatcher( $player_service, $guard_instance, $services['update_player_handler'] ?? new Update_Player_Handler( $player_service ), $services['create_player_handler'] ?? new Create_Player_Handler( $player_service ) ) );
        $container->set( Player_Error_Action_Dispatcher::class, fn() => $services['player_error_action_dispatcher'] ?? new Player_Error_Action_Dispatcher( $player_service, $guard_instance ) );
        $container->set( Player_Request_Action_Dispatcher::class, fn() => $services['player_request_action_dispatcher'] ?? new Player_Request_Action_Dispatcher( $registration_service, $guard_instance ) );

        $draw_action_handler = $services['draw_action_handler'] ?? $this->createStub( Draw_Action_Handler_Interface::class );
        $container->set( Cup_Setup_Action_Dispatcher::class, fn() => $services['cup_setup_action_dispatcher'] ?? new Cup_Setup_Action_Dispatcher( $competition_service, $guard_instance, $services['generate_tournament_bracket_handler'] ?? new Generate_Tournament_Bracket_Handler( $draw_action_handler ) ) );
        $container->set( Cup_Plan_Action_Dispatcher::class, fn() => $services['cup_plan_action_dispatcher'] ?? new Cup_Plan_Action_Dispatcher( $competition_service, $guard_instance ) );
        $container->set( Draw_Action_Dispatcher::class, fn() => $services['draw_action_dispatcher'] ?? new Draw_Action_Dispatcher( $draw_action_handler, $guard_instance, $services['generate_tournament_bracket_handler'] ?? new Generate_Tournament_Bracket_Handler( $draw_action_handler ) ) );

        $container->set(
            Tournament_Contact_Action_Dispatcher::class,
            fn() => $services['tournament_contact_action_dispatcher'] ?? new Tournament_Contact_Action_Dispatcher(
                $tournament_service,
                $guard_instance
            )
        );

        $container->set(
            Import_Action_Dispatcher::class,
            fn( Simple_Container $c ) => $services['import_action_dispatcher'] ?? new Import_Action_Dispatcher(
                $guard_instance,
                $this->createStub( Fixture_Service::class ),
                $player_service,
                $registration_service,
                $league_team_repo,
                $standings_service,
                $c->get( League_Query_Service::class ),
                $team_service,
                $league_repo
            )
        );
        $container->set( Index_Action_Dispatcher::class, fn() => $services['index_action_dispatcher'] ?? new Index_Action_Dispatcher( $competition_service, $guard_instance ) );
        $option_service = $services['option_service'] ?? $this->createStub( Option_Service::class );
        $container->set( Option_Service::class, fn() => $option_service );
        $container->set( Options_Action_Dispatcher::class, fn() => $services['options_action_dispatcher'] ?? new Options_Action_Dispatcher( $guard_instance, $option_service ) );
        $results_checker_mgr  = $services['results_checker_manager'] ?? $this->createStub( Results_Checker_Manager::class );
        $results_checker_repo = $services['results_checker_repository'] ?? $this->createStub( Results_Checker_Repository_Interface::class );
        $container->set( Results_Checker_Repository_Interface::class, fn() => $results_checker_repo );
        $container->set( Results_Checker_Action_Dispatcher::class, fn() => $services['results_checker_action_dispatcher'] ?? new Results_Checker_Action_Dispatcher( $results_checker_mgr, $results_checker_repo, $guard_instance, $services['results_checker_handler'] ?? new Results_Checker_Handler( $results_checker_mgr, $results_checker_repo ) ) );
        new Admin_Screens_Service_Provider()->register( $container );
        $container->set(
            Admin_Championship_Finals_Presenter::class,
            fn( Simple_Container $c ) => $services['admin_championship_finals_presenter'] ?? new Admin_Championship_Finals_Presenter(
                $c->get( Admin_Date_Presenter::class ),
                $services['manage_url_resolver'] ?? ( $c->has( \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface::class )
                    ? $c->get( \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface::class )
                    : new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver( new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper(), null, false ) )
            )
        );
        if ( isset( $services['admin_player_screen'] ) ) {
            $container->set( Admin_Player::class, fn() => $services['admin_player_screen'] );
        }
        if ( ! array_key_exists( 'results_checker_presenter', $services ) || false !== $services['results_checker_presenter'] ) {
            $container->set( Results_Checker_Presenter::class, fn() => $services['results_checker_presenter'] ?? $this->createStub( Results_Checker_Presenter::class ) );
        }
        $container->set( Invoice_Presenter::class, fn() => $services['invoice_presenter'] ?? new Invoice_Presenter() );

        $container->alias( Results_Checker_Action_Dispatcher_Interface::class, Results_Checker_Action_Dispatcher::class );
        $container->alias( Import_Action_Dispatcher_Interface::class, Import_Action_Dispatcher::class );
        $container->alias( Options_Action_Dispatcher_Interface::class, Options_Action_Dispatcher::class );
        $container->alias( Club_Service::class, Club_Query_Service_Interface::class );
        $container->alias( Season_Service_Interface::class, Season_Service::class );
        $container->alias( Admin_Message_Service_Interface::class, Admin_Message_Service::class );
        $container->alias( Competition_Service::class, Competition_Event_Removal_Interface::class );
        $container->alias( League_Service::class, League_Service_Interface::class );
        $container->alias( Tournament_Service::class, Tournament_Lookup_Interface::class );
        $container->alias( Event_Season_Club_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_League_Reader_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Selector_Interface::class, Event_Query_Service::class );
        $container->alias( Event_League_Club_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Club_Team_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Constitution_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Match_Reader_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Primary_League_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Team_Roster_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Constitution_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Match_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Team_Reader_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Team_Order_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_League_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Player_Reader_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Club_Reader_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Player_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Fixture_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Tournament_Service::class, Tournament_Finder_Interface::class );
        $container->alias( Tournament_Service::class, Tournament_Overview_Query_Interface::class );
        $container->alias( Tournament_Service::class, Tournament_Event_Query_Interface::class );
        $container->alias( Tournament_Service::class, Tournament_Draw_Query_Interface::class );
        $container->alias( Tournament_Service::class, Tournament_Player_Query_Interface::class );
        $container->alias( Tournament_Service::class, Tournament_Fixture_Query_Interface::class );
        $container->alias( Competition_Season_Service::class, Competition_Season_Service_Interface::class );
        $container->alias( Index_Action_Dispatcher_Interface::class, Index_Action_Dispatcher::class );
        foreach ( glob( dirname( __DIR__, 2 ) . '/src/php/Services/Admin/*/*_Action_Dispatcher.php' ) as $file ) {
            $dispatcher = 'Racketmanager\\Services\\Admin\\' . basename( dirname( $file ) ) . '\\' . basename( $file, '.php' );
            if ( $container->has_definition( $dispatcher ) ) {
                $port = 'Racketmanager\\Application\\Admin\\Ports\\' . basename( $file, '.php' ) . '_Interface';
                $container->alias( $port, $dispatcher );
            }
        }
        $container->alias( Team_Service::class, Team_Service_Interface::class );
        $container->alias( Registration_Service::class, Registration_Service_Interface::class );
        $container->alias( League_Match_Query_Interface::class, League_Query_Service::class );
        $container->alias( League_Team_Query_Interface::class, League_Query_Service::class );
        $container->set(
            \Racketmanager\Application\League\Ports\League_Season_Entry_Count_Interface::class,
            fn() => new \Racketmanager\Application\League\Queries\Get_League_Season_Entry_Count_Handler( $league_repo )
        );
        $container->set(
            \Racketmanager\Domain\Ports\Clock_Interface::class,
            fn() => new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );
        $container->set(
            \Racketmanager\Application\League\Ports\League_Season_Match_Count_Interface::class,
            fn() => new \Racketmanager\Application\League\Queries\Get_League_Season_Match_Count_Handler( $league_repo )
        );
        $container->alias( League_View_State_Interface::class, League_Query_Service::class );
        $standings_reader = $this->createStub( \Racketmanager\Application\League\Ports\League_Standings_Reader_Interface::class );
        $container->set( \Racketmanager\Application\League\Ports\League_Standings_Reader_Interface::class, fn() => $standings_reader );
        $container->alias( Fixture_Detail_Service::class, Fixture_Detail_Service_Interface::class );
        $container->set( Fixture_Relation_Loader::class, fn() => $fixture_relation_ldr );
        $container->alias( Fixture_Relation_Loader_Interface::class, Fixture_Relation_Loader::class );
        $container->set( Fixture_Link_Service_Interface::class, fn() => $fixture_link_srv );
        $container->alias( Player_Reader_Interface::class, Player_Service::class );
        $container->alias( Player_Lookup_Interface::class, Player_Service::class );
        $container->alias( Player_Directory_Interface::class, Player_Service::class );
        $container->alias( Player_Competition_Roster_Interface::class, Player_Service::class );
        $container->alias( Player_Error_Reader_Interface::class, Player_Service::class );
        $container->alias( Player_Club_Association_Interface::class, Player_Service::class );
        $container->alias( Player_Rating_Scheduler_Interface::class, Player_Service::class );
        $container->alias( Player_Registration_Interface::class, Player_Service::class );
        $container->alias( Standings_Service::class, Standings_Service_Interface::class );
        $container->alias( \Racketmanager\Application\Admin\Ports\Tournament_Draw_Admin_Controller_Interface::class, Tournament_Draw_Admin_Controller::class );
        if ( array_key_exists( 'admin_results_match_presenter', $services ) && false === $services['admin_results_match_presenter'] ) {
            $container->remove( Admin_Results_Match_Presenter::class );
        }
        if ( array_key_exists( 'results_checker_presenter', $services ) && false === $services['results_checker_presenter'] ) {
            $container->remove( Results_Checker_Presenter::class );
        }
        if ( array_key_exists( 'admin_screen_presenter', $services ) && false === $services['admin_screen_presenter'] ) {
            $container->remove( Admin_Screen_Presenter::class );
        }
        if ( array_key_exists( 'results_checker_action_dispatcher', $services ) && false === $services['results_checker_action_dispatcher'] ) {
            $container->remove( Results_Checker_Action_Dispatcher_Interface::class );
        }
        if ( array_key_exists( 'import_action_dispatcher', $services ) && false === $services['import_action_dispatcher'] ) {
            $container->remove( Import_Action_Dispatcher_Interface::class );
        }
        if ( array_key_exists( 'index_action_dispatcher', $services ) && false === $services['index_action_dispatcher'] ) {
            $container->remove( Index_Action_Dispatcher_Interface::class );
        }

        $container->set(
            \Racketmanager\Services\Admin\League_Team_Admin_Service::class,
            fn( Simple_Container $c ) => new \Racketmanager\Services\Admin\League_Team_Admin_Service(
                $c->get( League_Service_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $services['team_repository'] ?? $this->createStub( Team_Repository_Interface::class )
            )
        );
        $container->alias( \Racketmanager\Application\League\Ports\League_Team_Admin_Service_Interface::class, \Racketmanager\Services\Admin\League_Team_Admin_Service::class );

        foreach ( $services as $id => $service ) {
            if ( ! is_string( $id ) || ! is_object( $service ) ) {
                continue;
            }
            if ( class_exists( $id ) || interface_exists( $id ) ) {
                $container->set( $id, fn() => $service );
            }
            if ( $service instanceof \Racketmanager\Application\Tournament\Ports\Championship_Manager_Interface ) {
                $container->set( \Racketmanager\Application\Tournament\Ports\Championship_Manager_Interface::class, fn() => $service );
            }
            $types = array_merge( array( $service::class ), array_values( class_parents( $service ) ), array_values( class_implements( $service ) ) );
            foreach ( $types as $type ) {
                if ( $container->has_definition( $type ) ) {
                    $container->set( $type, fn() => $service );
                }
            }
        }

        return $container;
    }
}
