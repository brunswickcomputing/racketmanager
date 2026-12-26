<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Container\Providers;

use Racketmanager\Services\Finance_Service;
use Racketmanager\Application\Ports\Payment_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Application\Ports\Event_Dispatcher_Interface;
use Racketmanager\Application\Ports\Current_Post_Interface;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Transaction_Manager_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Player\Ports\Player_Competition_Roster_Interface;
use Racketmanager\Application\Player\Ports\Player_Club_Association_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Finder_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Rating_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Config_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Command_Interface;
use Racketmanager\Application\Competition\Ports\Competition_League_Setup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Event_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Finder_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Draw_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Fixture_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Scheduled_Tasks_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Plan_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Setup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Listing_Interface;
use Racketmanager\Application\Club\Ports\Club_Command_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Authorization_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Commands\Submit_Cup_Entry_Handler;
use Racketmanager\Application\Competition\Commands\Submit_Club_Entry_Authorizer;
use Racketmanager\Application\Competition\Commands\Submit_League_Entry_Handler;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Selector_Interface;
use Racketmanager\Application\Competition\Ports\Event_League_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Match_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Team_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Player_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Club_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Event_Constitution_Interface;
use Racketmanager\Application\Competition\Ports\Event_Primary_League_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_League_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Match_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Fixture_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Player_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Team_Roster_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Club_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Team_Order_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Club_Team_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_League_Club_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Constitution_Query_Interface;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Competition\Queries\Resolve_Valid_Target_Season;
use Racketmanager\Application\Competition\Queries\Get_Competition_Clubs_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Dropdown_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Events_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Overview_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Payment_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Players_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Teams_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Winners_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competitions_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Clubs_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Draw_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Dropdown_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Matches_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Partner_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Players_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Standings_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Team_Matches_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Teams_Handler;
use Racketmanager\Application\Event\Queries\Get_Team_Order_Players_Handler;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Manager_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Season_Entry_Count_Interface;
use Racketmanager\Application\League\Queries\Get_League_Season_Entry_Count_Handler;
use Racketmanager\Application\League\Queries\Get_League_Season_Match_Count_Handler;
use Racketmanager\Application\League\Ports\League_Season_Match_Count_Interface;
use Racketmanager\Application\League\Ports\League_Team_Query_Interface;
use Racketmanager\Application\League\Ports\League_View_State_Interface;
use Racketmanager\Application\League\Ports\League_Schedule_Service_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\League\Ports\League_Notifier_Interface;
use Racketmanager\Application\League\Ports\Promotion_Relegation_Service_Interface;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Application\League\Listeners\League_Team_Withdrawn_Listener;
use Racketmanager\Application\League\Queries\Get_League_Archive_Handler;
use Racketmanager\Application\League\Queries\Get_League_Championship_Handler;
use Racketmanager\Application\League\Queries\Get_League_Crosstable_Handler;
use Racketmanager\Application\League\Queries\Get_League_Last_Five_Handler;
use Racketmanager\Application\League\Queries\Get_League_Match_Dropdown_Handler;
use Racketmanager\Application\League\Queries\Get_League_Matches_Handler;
use Racketmanager\Application\League\Queries\Get_League_Players_Handler;
use Racketmanager\Application\League\Queries\Get_League_Season_Dropdown_Handler;
use Racketmanager\Application\League\Queries\Get_League_Standings_Handler;
use Racketmanager\Application\League\Queries\Get_League_Teams_Handler;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\Logger_Interface;
use Racketmanager\Application\Player\Ports\Player_Query_Service_Interface;
use Racketmanager\Services\Player_Service;
use Racketmanager\Application\Player\Ports\Player_Stats_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Application\Tournament\Commands\Create_Tournament_Payment_Handler;
use Racketmanager\Application\Tournament\Commands\Generate_Tournament_Bracket_Handler;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Entry_Handler;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Partner_Handler;
use Racketmanager\Application\Tournament\Commands\Withdraw_Tournament_Entry_Handler;
use Racketmanager\Application\Tournament\Listeners\Tournament_Entry_Accepted_Listener;
use Racketmanager\Application\Tournament\Listeners\Tournament_Entry_Audit_Listener;
use Racketmanager\Application\Tournament\Listeners\Tournament_Entry_Withdrawn_Listener;
use Racketmanager\Application\Tournament\Listeners\Tournament_Partner_Removed_Listener;
use Racketmanager\Application\Competition\Listeners\Competition_Entry_Notification_Listener;
use Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Partner_Removed_Email_Handler;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Payment_Receipt_Email_Handler;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Pending_Entry_Email_Handler;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Unpaid_Entry_Email_Handler;
use Racketmanager\Application\Tournament\Ports\Tournament_Notification_Mailer_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Submitted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Withdrawn_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\League\Events\League_Team_Withdrawn_Event;
use Racketmanager\Application\Tournament\Queries\Get_Latest_Tournament_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Order_Of_Play_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Draws_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Events_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Match_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Matches_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Overview_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Players_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Winners_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Withdrawal_Handler;
use Racketmanager\Domain\Competition\Scheduling\Competition_Scheduler;
use Racketmanager\Domain\Competition\Scheduling\Round_Robin_Scheduler;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Mail\Tournament_Notification_Mailer;
use Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Repositories\Competition_Repository;
use Racketmanager\Repositories\Event_Repository;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Team_Fixture_Lock_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Season\Ports\Season_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Repositories\League_Repository;
use Racketmanager\Repositories\League_Team_Repository;
use Racketmanager\Repositories\Tournament_Entry_Repository;
use Racketmanager\Repositories\Tournament_Repository;
use Racketmanager\Services\Admin\Championship_Admin_Service;
use Racketmanager\Application\Tournament\Ports\Championship_Manager_Interface;
use Racketmanager\Services\Championship_Manager;
use Racketmanager\Services\Competition\Competition_Notification_Service;
use Racketmanager\Infrastructure\Wordpress\Notifications\Competition_Notification_Service_League_Notifier;
use Racketmanager\Services\Competition\Competition_Schedule_Service;
use Racketmanager\Services\Competition\Competition_Season_Service;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition\Knockout_Progression_Service;
use Racketmanager\Services\Competition\Championship_League_Repository;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Competition\League_Schedule_Service as Competition_League_Schedule_Service;
use Racketmanager\Services\Competition\Promotion_Relegation_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Fixture\Fixture_Relation_Lookup;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Result_Service;
use Racketmanager\Services\Standings\Standings_Service;
use Racketmanager\Services\Tournament_Service;
use wpdb;

