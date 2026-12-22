<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Container\Providers;

use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Application\Ports\Scheduler_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\Fixture\Listeners\Fixture_Notification_Listener;
use Racketmanager\Application\Fixture\Ports\Fixture_Notifier_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Date_Changed_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Approval_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Teams_Determined_Event;
use Racketmanager\Domain\Fixture\Events\Team_Withdrawn_From_Fixture_Event;
use Racketmanager\Infrastructure\Wordpress\Notifications\Notification_Service_Fixture_Notifier;
use Racketmanager\Application\Fixture\Listeners\Fixture_Result_Notification_Requested_Listener;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Notification_Requested_Event;
use Racketmanager\Application\Fixture\Listeners\Result_Error_Detected_Listener;
use Racketmanager\Domain\Fixture\Events\Result_Error_Detected_Event;
use Racketmanager\Application\Fixture\Listeners\Fixture_Result_Recorded_Listener;
use Racketmanager\Application\Fixture\Listeners\Fixture_Scheduled_Listener;
use Racketmanager\Application\Fixture\Listeners\Schedule_Fixture_Report_Listener;
use Racketmanager\Application\Fixture\Listeners\Update_League_Standings_Listener;
use Racketmanager\Application\Fixture\Notifications\Notify_Fixture_Result_Favourites_Handler;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Maintenance_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Manager_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Notifier_Interface;
use Racketmanager\Application\Ports\Event_Dispatcher_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Result_Reporting_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Results_Checker_Manager_Interface;
use Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Details_Handler;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use Racketmanager\Application\Fixture\Services\Fixture_Details_Assembler;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Matches\Ports\Fixture_Listing_Finder_Interface;
use Racketmanager\Application\Matches\Queries\Get_Daily_Matches_Handler;
use Racketmanager\Application\Matches\Queries\Get_Latest_Results_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Detail_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Header_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Score_Handler;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event;
use Racketmanager\Domain\Fixture\Fixture_Team_Resolver_Interface;
use Racketmanager\Domain\Scoring\Services\Result_Calculator;
use Racketmanager\Infrastructure\Persistence\Legacy_Fixture_Listing_Finder;
use Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Fixture_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Fixture_Shortcode_Controller;
use Racketmanager\Repositories\Fixture_Repository;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Slug_Query_Interface;
use Racketmanager\Domain\Fixture\Ports\Team_Fixture_Lock_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Repositories\League_Repository;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Result_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Communication\Ports\Results_Report_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Repositories\Result_Repository;
use Racketmanager\Repositories\Results_Checker_Repository;
use Racketmanager\Repositories\Results_Report_Repository;
use Racketmanager\Repositories\Rubber_Repository;
use Racketmanager\Services\Competition\Knockout_Progression_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Fixture\Fixture_Detail_Service;
use Racketmanager\Services\Fixture\Fixture_Finalization_Service;
use Racketmanager\Services\Fixture\Fixture_Link_Service;
use Racketmanager\Services\Fixture\Fixture_Maintenance_Service;
use Racketmanager\Services\Fixture\Fixture_Permission_Service;
use Racketmanager\Application\Fixture\Ports\Fixture_Relation_Loader_Interface;
use Racketmanager\Services\Fixture\Fixture_Relation_Loader;
use Racketmanager\Services\Fixture\Fixture_Relation_Lookup;
use Racketmanager\Services\Fixture\Fixture_Result_Manager;
use Racketmanager\Services\Fixture\Lazy_Fixture_Team_Resolver;
use Racketmanager\Services\Fixture\Pending_Result_Orchestration_Service;
use Racketmanager\Application\Fixture\Ports\Pending_Result_Orchestrator_Interface;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\Notification\Notification_Service;
use Racketmanager\Services\Result\Result_Reporting_Service;
use Racketmanager\Services\Result\Results_Checker_Manager;
use Racketmanager\Services\Result\Rubber_Result_Manager;
use Racketmanager\Services\Result_Service;
use Racketmanager\Services\Validator\Player_Validation_Service;
use Racketmanager\Services\Validator\Score_Validation_Service;