/**
 * Service provider for Competition, Event, League, and Tournament bounded context.
 */
final readonly class Competition_Service_Provider implements Service_Provider_Interface {
    /**
     * Registers competition-related repositories, query services, scheduling services, and aliases in the container.
     *
     * @param Simple_Container $container Dependency injection container to configure.
     *
     * @return void
     */
    public function register( Simple_Container $container ): void {
        $this->register_repositories( $container );
        $this->register_query_and_schedule_services( $container );
        $this->register_competition_and_league_services( $container );
        $this->register_tournament_and_entry_services( $container );
        $this->register_event_listeners( $container );
        $this->register_competition_query_handlers( $container );
        $this->register_league_query_handlers( $container );
        $this->register_tournament_query_handlers( $container );
        $this->register_event_query_handlers( $container );
        $this->register_command_handlers( $container );
        $this->register_controllers_and_adapters( $container );
    }

    /**
     * Registers repository services and aliases in the container.
     *
     * @param Simple_Container $container Container used to define repository services and aliases.
     *
     * @return void
     */
    private function register_repositories( Simple_Container $container ): void {
        $container->set(
            Competition_Repository_Interface::class,
            fn( Simple_Container $c ): Competition_Repository_Interface => new Competition_Repository(
                Core_Service_Provider::resolve_wpdb( $c ),
                $c->get( Clock_Interface::class ),
                static fn(): Fixture_Repository_Interface => $c->get( Fixture_Repository_Interface::class ),
                static fn() => $c->get( League_Repository::class ),
                static fn() => $c->get( Club_Repository_Interface::class ),
                static fn() => $c->get( Player_Repository_Interface::class ),
                static fn() => $c->get( Event_Repository_Interface::class ),
                static fn(): Rubber_Repository_Interface => $c->get( Rubber_Repository_Interface::class )
            )
        );
        $container->alias( Competition_Repository::class, Competition_Repository_Interface::class );

        $container->set(
            Event_Repository_Interface::class,
            fn( Simple_Container $c ): Event_Repository_Interface => new Event_Repository(
                Core_Service_Provider::resolve_wpdb( $c ),
                $c->get( Competition_Repository_Interface::class )
            )
        );
        $container->alias( Event_Repository::class, Event_Repository_Interface::class );

        $container->set(
            League_Team_Repository_Interface::class,
            fn( Simple_Container $c ): League_Team_Repository_Interface => new League_Team_Repository(
                Core_Service_Provider::resolve_wpdb( $c ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                fn() => $c->get( Fixture_Relation_Lookup::class )
            )
        );
        $container->alias( League_Team_Repository::class, League_Team_Repository_Interface::class );

        $container->set(
            Tournament_Repository_Interface::class,
            fn( Simple_Container $c ): Tournament_Repository_Interface => new Tournament_Repository(
                db: Core_Service_Provider::resolve_wpdb( $c ),
                clock: $c->get( Clock_Interface::class ),
                competition_repository: $c->get( Competition_Repository_Interface::class )
            )
        );
        $container->alias( Tournament_Repository::class, Tournament_Repository_Interface::class );

        $container->set(
            Tournament_Entry_Repository_Interface::class,
            fn( Simple_Container $c ): Tournament_Entry_Repository_Interface => new Tournament_Entry_Repository(
                Core_Service_Provider::resolve_wpdb( $c ),
                $c->get( Domain_Event_Dispatcher_Interface::class )
            )
        );
        $container->alias( Tournament_Entry_Repository::class, Tournament_Entry_Repository_Interface::class );

        $container->set(
            League_Repository::class,
            fn( Simple_Container $c ): League_Repository => new League_Repository(
                Core_Service_Provider::resolve_wpdb( $c ),
                fn() => $c->get( Event_Repository_Interface::class )
            )
        );
        $container->set(
            League_Repository_Interface::class,
            fn( Simple_Container $c ): League_Repository_Interface => new Championship_League_Repository(
                $c->get( League_Repository::class ),
                fn() => $c->get( League_Query_Service::class )
            )
        );
    }

    /**
     * Registers query and scheduling services with the dependency injection container.
     *
     * @param Simple_Container $container Container used to define service factories and aliases.
     *
     * @return void
     */
    private function register_query_and_schedule_services( Simple_Container $container ): void {
        $container->set(
            League_Query_Service::class,
            fn( Simple_Container $c ): League_Query_Service => new League_Query_Service(
                $c->get( League_Repository_Interface::class ),
                fn() => $c->get( Fixture_Repository_Interface::class ),
                fn() => $c->get( Rubber_Repository_Interface::class ),
                fn() => $c->get( Team_Repository_Interface::class ),
                fn() => $c->get( League_Team_Repository_Interface::class ),
                fn() => $c->get( Club_Repository_Interface::class ),
                fn() => $c->get( Player_Repository_Interface::class ),
                fn() => $c->get( Fixture_Relation_Lookup::class )
            )
        );
        $container->alias( League_Match_Query_Interface::class, League_Query_Service::class );
        $container->alias( League_Season_Entry_Count_Interface::class, Get_League_Season_Entry_Count_Handler::class );
        $container->alias( League_Season_Match_Count_Interface::class, Get_League_Season_Match_Count_Handler::class );
        $container->alias( League_Team_Query_Interface::class, League_Query_Service::class );
        $container->alias( League_View_State_Interface::class, League_Query_Service::class );

        $container->set(
            Event_Query_Service::class,
            fn( Simple_Container $c ): Event_Query_Service => new Event_Query_Service(
                $c->get( Event_Repository_Interface::class ),
                fn() => $c->get( Fixture_Repository_Interface::class ),
                fn() => $c->get( Rubber_Repository_Interface::class ),
                fn() => $c->get( League_Repository_Interface::class ),
                fn() => $c->get( Team_Repository_Interface::class ),
                fn() => $c->get( Club_Repository_Interface::class ),
                fn() => $c->get( Player_Repository_Interface::class ),
                fn() => $c->get( Fixture_Relation_Lookup::class )
            )
        );
        $container->alias( Event_Season_Selector_Interface::class, Event_Query_Service::class );
        $container->alias( Event_League_Reader_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Match_Reader_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Team_Reader_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Player_Reader_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Club_Reader_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Constitution_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Primary_League_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_League_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Match_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Fixture_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Player_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Team_Roster_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Club_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Season_Team_Order_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Club_Team_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_League_Club_Query_Interface::class, Event_Query_Service::class );
        $container->alias( Event_Constitution_Query_Interface::class, Event_Query_Service::class );

        $container->set( Round_Robin_Scheduler::class, fn(): Round_Robin_Scheduler => new Round_Robin_Scheduler() );

        $container->set(
            League_Schedule_Service_Interface::class,
            fn( Simple_Container $c ): League_Schedule_Service_Interface => new Competition_League_Schedule_Service(
                $c->get( Fixture_Service_Interface::class ),
                $c->get( Round_Robin_Scheduler::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Event_Query_Service::class ),
                fn() => $c->get( League_Query_Service::class ),
                $c->get( League_Team_Repository_Interface::class )
            )
        );
        $container->alias( Competition_League_Schedule_Service::class, League_Schedule_Service_Interface::class );

        $container->set( Competition_Scheduler::class, fn(): Competition_Scheduler => new Competition_Scheduler() );

        $container->set(
            Competition_Schedule_Service::class,
            fn( Simple_Container $c ): Competition_Schedule_Service => new Competition_Schedule_Service(
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Event_Query_Service::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Fixture_Service_Interface::class ),
                $c->get( Competition_Scheduler::class )
            )
        );
    }

    /**
     * Registers competition and league related services and aliases in the container.
     *
     * @param Simple_Container $container Dependency injection container used to define service factories and aliases.
     *
     * @return void
     */
    private function register_competition_and_league_services( Simple_Container $container ): void {
        $container->set(
            Competition_Season_Service_Interface::class,
            fn( Simple_Container $c ): Competition_Season_Service_Interface => new Competition_Season_Service(
                $c->get( Clock_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Domain_Event_Dispatcher_Interface::class ),
                $c->get( Query_Vars_Interface::class )
            )
        );
        $container->alias( Competition_Season_Service::class, Competition_Season_Service_Interface::class );

        $container->set(
            Competition_Service::class,
            fn( Simple_Container $c ): Competition_Service => new Competition_Service(
                $c->get( Clock_Interface::class ),
                $c->get( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
                $c->get( Option_Service::class ),
                $c->get( Competition_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Season_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                fn() => $c->get( League_Service_Interface::class )
            )
        );
        $container->alias( Competition_Lookup_Interface::class, Competition_Service::class );
        $container->alias( Competition_Finder_Interface::class, Competition_Service::class );
        $container->alias( Competition_Event_Query_Interface::class, Competition_Service::class );
        $container->alias( Competition_Overview_Query_Interface::class, Competition_Service::class );
        $container->alias( Competition_Participant_Query_Interface::class, Competition_Service::class );
        $container->alias( Competition_Event_Reader_Interface::class, Competition_Service::class );
        $container->alias( Competition_Event_Removal_Interface::class, Competition_Service::class );
        $container->alias( Competition_Rating_Interface::class, Competition_Service::class );
        $container->alias( Competition_Event_Lookup_Interface::class, Competition_Service::class );
        $container->alias( Competition_Config_Interface::class, Competition_Service::class );
        $container->alias( Competition_Season_Command_Interface::class, Competition_Service::class );
        $container->alias( Competition_League_Setup_Interface::class, Competition_Service::class );

        $container->set(
            Competition_Notification_Service::class,
            fn( Simple_Container $c ): Competition_Notification_Service => new Competition_Notification_Service(
                $c->get( Option_Service::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Mailer_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Query_Service::class ),
                $c->get( League_Repository_Interface::class )
            )
        );

        $container->set(
            League_Notifier_Interface::class,
            fn( Simple_Container $c ): League_Notifier_Interface => new Competition_Notification_Service_League_Notifier(
                $c->get( Competition_Notification_Service::class )
            )
        );

        $container->set(
            League_Team_Withdrawn_Listener::class,
            fn( Simple_Container $c ): League_Team_Withdrawn_Listener => new League_Team_Withdrawn_Listener(
                $c->get( League_Notifier_Interface::class ),
                $c->get( League_Repository_Interface::class )
            )
        );

        $container->set(
            Promotion_Relegation_Service_Interface::class,
            fn( Simple_Container $c ): Promotion_Relegation_Service_Interface => new Promotion_Relegation_Service(
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class )
            )
        );
        $container->alias( Promotion_Relegation_Service::class, Promotion_Relegation_Service_Interface::class );

        $container->set(
            League_Service_Interface::class,
            fn( Simple_Container $c ): League_Service_Interface => new League_Service(
                $c->get( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
                $c->get( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Domain_Event_Dispatcher_Interface::class ),
                $c->get( Clock_Interface::class ),
                fn() => $c->get( Fixture_Repository_Interface::class ),
                fn() => $c->get( Fixture_Result_Manager_Interface::class ),
                fn() => $c->get( Standings_Service_Interface::class ),
                fn() => $c->get( League_Query_Service::class )
            )
        );
        $container->alias( League_Service::class, League_Service_Interface::class );
        $container->alias( \Racketmanager\Application\League\Ports\League_Standings_Reader_Interface::class, League_Service_Interface::class );

        $container->set(
            Standings_Service_Interface::class,
            fn( Simple_Container $c ): Standings_Service_Interface => new Standings_Service(
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                fn() => $c->get( League_Query_Service::class )
            )
        );
        $container->alias( Standings_Service::class, Standings_Service_Interface::class );

        $container->set(
            Knockout_Progression_Service::class,
            fn( Simple_Container $c ): Knockout_Progression_Service => new Knockout_Progression_Service(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                fn() => $c->get( League_Query_Service::class )
            )
        );
    }

    /**
     * Registers tournament and competition entry service definitions and aliases.
     *
     * @param Simple_Container $container Container used to register service factories and aliases.
     *
     * @return void
     */
    private function register_tournament_and_entry_services( Simple_Container $container ): void {

        $container->set(
            Tournament_Service::class,
            function ( Simple_Container $c ): Tournament_Service {
                $service = new Tournament_Service(
                    $c->get( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
                    $c->get( Tournament_Repository_Interface::class ),
                    $c->get( Charge_Repository_Interface::class ),
                    $c->get( Event_Repository_Interface::class ),
                    $c->get( Fixture_Service_Interface::class ),
                    $c->get( League_Team_Repository_Interface::class ),
                    $c->get( Tournament_Entry_Repository_Interface::class ),
                    $c->get( Competition_Service::class ),
                    $c->get( Player_Service::class ),
                    $c->get( Player_Stats_Service_Interface::class ),
                    $c->get( Club_Query_Service_Interface::class ),
                    $c->get( Finance_Service::class ),
                    $c->get( League_Service_Interface::class ),
                    $c->get( Mailer_Interface::class ),
                    $c->get( Option_Service::class ),
                    $c->get( Clock_Interface::class ),
                    $c->get( League_Repository_Interface::class )
                );
                $c->get( Fixture_Link_Service_Interface::class )->set_tournament_service( $service );
                return $service;
            }
        );
        $container->alias( Tournament_Lookup_Interface::class, Tournament_Service::class );
        $container->alias( Tournament_Finder_Interface::class, Tournament_Service::class );
        $container->alias( Tournament_Overview_Query_Interface::class, Tournament_Service::class );
        $container->alias( Tournament_Event_Query_Interface::class, Tournament_Service::class );
        $container->alias( Tournament_Draw_Query_Interface::class, Tournament_Service::class );
        $container->alias( Tournament_Player_Query_Interface::class, Tournament_Service::class );
        $container->alias( Tournament_Fixture_Query_Interface::class, Tournament_Service::class );
        $container->alias( Tournament_Scheduled_Tasks_Interface::class, Tournament_Service::class );
        $container->alias( Tournament_Plan_Interface::class, Tournament_Service::class );
        $container->alias( Tournament_Setup_Interface::class, Tournament_Service::class );
        $container->alias( Tournament_Listing_Interface::class, Tournament_Service::class );

        $container->set(
            Competition_Entry_Service_Interface::class,
            fn( Simple_Container $c ): Competition_Entry_Service_Interface => new Competition_Entry_Service(
                $c->get( View_Renderer_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Tournament_Repository_Interface::class ),
                $c->get( Tournament_Entry_Repository_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Command_Service_Interface::class ),
                $c->get( Competition_Service::class ),
                $c->get( Finance_Service::class ),
                $c->get( Player_Service::class ),
                $c->get( Tournament_Service::class ),
                $c->get( Domain_Event_Dispatcher_Interface::class ),
                $c->get( Event_Query_Service::class ),
                $c->get( Mailer_Interface::class ),
                $c->get( Option_Service::class ),
                $c->get( Clock_Interface::class ),
                $c->get( Transaction_Manager_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Team_Fixture_Lock_Interface::class ),
                $c->get( Logger_Interface::class )
            )
        );
        $container->alias( Competition_Entry_Service::class, Competition_Entry_Service_Interface::class );
    }

    /**
     * Registers tournament entry event listeners in the service container and subscribes them to supported domain events when a dispatcher is available.
     *
     * @param Simple_Container $container Container used to register listener services and retrieve the domain event dispatcher.
     *
     * @return void
     */
    private function register_event_listeners( Simple_Container $container ): void {
        $container->set(
            Tournament_Entry_Audit_Listener::class,
            fn( Simple_Container $c ): Tournament_Entry_Audit_Listener => new Tournament_Entry_Audit_Listener( $c->get( Event_Dispatcher_Interface::class ) )
        );

        $container->set(
            Tournament_Entry_Withdrawn_Listener::class,
            fn( Simple_Container $c ): Tournament_Entry_Withdrawn_Listener => new Tournament_Entry_Withdrawn_Listener( $c->get( Event_Dispatcher_Interface::class ) )
        );

        $container->set(
            Tournament_Entry_Accepted_Listener::class,
            fn( Simple_Container $c ): Tournament_Entry_Accepted_Listener => new Tournament_Entry_Accepted_Listener( $c->get( Event_Dispatcher_Interface::class ) )
        );

        $container->set(
            Tournament_Partner_Removed_Listener::class,
            fn( Simple_Container $c ): Tournament_Partner_Removed_Listener => new Tournament_Partner_Removed_Listener(
                $c->get( Event_Dispatcher_Interface::class ),
                $c->get( Send_Tournament_Partner_Removed_Email_Handler::class ),
                $c->has( Async_Domain_Event_Queue_Interface::class ) ? $c->get( Async_Domain_Event_Queue_Interface::class ) : null
            )
        );

        $container->set(
            Competition_Entry_Notification_Listener::class,
            fn( Simple_Container $c ): Competition_Entry_Notification_Listener => new Competition_Entry_Notification_Listener(
                $c->get( Mailer_Interface::class ),
                $c->get( Logger_Interface::class ),
                $c->has( Async_Domain_Event_Queue_Interface::class ) ? $c->get( Async_Domain_Event_Queue_Interface::class ) : null
            )
        );

        if ( $container->has( Async_Domain_Event_Queue_Interface::class ) ) {
            /** @var Async_Domain_Event_Queue_Interface $queue */
            $queue = $container->get( Async_Domain_Event_Queue_Interface::class );
            $queue->register_async_handler(
                Competition_Entry_Submitted_Event::class,
                function ( Competition_Entry_Submitted_Event $event ) use ( $container ): void {
                    /** @var Competition_Entry_Notification_Listener $listener */
                    $listener = $container->get( Competition_Entry_Notification_Listener::class );
                    $listener->handle( $event );
                }
            );
            $queue->register_async_handler(
                Tournament_Partner_Removed_Event::class,
                function ( Tournament_Partner_Removed_Event $event ) use ( $container ): void {
                    /** @var Send_Tournament_Partner_Removed_Email_Handler $handler */
                    $handler = $container->get( Send_Tournament_Partner_Removed_Email_Handler::class );
                    $handler->handle( $event );
                }
            );
        }

        if ( $container->has( Domain_Event_Dispatcher_Interface::class ) ) {
            /** @var Domain_Event_Dispatcher_Interface $dispatcher */
            $dispatcher = $container->get( Domain_Event_Dispatcher_Interface::class );
            $dispatcher->subscribe(
                League_Team_Withdrawn_Event::class,
                function ( League_Team_Withdrawn_Event $event ) use ( $container ): void {
                    /** @var League_Team_Withdrawn_Listener $listener */
                    $listener = $container->get( League_Team_Withdrawn_Listener::class );
                    $listener( $event );
                }
            );
            $dispatcher->subscribe(
                Tournament_Entry_Submitted_Event::class,
                function ( Tournament_Entry_Submitted_Event $event ) use ( $container ): void {
                    /** @var Tournament_Entry_Audit_Listener $listener */
                    $listener = $container->get( Tournament_Entry_Audit_Listener::class );
                    $listener( $event );
                }
            );
            $dispatcher->subscribe(
                Tournament_Entry_Withdrawn_Event::class,
                function ( Tournament_Entry_Withdrawn_Event $event ) use ( $container ): void {
                    /** @var Tournament_Entry_Withdrawn_Listener $listener */
                    $listener = $container->get( Tournament_Entry_Withdrawn_Listener::class );
                    $listener( $event );
                }
            );
            $dispatcher->subscribe(
                Tournament_Entry_Accepted_Event::class,
                function ( Tournament_Entry_Accepted_Event $event ) use ( $container ): void {
                    /** @var Tournament_Entry_Accepted_Listener $listener */
                    $listener = $container->get( Tournament_Entry_Accepted_Listener::class );
                    $listener( $event );
                }
            );
            $dispatcher->subscribe(
                Competition_Entry_Submitted_Event::class,
                function ( Competition_Entry_Submitted_Event $event ) use ( $container ): void {
                    /** @var Competition_Entry_Notification_Listener $listener */
                    $listener = $container->get( Competition_Entry_Notification_Listener::class );
                    $listener( $event );
                }
            );
            $dispatcher->subscribe(
                Tournament_Partner_Removed_Event::class,
                function ( Tournament_Partner_Removed_Event $event ) use ( $container ): void {
                    /** @var Tournament_Partner_Removed_Listener $listener */
                    $listener = $container->get( Tournament_Partner_Removed_Listener::class );
                    $listener( $event );
                }
            );
        }
    }

    /**
     * Registers competition query handlers and related services in the service container with their service aliases.
     *
     * @param Simple_Container $container Container used to define handler factories, resolve service dependencies, and register aliases.
     *
     * @return void
     */
    private function register_competition_query_handlers( Simple_Container $container ): void {
        $container->set(
            Get_Competition_Handler::class,
            fn( Simple_Container $c ): Get_Competition_Handler => new Get_Competition_Handler(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Player_Club_Association_Interface::class ),
                $c->get( Security_Service_Interface::class ),
                $c->get( Settings_Service_Interface::class ),
                $c->get( Competition_Season_Service_Interface::class )
            )
        );

        $container->set(
            Get_Competition_Overview_Handler::class,
            fn( Simple_Container $c ): Get_Competition_Overview_Handler => new Get_Competition_Overview_Handler(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Competition_Overview_Query_Interface::class ),
                $c->get( Competition_Season_Service_Interface::class )
            )
        );

        $container->set(
            Get_Competition_Events_Handler::class,
            fn( Simple_Container $c ): Get_Competition_Events_Handler => new Get_Competition_Events_Handler(
                $c->get( Competition_Event_Query_Interface::class ),
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Competition_Season_Service_Interface::class )
            )
        );

        $container->set(
            Get_Competition_Teams_Handler::class,
            fn( Simple_Container $c ): Get_Competition_Teams_Handler => new Get_Competition_Teams_Handler(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Competition_Participant_Query_Interface::class ),
                $c->get( Competition_Season_Service_Interface::class )
            )
        );

        $container->set(
            Get_Competition_Clubs_Handler::class,
            fn( Simple_Container $c ): Get_Competition_Clubs_Handler => new Get_Competition_Clubs_Handler(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Competition_Overview_Query_Interface::class ),
                $c->get( Competition_Participant_Query_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Player_Stats_Service_Interface::class ),
                $c->get( Competition_Season_Service_Interface::class )
            )
        );

        $container->set(
            Get_Competition_Players_Handler::class,
            fn( Simple_Container $c ): Get_Competition_Players_Handler => new Get_Competition_Players_Handler(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Player_Competition_Roster_Interface::class ),
                $c->get( Player_Query_Service_Interface::class ),
                $c->get( Player_Stats_Service_Interface::class ),
                $c->get( Competition_Season_Service_Interface::class )
            )
        );

        $container->set(
            Get_Competition_Winners_Handler::class,
            fn( Simple_Container $c ): Get_Competition_Winners_Handler => new Get_Competition_Winners_Handler(
                $c->get( Competition_Lookup_Interface::class ),
                $c->get( Competition_Overview_Query_Interface::class ),
                $c->get( Competition_Season_Service_Interface::class )
            )
        );

        $container->set(
            Get_Competition_Dropdown_Handler::class,
            fn( Simple_Container $c ): Get_Competition_Dropdown_Handler => new Get_Competition_Dropdown_Handler( $c->get( Competition_Lookup_Interface::class ), $c->get( Competition_Event_Query_Interface::class ) )
        );

        $container->set(
            Get_Competitions_Handler::class,
            fn( Simple_Container $c ): Get_Competitions_Handler => new Get_Competitions_Handler(
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Tournament_Finder_Interface::class ),
                $c->get( Player_Reader_Interface::class ),
                $c->get( Player_Query_Service_Interface::class )
            )
        );

        $container->set(
            Get_Competition_Payment_Handler::class,
            fn( Simple_Container $c ): Get_Competition_Payment_Handler => new Get_Competition_Payment_Handler(
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( Player_Reader_Interface::class ),
                $c->get( Charge_Service_Interface::class ),
                $c->get( Invoice_Query_Service_Interface::class ),
                $c->get( Competition_Entry_Service_Interface::class )
            )
        );
        $container->set(
            Resolve_Valid_Target_Season::class,
            fn( Simple_Container $c ): Resolve_Valid_Target_Season => new Resolve_Valid_Target_Season(
                $c->get( Clock_Interface::class )
            )
        );
        $container->set(
            Club_Entry_Selection_Service::class,
            fn( Simple_Container $c ): Club_Entry_Selection_Service => new Club_Entry_Selection_Service(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Player_Club_Association_Interface::class )
            )
        );

        $container->set(
            Get_Competition_Entry_Handler::class,
            fn( Simple_Container $c ): Get_Competition_Entry_Handler => new Get_Competition_Entry_Handler(
                club_entry_selection: $c->get( Club_Entry_Selection_Service::class ),
                competition_service: $c->get( Competition_Event_Lookup_Interface::class ),
                tournament_event: $c->get( Tournament_Event_Query_Interface::class ),
                tournament_lookup: $c->get( Tournament_Lookup_Interface::class ),
                tournament_overview: $c->get( Tournament_Overview_Query_Interface::class ),
                tournament_player: $c->get( Tournament_Player_Query_Interface::class ),
                player_service: $c->get( Player_Reader_Interface::class ),
                club_service: $c->get( Club_Query_Service_Interface::class ),
                team_service: $c->get( Team_Service_Interface::class ),
                registration_service: $c->get( Registration_Service_Interface::class ),
                competition_entry_service: $c->get( Competition_Entry_Service_Interface::class ),
                finance_service: $c->get( Payment_Service_Interface::class ),
                event_query_service: $c->get( Event_Club_Team_Query_Interface::class ),
                clock: $c->get( Clock_Interface::class )
            )
        );
    }

    /**
     * Registers league query handler services in the container and assigns aliases for resolving league standings, championship, archive, crosstable, matches, teams, players, dropdown, and recent form queries.
     *
     * @param Simple_Container $container Container used to register league query handler services and their aliases.
     *
     * @return void
     */
    private function register_league_query_handlers( Simple_Container $container ): void {
        $container->set(
            Get_League_Standings_Handler::class,
            fn( Simple_Container $c ): Get_League_Standings_Handler => new Get_League_Standings_Handler(
                $c->get( League_Service_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( League_Team_Query_Interface::class ),
                $c->get( League_View_State_Interface::class )
            )
        );

        $container->set(
            Get_League_Championship_Handler::class,
            fn( Simple_Container $c ): Get_League_Championship_Handler => new Get_League_Championship_Handler(
                $c->get( League_Service_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( League_View_State_Interface::class )
            )
        );

        $container->set(
            Get_League_Archive_Handler::class,
            fn( Simple_Container $c ): Get_League_Archive_Handler => new Get_League_Archive_Handler(
                $c->get( League_Service_Interface::class ),
                $c->get( Competition_Event_Reader_Interface::class ),
                $c->get( Event_Season_League_Query_Interface::class ),
                $c->get( League_View_State_Interface::class )
            )
        );

        $container->set(
            Get_League_Crosstable_Handler::class,
            fn( Simple_Container $c ): Get_League_Crosstable_Handler => new Get_League_Crosstable_Handler(
                $c->get( League_Service_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( League_Team_Query_Interface::class ),
                $c->get( League_View_State_Interface::class )
            )
        );

        $container->set(
            Get_League_Matches_Handler::class,
            fn( Simple_Container $c ): Get_League_Matches_Handler => new Get_League_Matches_Handler(
                $c->get( League_Service_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( League_Team_Query_Interface::class ),
                $c->get( League_View_State_Interface::class ),
                $c->get( Current_Post_Interface::class )
            )
        );

        $container->set(
            Get_League_Teams_Handler::class,
            fn( Simple_Container $c ): Get_League_Teams_Handler => new Get_League_Teams_Handler(
                $c->get( League_Service_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Player_Stats_Service_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( League_Team_Query_Interface::class ),
                $c->get( League_View_State_Interface::class ),
                $c->get( Current_User_Interface::class )
            )
        );

        $container->set(
            Get_League_Players_Handler::class,
            fn( Simple_Container $c ): Get_League_Players_Handler => new Get_League_Players_Handler(
                $c->get( League_Service_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Player_Reader_Interface::class ),
                $c->get( Player_Query_Service_Interface::class ),
                $c->get( Player_Stats_Service_Interface::class ),
                $c->get( League_Team_Query_Interface::class ),
                $c->get( League_View_State_Interface::class )
            )
        );

        $container->set(
            Get_League_Season_Dropdown_Handler::class,
            fn( Simple_Container $c ): Get_League_Season_Dropdown_Handler => new Get_League_Season_Dropdown_Handler(
                $c->get( League_Service_Interface::class )
            )
        );

        $container->set(
            Get_League_Match_Dropdown_Handler::class,
            fn( Simple_Container $c ): Get_League_Match_Dropdown_Handler => new Get_League_Match_Dropdown_Handler(
                $c->get( League_Service_Interface::class ),
                $c->get( League_Match_Query_Interface::class )
            )
        );

        $container->set(
            Get_League_Last_Five_Handler::class,
            fn( Simple_Container $c ): Get_League_Last_Five_Handler => new Get_League_Last_Five_Handler(
                $c->get( League_Service_Interface::class ),
                $c->get( League_Match_Query_Interface::class ),
                $c->get( League_Team_Query_Interface::class ),
                $c->get( League_View_State_Interface::class )
            )
        );
    }

    /**
     * Registers event query handlers and related services in the service container with their aliases.
     *
     * @param Simple_Container $container Container used to register handler services, resolve dependencies, and define aliases.
     *
     * @return void
     */
    private function register_event_query_handlers( Simple_Container $container ): void {
        $container->set(
            Get_Event_Handler::class,
            fn( Simple_Container $c ): Get_Event_Handler => new Get_Event_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Event_Season_Selector_Interface::class )
            )
        );

        $container->set(
            Get_Event_Standings_Handler::class,
            fn( Simple_Container $c ): Get_Event_Standings_Handler => new Get_Event_Standings_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Event_Season_League_Query_Interface::class )
            )
        );

        $container->set(
            Get_Event_Draw_Handler::class,
            fn( Simple_Container $c ): Get_Event_Draw_Handler => new Get_Event_Draw_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Fixture_Detail_Service_Interface::class ),
                $c->get( Event_Season_Fixture_Query_Interface::class ),
                $c->get( League_Match_Query_Interface::class )
            )
        );

        $container->set(
            Get_Event_Matches_Handler::class,
            fn( Simple_Container $c ): Get_Event_Matches_Handler => new Get_Event_Matches_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Event_Season_Fixture_Query_Interface::class ),
                $c->get( League_Match_Query_Interface::class )
            )
        );

        $container->set(
            Get_Event_Clubs_Handler::class,
            fn( Simple_Container $c ): Get_Event_Clubs_Handler => new Get_Event_Clubs_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Player_Stats_Service_Interface::class ),
                $c->get( Event_Season_Club_Query_Interface::class )
            )
        );

        $container->set(
            Get_Event_Teams_Handler::class,
            fn( Simple_Container $c ): Get_Event_Teams_Handler => new Get_Event_Teams_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Player_Stats_Service_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Event_Season_Team_Roster_Query_Interface::class ),
                $c->get( Current_User_Interface::class )
            )
        );

        $container->set(
            Get_Event_Players_Handler::class,
            fn( Simple_Container $c ): Get_Event_Players_Handler => new Get_Event_Players_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Player_Reader_Interface::class ),
                $c->get( Player_Query_Service_Interface::class ),
                $c->get( Player_Stats_Service_Interface::class ),
                $c->get( Event_Season_Player_Query_Interface::class )
            )
        );

        $container->set(
            Get_Event_Partner_Handler::class,
            fn( Simple_Container $c ): Get_Event_Partner_Handler => new Get_Event_Partner_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Player_Reader_Interface::class ),
                $c->get( Event_Season_Selector_Interface::class )
            )
        );

        $container->set(
            Get_Event_Team_Matches_Handler::class,
            fn( Simple_Container $c ): Get_Event_Team_Matches_Handler => new Get_Event_Team_Matches_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Event_Season_Match_Query_Interface::class )
            )
        );
        $container->set(
            Get_Team_Order_Players_Handler::class,
            fn( Simple_Container $c ): Get_Team_Order_Players_Handler => new Get_Team_Order_Players_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Authorization_Service_Interface::class ),
                $c->get( Registration_Service_Interface::class ),
                $c->get( Settings_Service_Interface::class ),
                $c->get( Event_Season_Team_Order_Query_Interface::class )
            )
        );

        $container->alias( Championship_Manager_Interface::class, Championship_Manager::class );

        $container->set(
            Championship_Manager::class,
            fn( Simple_Container $c ): Championship_Manager => new Championship_Manager(
                $c->get( Result_Service::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( League_Query_Service::class ),
                $c->get( Domain_Event_Dispatcher_Interface::class ),
                $c->get( Clock_Interface::class )
            )
        );

        $container->set(
            Get_Event_Dropdown_Handler::class,
            fn( Simple_Container $c ): Get_Event_Dropdown_Handler => new Get_Event_Dropdown_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Event_Season_League_Query_Interface::class )
            )
        );
    }

    /**
     * Registers tournament query handlers and their service aliases in the container.
     *
     * @param Simple_Container $container Container used to define tournament query handler services and aliases.
     *
     * @return void
     */
    private function register_tournament_query_handlers( Simple_Container $container ): void {
        $container->set(
            Get_Tournament_Handler::class,
            fn( Simple_Container $c ): Get_Tournament_Handler => new Get_Tournament_Handler(
                $c->get( Tournament_Finder_Interface::class ),
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( \Racketmanager\Application\Ports\Current_Post_Interface::class ),
                $c->get( Get_Latest_Tournament_Handler::class ),
                $c->get( Query_Vars_Interface::class )
            )
        );

        $container->set(
            Get_Tournament_Overview_Handler::class,
            fn( Simple_Container $c ): Get_Tournament_Overview_Handler => new Get_Tournament_Overview_Handler( $c->get( Tournament_Overview_Query_Interface::class ) )
        );

        $container->set(
            Get_Tournament_Events_Handler::class,
            fn( Simple_Container $c ): Get_Tournament_Events_Handler => new Get_Tournament_Events_Handler( $c->get( Tournament_Event_Query_Interface::class ), $c->get( Tournament_Lookup_Interface::class ) )
        );

        $container->set(
            Get_Tournament_Draws_Handler::class,
            fn( Simple_Container $c ): Get_Tournament_Draws_Handler => new Get_Tournament_Draws_Handler( $c->get( Tournament_Draw_Query_Interface::class ), $c->get( Tournament_Event_Query_Interface::class ), $c->get( Tournament_Lookup_Interface::class ) )
        );

        $container->set(
            Get_Tournament_Players_Handler::class,
            fn( Simple_Container $c ): Get_Tournament_Players_Handler => new Get_Tournament_Players_Handler( $c->get( Tournament_Lookup_Interface::class ), $c->get( Tournament_Player_Query_Interface::class ) )
        );

        $container->set(
            Get_Tournament_Winners_Handler::class,
            fn( Simple_Container $c ): Get_Tournament_Winners_Handler => new Get_Tournament_Winners_Handler( $c->get( Tournament_Fixture_Query_Interface::class ), $c->get( Tournament_Lookup_Interface::class ) )
        );

        $container->set(
            Get_Tournament_Matches_Handler::class,
            fn( Simple_Container $c ): Get_Tournament_Matches_Handler => new Get_Tournament_Matches_Handler( $c->get( Tournament_Fixture_Query_Interface::class ), $c->get( Tournament_Lookup_Interface::class ) )
        );

        $container->set(
            Get_Tournament_Match_Handler::class,
            fn( Simple_Container $c ): Get_Tournament_Match_Handler => new Get_Tournament_Match_Handler(
                $c->get( Tournament_Lookup_Interface::class ),
                $c->get( Fixture_Service_Interface::class )
            )
        );

        $container->set(
            Get_Order_Of_Play_Handler::class,
            fn( Simple_Container $c ): Get_Order_Of_Play_Handler => new Get_Order_Of_Play_Handler(
                tournament_lookup: $c->get( Tournament_Lookup_Interface::class ),
                competition_repository: $c->get( Competition_Repository_Interface::class ),
                fixture_repository: $c->get( Fixture_Repository_Interface::class ),
                fixture_row_handler: $c->get( \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler::class )
            )
        );

        $container->set(
            Get_Latest_Tournament_Handler::class,
            fn( Simple_Container $c ): Get_Latest_Tournament_Handler => new Get_Latest_Tournament_Handler( $c->get( Tournament_Lookup_Interface::class ) )
        );

        $container->set(
            Get_Tournament_Withdrawal_Handler::class,
            fn( Simple_Container $c ): Get_Tournament_Withdrawal_Handler => new Get_Tournament_Withdrawal_Handler( $c->get( Tournament_Player_Query_Interface::class ) )
        );
    }

    /**
     * Registers competition and tournament command handlers in the service container with their service dependencies and aliases.
     *
     * @param Simple_Container $container Container used to register command handler services and aliases.
     *
     * @return void
     */
    private function register_command_handlers( Simple_Container $container ): void {
        // Command Handlers.
        $container->set(
            Submit_Club_Entry_Authorizer::class,
            fn( Simple_Container $c ): Submit_Club_Entry_Authorizer => new Submit_Club_Entry_Authorizer(
                $c->get( Club_Entry_Selection_Service::class ),
                $c->get( Settings_Service_Interface::class )
            )
        );
        $container->set(
            Submit_Cup_Entry_Handler::class,
            fn( Simple_Container $c ): Submit_Cup_Entry_Handler => new Submit_Cup_Entry_Handler(
                $c->get( Competition_Entry_Service_Interface::class ),
                $c->get( Submit_Club_Entry_Authorizer::class )
            )
        );

        $container->set(
            Submit_League_Entry_Handler::class,
            fn( Simple_Container $c ): Submit_League_Entry_Handler => new Submit_League_Entry_Handler(
                $c->get( Competition_Entry_Service_Interface::class ),
                $c->get( Submit_Club_Entry_Authorizer::class )
            )
        );

        $container->set(
            Submit_Tournament_Entry_Handler::class,
            fn( Simple_Container $c ): Submit_Tournament_Entry_Handler => new Submit_Tournament_Entry_Handler(
                $c->get( Competition_Entry_Service_Interface::class )
            )
        );

        $container->set(
            Withdraw_Tournament_Entry_Handler::class,
            fn( Simple_Container $c ): Withdraw_Tournament_Entry_Handler => new Withdraw_Tournament_Entry_Handler(
                $c->get( Competition_Entry_Service_Interface::class )
            )
        );

        $container->set(
            Submit_Tournament_Partner_Handler::class,
            fn( Simple_Container $c ): Submit_Tournament_Partner_Handler => new Submit_Tournament_Partner_Handler(
                $c->get( Competition_Entry_Service_Interface::class )
            )
        );

        $container->set(
            Create_Tournament_Payment_Handler::class,
            fn( Simple_Container $c ): Create_Tournament_Payment_Handler => new Create_Tournament_Payment_Handler(
                $c->get( Payment_Service_Interface::class )
            )
        );

        $container->set(
            Generate_Tournament_Bracket_Handler::class,
            fn( Simple_Container $c ): Generate_Tournament_Bracket_Handler => new Generate_Tournament_Bracket_Handler(
                $c->get( Championship_Admin_Service::class )
            )
        );

        $container->set( Tournament_Notification_Mailer_Interface::class, Tournament_Notification_Mailer::class );

        $container->set(
            Send_Tournament_Partner_Removed_Email_Handler::class,
            fn( Simple_Container $c ): Send_Tournament_Partner_Removed_Email_Handler => new Send_Tournament_Partner_Removed_Email_Handler(
                $c->get( Tournament_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Site_Info_Interface::class ),
                $c->get( Tournament_Notification_Mailer_Interface::class )
            )
        );

        $container->set(
            Send_Tournament_Payment_Receipt_Email_Handler::class,
            fn( Simple_Container $c ): Send_Tournament_Payment_Receipt_Email_Handler => new Send_Tournament_Payment_Receipt_Email_Handler(
                $c->get( Invoice_Repository_Interface::class ),
                $c->get( Tournament_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Charge_Repository_Interface::class ),
                $c->get( Site_Info_Interface::class ),
                $c->get( Option_Gateway_Interface::class ),
                $c->get( Tournament_Notification_Mailer_Interface::class )
            )
        );

        $container->set(
            Send_Tournament_Pending_Entry_Email_Handler::class,
            fn( Simple_Container $c ): Send_Tournament_Pending_Entry_Email_Handler => new Send_Tournament_Pending_Entry_Email_Handler(
                $c->get( Tournament_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Site_Info_Interface::class ),
                $c->get( Tournament_Notification_Mailer_Interface::class )
            )
        );

        $container->set(
            Send_Tournament_Unpaid_Entry_Email_Handler::class,
            fn( Simple_Container $c ): Send_Tournament_Unpaid_Entry_Email_Handler => new Send_Tournament_Unpaid_Entry_Email_Handler(
                $c->get( Tournament_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Site_Info_Interface::class ),
                $c->get( Tournament_Notification_Mailer_Interface::class )
            )
        );
    }

    /**
     * Registers shortcode adapter aliases, AJAX adapter aliases, and the tournament AJAX controller service in the container.
     *
     * @param Simple_Container $container Container used to register adapter aliases and controller service definitions.
     *
     * @return void
     */
    private function register_controllers_and_adapters( Simple_Container $container ): void {
        // Shortcode Adapters (autowired via container class resolution).

        // AJAX.

        $container->set(
            Tournament_Ajax_Controller::class,
            fn( Simple_Container $c ): Tournament_Ajax_Controller => new Tournament_Ajax_Controller(
                $c->get( Tournament_Ajax_Adapter::class ),
                $c->get( Http_Request_Interface::class )
            )
        );
    }
}