/**
 * Service provider for Fixture, Match, Rubber, and Scoring bounded context.
 */
final readonly class Fixture_Service_Provider implements Service_Provider_Interface {

    /**
     * Registers fixture services in the container.
     *
     * @param Simple_Container $container The service container.
     * @return void
     */
    public function register( Simple_Container $container ): void {
        $this->register_repositories( $container );
        $this->register_services( $container );
        $this->register_result_services( $container );
        $this->register_event_listeners( $container );
        $this->register_query_handlers( $container );
        $this->register_controllers_and_adaptors( $container );
    }
    /**
     * Registers fixture repositories and related loaders.
     *
     * @param Simple_Container $container The service container.
     * @return void
     */
    private function register_repositories( Simple_Container $container ): void {
        $container->set(
            Lazy_Fixture_Team_Resolver::class,
            fn( Simple_Container $c ): Lazy_Fixture_Team_Resolver => new Lazy_Fixture_Team_Resolver(
                fn(): Fixture_Team_Resolver_Interface => $c->get( Team_Service_Interface::class )
            )
        );

        $container->alias( Fixture_Relation_Loader_Interface::class, Fixture_Relation_Loader::class );

        $container->set(
            Fixture_Relation_Loader::class,
            fn( Simple_Container $c ): Fixture_Relation_Loader => new Fixture_Relation_Loader(
                $c->get( League_Repository_Interface::class ),
                $c->get( Lazy_Fixture_Team_Resolver::class )
            )
        );

        $container->set(
            Fixture_Relation_Lookup::class,
            fn( Simple_Container $c ): Fixture_Relation_Lookup => new Fixture_Relation_Lookup(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Fixture_Relation_Loader::class )
            )
        );

        $container->set(
            Fixture_Repository_Interface::class,
            fn( Simple_Container $c ): Fixture_Repository_Interface => new Fixture_Repository(
                db: Core_Service_Provider::resolve_wpdb( $c ),
                rubber_repository: $c->get( Rubber_Repository_Interface::class ),
                league_repository: $c->get( League_Repository::class ),
                team_repository: $c->get( Team_Repository_Interface::class ),
                dispatcher: $c->get( Domain_Event_Dispatcher_Interface::class )
            )
        );
        $container->alias( Fixture_Repository::class, Fixture_Repository_Interface::class );
        $container->alias( Team_Fixture_Lock_Interface::class, Fixture_Repository_Interface::class );
        $container->alias( Fixture_Slug_Query_Interface::class, Fixture_Repository_Interface::class );

        $container->set(
            Rubber_Repository_Interface::class,
            fn( Simple_Container $c ): Rubber_Repository_Interface => new Rubber_Repository(
                Core_Service_Provider::resolve_wpdb( $c ),
                $c->get( Registration_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class )
            )
        );
        $container->alias( Rubber_Repository::class, Rubber_Repository_Interface::class );

        $container->set( Results_Checker_Repository_Interface::class, fn( Simple_Container $c ): Results_Checker_Repository_Interface => new Results_Checker_Repository( Core_Service_Provider::resolve_wpdb( $c ) ) );
        $container->alias( Results_Checker_Repository::class, Results_Checker_Repository_Interface::class );

        $container->set( Results_Report_Repository_Interface::class, fn( Simple_Container $c ): Results_Report_Repository_Interface => new Results_Report_Repository( Core_Service_Provider::resolve_wpdb( $c ) ) );
        $container->alias( Results_Report_Repository::class, Results_Report_Repository_Interface::class );

        $container->set(
            Result_Repository_Interface::class,
            fn( Simple_Container $c ): Result_Repository_Interface => new Result_Repository(
                $c->get( Results_Report_Repository_Interface::class ),
                Core_Service_Provider::resolve_wpdb( $c )
            )
        );
        $container->alias( Result_Repository::class, Result_Repository_Interface::class );
    }

    /**
     * Registers fixture service definitions and aliases in the container.
     *
     * @param Simple_Container $container Container used to register fixture services, factories, dependencies, and backward-compatible aliases.
     *
     * @return void
     */
    private function register_services( Simple_Container $container ): void {

        $container->set( Fixture_Link_Service_Interface::class, fn(): Fixture_Link_Service_Interface => new Fixture_Link_Service() );
        $container->alias( Fixture_Link_Service::class, Fixture_Link_Service_Interface::class );

        $container->set( Fixture_Club_Membership_Query::class, fn( Simple_Container $c ): Fixture_Club_Membership_Query => new Fixture_Club_Membership_Query( $c->get( Club_Repository_Interface::class ) ) );

        $container->set(
            Get_Fixture_Presentation_Row_Handler::class,
            fn( Simple_Container $c ): Get_Fixture_Presentation_Row_Handler => new Get_Fixture_Presentation_Row_Handler(
                $c->get( Competition_Event_Lookup_Interface::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                $c->get( Fixture_Link_Service_Interface::class ),
                $c->get( Fixture_Permission_Service_Interface::class ),
                $c->get( Fixture_Club_Membership_Query::class )
            )
        );

        $container->set(
            Fixture_Permission_Service_Interface::class,
            fn( Simple_Container $c ): Fixture_Permission_Service_Interface => new Fixture_Permission_Service(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Registration_Service_Interface::class ),
                $c->get( Option_Service::class )->get_options()
            )
        );
        $container->alias( Fixture_Permission_Service::class, Fixture_Permission_Service_Interface::class );

        $container->set(
            Fixture_Detail_Service_Interface::class,
            fn( Simple_Container $c ): Fixture_Detail_Service_Interface => new Fixture_Detail_Service(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                $c->get( Competition_Service::class ),
                $c->get( Team_Service_Interface::class ),
                $c->get( Fixture_Permission_Service_Interface::class ),
                $c->get( Fixture_Link_Service_Interface::class )
            )
        );
        $container->alias( Fixture_Detail_Service::class, Fixture_Detail_Service_Interface::class );

        $container->set(
            Fixture_Service_Interface::class,
            fn( Simple_Container $c ): Fixture_Service_Interface => new Fixture_Service(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                $c->get( Domain_Event_Dispatcher_Interface::class ),
                $c->get( Clock_Interface::class ),
                $c->get( Fixture_Permission_Service_Interface::class ),
                $c->get( Fixture_Detail_Service_Interface::class )
            )
        );
        $container->alias( Fixture_Service::class, Fixture_Service_Interface::class );

        $container->set(
            Fixture_Maintenance_Service_Interface::class,
            function ( Simple_Container $c ): Fixture_Maintenance_Service_Interface {
                /** @var Fixture_Result_Manager $result_manager */
                $result_manager = $c->get( Fixture_Result_Manager_Interface::class );

                return $result_manager->get_fixture_maintenance_service();
            }
        );
        $container->alias( Fixture_Maintenance_Service::class, Fixture_Maintenance_Service_Interface::class );

        $container->set(
            Fixture_Details_Assembler::class,
            fn( Simple_Container $c ): Fixture_Details_Assembler => new Fixture_Details_Assembler(
                $c->get( League_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Competition_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Fixture_Link_Service_Interface::class ),
                $c->get( Fixture_Permission_Service_Interface::class ),
                $c->get( Club_Role_Repository_Interface::class )
            )
        );
    }

    /**
     * Registers result-related services, managers, validators, orchestrators, and notifier aliases in the container.
     *
     * @param Simple_Container $container Container used to define result service factories, dependencies, and aliases.
     *
     * @return void
     */
    private function register_result_services( Simple_Container $container ): void {
        $container->set(
            Result_Reporting_Service_Interface::class,
            fn( Simple_Container $c ): Result_Reporting_Service_Interface => new Result_Reporting_Service(
                $c->get( League_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Competition_Repository_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Option_Gateway_Interface::class )
            )
        );
        $container->alias( Result_Reporting_Service::class, Result_Reporting_Service_Interface::class );

        $container->set(
            Fixture_Finalization_Service::class,
            fn( Simple_Container $c ): Fixture_Finalization_Service => new Fixture_Finalization_Service(
                $c->get( Clock_Interface::class ),
                $c->get( Standings_Service_Interface::class ),
                $c->get( Knockout_Progression_Service::class ),
                $c->get( Domain_Event_Dispatcher_Interface::class )
            )
        );

        $container->set(
            Rubber_Result_Manager::class,
            fn( Simple_Container $c ): Rubber_Result_Manager => new Rubber_Result_Manager(
                $c->get( Score_Validation_Service::class ),
                $c->get( League_Service_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                $c->get( Player_Validation_Service::class )
            )
        );

        $container->set( Result_Calculator::class, fn(): Result_Calculator => new Result_Calculator() );

        $container->set(
            Fixture_Result_Manager_Interface::class,
            function ( Simple_Container $c ): Fixture_Result_Manager_Interface {
                $result_manager = new Fixture_Result_Manager(
                    $c->get( Result_Reporting_Service_Interface::class ),
                    $c->get( Result_Service::class ),
                    $c->get( Knockout_Progression_Service::class ),
                    $c->get( Fixture_Finalization_Service::class ),
                    $c->get( League_Service_Interface::class ),
                    $c->get( Score_Validation_Service::class ),
                    $c->get( Settings_Service_Interface::class ),
                    $c->get( Registration_Service_Interface::class ),
                    $c->get( Player_Validation_Service::class ),
                    $c->get( Domain_Event_Dispatcher_Interface::class ),
                    $c->get( Team_Repository_Interface::class ),
                    $c->get( League_Team_Repository_Interface::class ),
                    $c->get( League_Repository_Interface::class ),
                    $c->get( Rubber_Repository_Interface::class ),
                    $c->get( Results_Checker_Repository_Interface::class ),
                    $c->get( Fixture_Repository_Interface::class ),
                    $c->get( Rubber_Result_Manager::class ),
                    $c->get( Fixture_Permission_Service_Interface::class ),
                    $c->get( Standings_Service_Interface::class ),
                    $c->get( Clock_Interface::class ),
                    null,
                    $c->get( Result_Calculator::class )
                );

                $maintenance_service = new Fixture_Maintenance_Service(
                    $c->get( Fixture_Repository_Interface::class ),
                    $c->get( League_Repository_Interface::class ),
                    $c->get( Results_Report_Repository_Interface::class ),
                    $c->get( Settings_Service_Interface::class ),
                    $result_manager,
                    $c->get( Domain_Event_Dispatcher_Interface::class ),
                    $c->get( Clock_Interface::class )
                );
                $result_manager->set_fixture_maintenance_service( $maintenance_service );

                return $result_manager;
            }
        );
        $container->alias( Fixture_Result_Manager::class, Fixture_Result_Manager_Interface::class );

        $container->set(
            Pending_Result_Orchestrator_Interface::class,
            fn( Simple_Container $c ): Pending_Result_Orchestrator_Interface => new Pending_Result_Orchestration_Service(
                $c->get( Option_Service::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Fixture_Maintenance_Service_Interface::class )
            )
        );
        $container->alias( Pending_Result_Orchestration_Service::class, Pending_Result_Orchestrator_Interface::class );

        $container->set(
            Result_Service::class,
            fn( Simple_Container $c ): Result_Service => new Result_Service(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Option_Service::class ),
                $c->get( Template_Renderer_Interface::class ),
                $c->get( Mailer_Interface::class ),
                $c->get( Clock_Interface::class ),
                $c->get( League_Repository_Interface::class ),
                $c->get( Domain_Event_Dispatcher_Interface::class )
            )
        );
        $container->alias( Fixture_Result_Notifier_Interface::class, Result_Service::class );

        $container->set( Score_Validation_Service::class, fn(): Score_Validation_Service => new Score_Validation_Service() );

        $container->set(
            Results_Checker_Manager_Interface::class,
            function ( Simple_Container $c ): Results_Checker_Manager_Interface {
                return new Results_Checker_Manager(
                    $c->get( Results_Checker_Repository_Interface::class ),
                    $c->get( Fixture_Result_Manager_Interface::class ),
                    $c->get( League_Repository_Interface::class ),
                    $c->get( Fixture_Repository_Interface::class ),
                    $c->get( Domain_Event_Dispatcher_Interface::class ),
                    $c->get( Clock_Interface::class )
                );
            }
        );
        $container->alias( Results_Checker_Manager::class, Results_Checker_Manager_Interface::class );
    }

    /**
     * Registers fixture-related event listener services in the container and subscribes them to supported domain events when a domain event dispatcher is available.
     *
     * @param Simple_Container $container Container used to define listener services, aliases, and resolve dependencies for event subscriptions.
     *
     * @return void
     */
    private function register_event_listeners( Simple_Container $container ): void {
        $container->set(
            Schedule_Fixture_Report_Listener::class,
            fn( Simple_Container $c ): Schedule_Fixture_Report_Listener => new Schedule_Fixture_Report_Listener(
                $c->get( Scheduler_Interface::class ),
                $c->get( Result_Reporting_Service_Interface::class )
            )
        );

        $container->set(
            Fixture_Scheduled_Listener::class,
            fn( Simple_Container $c ): Fixture_Scheduled_Listener => new Fixture_Scheduled_Listener( $c->get( Event_Dispatcher_Interface::class ) )
        );

        $container->set(
            Notify_Fixture_Result_Favourites_Handler::class,
            fn( Simple_Container $c ): Notify_Fixture_Result_Favourites_Handler => new Notify_Fixture_Result_Favourites_Handler(
                $c->get( Fixture_Result_Notifier_Interface::class ),
                $c->get( Fixture_Repository_Interface::class )
            )
        );

        $container->set(
            Fixture_Result_Recorded_Listener::class,
            fn( Simple_Container $c ): Fixture_Result_Recorded_Listener => new Fixture_Result_Recorded_Listener(
                $c->get( Event_Dispatcher_Interface::class ),
                $c->get( Fixture_Result_Notifier_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->has( Async_Domain_Event_Queue_Interface::class ) ? $c->get( Async_Domain_Event_Queue_Interface::class ) : null,
                $c->get( Notify_Fixture_Result_Favourites_Handler::class )
            )
        );

        if ( $container->has( Async_Domain_Event_Queue_Interface::class ) ) {
            /** @var Async_Domain_Event_Queue_Interface $queue */
            $queue = $container->get( Async_Domain_Event_Queue_Interface::class );
            $queue->register_async_handler(
                Fixture_Result_Recorded_Event::class,
                function ( Fixture_Result_Recorded_Event $event ) use ( $container ): void {
                    /** @var Notify_Fixture_Result_Favourites_Handler $handler */
                    $handler = $container->get( Notify_Fixture_Result_Favourites_Handler::class );
                    $handler->handle( $event );
                }
            );
        }

        $container->set(
            Fixture_Notifier_Interface::class,
            fn( Simple_Container $c ): Fixture_Notifier_Interface => new Notification_Service_Fixture_Notifier(
                $c->get( Notification_Service::class )
            )
        );

        $container->set(
            Fixture_Notification_Listener::class,
            fn( Simple_Container $c ): Fixture_Notification_Listener => new Fixture_Notification_Listener(
                $c->get( Fixture_Notifier_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->has( Async_Domain_Event_Queue_Interface::class ) ? $c->get( Async_Domain_Event_Queue_Interface::class ) : null
            )
        );

        $container->set(
            Fixture_Result_Notification_Requested_Listener::class,
            fn( Simple_Container $c ): Fixture_Result_Notification_Requested_Listener => new Fixture_Result_Notification_Requested_Listener(
                $c->get( Fixture_Notifier_Interface::class ),
                $c->get( Fixture_Repository_Interface::class )
            )
        );

        $container->set(
            Result_Error_Detected_Listener::class,
            fn( Simple_Container $c ): Result_Error_Detected_Listener => new Result_Error_Detected_Listener(
                $c->get( Fixture_Notifier_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Results_Checker_Repository_Interface::class )
            )
        );

        $notification_events = array(
            Fixture_Teams_Determined_Event::class,
            Fixture_Date_Changed_Event::class,
            Fixture_Result_Chased_Event::class,
            Fixture_Result_Approval_Chased_Event::class,
            Team_Withdrawn_From_Fixture_Event::class,
        );

        if ( $container->has( Async_Domain_Event_Queue_Interface::class ) ) {
            /** @var Async_Domain_Event_Queue_Interface $notification_queue */
            $notification_queue = $container->get( Async_Domain_Event_Queue_Interface::class );
            foreach ( $notification_events as $notification_event ) {
                $notification_queue->register_async_handler(
                    $notification_event,
                    function ( $event ) use ( $container ): void {
                        /** @var Fixture_Notification_Listener $listener */
                        $listener = $container->get( Fixture_Notification_Listener::class );
                        $listener->handle( $event );
                    }
                );
            }
        }

        $container->set(
            Update_League_Standings_Listener::class,
            fn( Simple_Container $c ): Update_League_Standings_Listener => new Update_League_Standings_Listener(
                $c->get( Standings_Service_Interface::class ),
                $c->get( League_Repository_Interface::class )
            )
        );

        if ( $container->has( Domain_Event_Dispatcher_Interface::class ) ) {
            /** @var Domain_Event_Dispatcher_Interface $dispatcher */
            $dispatcher = $container->get( Domain_Event_Dispatcher_Interface::class );
            $dispatcher->subscribe(
                Fixture_Result_Finalized_Event::class,
                function ( Fixture_Result_Finalized_Event $event ) use ( $container ): void {
                    /** @var Update_League_Standings_Listener $listener */
                    $listener = $container->get( Update_League_Standings_Listener::class );
                    $listener( $event );
                }
            );
            $dispatcher->subscribe(
                Fixture_Result_Finalized_Event::class,
                function ( Fixture_Result_Finalized_Event $event ) use ( $container ): void {
                    /** @var Schedule_Fixture_Report_Listener $listener */
                    $listener = $container->get( Schedule_Fixture_Report_Listener::class );
                    $listener( $event );
                }
            );
            foreach ( $notification_events as $notification_event ) {
                $dispatcher->subscribe(
                    $notification_event,
                    function ( $event ) use ( $container ): void {
                        /** @var Fixture_Notification_Listener $listener */
                        $listener = $container->get( Fixture_Notification_Listener::class );
                        $listener( $event );
                    }
                );
            }
            $dispatcher->subscribe(
                Fixture_Result_Notification_Requested_Event::class,
                function ( Fixture_Result_Notification_Requested_Event $event ) use ( $container ): void {
                    /** @var Fixture_Result_Notification_Requested_Listener $listener */
                    $listener = $container->get( Fixture_Result_Notification_Requested_Listener::class );
                    $listener( $event );
                }
            );
            $dispatcher->subscribe(
                Result_Error_Detected_Event::class,
                function ( Result_Error_Detected_Event $event ) use ( $container ): void {
                    /** @var Result_Error_Detected_Listener $listener */
                    $listener = $container->get( Result_Error_Detected_Listener::class );
                    $listener( $event );
                }
            );
            $dispatcher->subscribe(
                Fixture_Scheduled_Event::class,
                function ( Fixture_Scheduled_Event $event ) use ( $container ): void {
                    /** @var Fixture_Scheduled_Listener $listener */
                    $listener = $container->get( Fixture_Scheduled_Listener::class );
                    $listener( $event );
                }
            );
            $dispatcher->subscribe(
                Fixture_Result_Recorded_Event::class,
                function ( Fixture_Result_Recorded_Event $event ) use ( $container ): void {
                    /** @var Fixture_Result_Recorded_Listener $listener */
                    $listener = $container->get( Fixture_Result_Recorded_Listener::class );
                    $listener( $event );
                }
            );
        }
    }

    /**
     * Registers fixture-related shortcode and AJAX controllers and adapters in the container.
     *
     * @param Simple_Container $container Container used to define controller services and aliases for shortcode and AJAX integrations.
     *
     * @return void
     */
    private function register_controllers_and_adaptors( Simple_Container $container ): void {
        $container->set(
            Fixture_Shortcode_Controller::class,
            fn( Simple_Container $c ): Fixture_Shortcode_Controller => new Fixture_Shortcode_Controller(
                $c->get( Fixture_Shortcode_Adapter::class )
            )
        );

        // AJAX Controller. Adapter is registered in Presentation_Service_Provider.
        $container->set(
            Fixture_Ajax_Controller::class,
            fn( Simple_Container $c ): Fixture_Ajax_Controller => new Fixture_Ajax_Controller(
                $c->get( Fixture_Ajax_Adapter::class ),
                $c->get( Http_Request_Interface::class )
            )
        );
    }

    /**
     * Registers fixture query finder and query handler services in the container, including aliases for resolving fixture listings, fixture details, daily matches, latest results, match scores, match headers, and match details.
     *
     * @param Simple_Container $container Container used to define query-related services, aliases, and dependencies.
     *
     * @return void
     */
    private function register_query_handlers( Simple_Container $container ): void {
        $container->set(
            Fixture_Listing_Finder_Interface::class,
            fn( Simple_Container $c ): Fixture_Listing_Finder_Interface => new Legacy_Fixture_Listing_Finder(
                $c->get( Fixture_Repository_Interface::class )
            )
        );
        $container->alias( Legacy_Fixture_Listing_Finder::class, Fixture_Listing_Finder_Interface::class );

        // Query Handlers.
        $container->set(
            Get_Fixture_Details_Handler::class,
            fn( Simple_Container $c ): Get_Fixture_Details_Handler => new Get_Fixture_Details_Handler(
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Fixture_Details_Assembler::class )
            )
        );

        $container->set(
            Get_Daily_Matches_Handler::class,
            fn( Simple_Container $c ): Get_Daily_Matches_Handler => new Get_Daily_Matches_Handler(
                $c->get( Fixture_Listing_Finder_Interface::class )
            )
        );

        $container->set(
            Get_Latest_Results_Handler::class,
            fn( Simple_Container $c ): Get_Latest_Results_Handler => new Get_Latest_Results_Handler(
                $c->get( Fixture_Listing_Finder_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Competition_Repository_Interface::class )
            )
        );

        $container->set(
            Get_Match_Score_Handler::class,
            fn( Simple_Container $c ): Get_Match_Score_Handler => new Get_Match_Score_Handler(
                $c->get( Fixture_Detail_Service_Interface::class )
            )
        );

        $container->set(
            Get_Match_Header_Handler::class,
            fn( Simple_Container $c ): Get_Match_Header_Handler => new Get_Match_Header_Handler(
                $c->get( Fixture_Detail_Service_Interface::class )
            )
        );

        $container->set(
            Get_Match_Detail_Handler::class,
            fn( Simple_Container $c ): Get_Match_Detail_Handler => new Get_Match_Detail_Handler(
                $c->get( Fixture_Detail_Service_Interface::class ),
                $c->get( Player_Reader_Interface::class )
            )
        );
    }
}
