<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Container\Providers;

use Racketmanager\Application\Tournament\Ports\Tournament_Finder_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Application\General\Queries\Get_Alert_Handler;
use Racketmanager\Application\General\Queries\Get_Player_Handler;
use Racketmanager\Application\General\Queries\Get_Player_Search_Handler;
use Racketmanager\Application\General\Queries\Get_Players_Handler;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Player\Commands\Create_Player_Handler;
use Racketmanager\Application\Player\Commands\Update_Player_Handler;
use Racketmanager\Application\Player\Ports\Player_Query_Service_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Player\Ports\Player_Lookup_Interface;
use Racketmanager\Application\Player\Ports\Player_Directory_Interface;
use Racketmanager\Application\Player\Ports\Player_Competition_Roster_Interface;
use Racketmanager\Application\Player\Ports\Player_Error_Reader_Interface;
use Racketmanager\Application\Player\Ports\Player_Club_Association_Interface;
use Racketmanager\Application\Player\Ports\Player_Rating_Scheduler_Interface;
use Racketmanager\Application\Player\Ports\Player_Registration_Interface;
use Racketmanager\Application\Player\Ports\Player_Stats_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Player\Queries\Get_Player_Details_Handler;
use Racketmanager\Application\Player\Queries\Search_Players_Handler;
use Racketmanager\Domain\Ports\Rating_Gateway_Interface;
use Racketmanager\RacketManager;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Services\Fixture\Fixture_Relation_Loader;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Error_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Statistics_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Repositories\Player_Error_Repository;
use Racketmanager\Repositories\Player_Repository;
use Racketmanager\Repositories\Player_Statistics_Repository;
use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Fixture\Fixture_Relation_Lookup;
use Racketmanager\Services\Player_Query_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Player_Stats_Service;
use Racketmanager\Services\Validator\Player_Details_Validator;
use Racketmanager\Services\Validator\Player_Validation_Service;

/**
 * Service provider for Player bounded context.
 */
final readonly class Player_Service_Provider implements Service_Provider_Interface {
    /**
     * Initialises the instance with an optional racket manager.
     *
     * @param RacketManager|null $app Optional racket manager instance.
     *
     * @return void
     */
    public function __construct(
        private ?RacketManager $app = null
    ) {}

    /**
     * Registers player-related repositories, services, validators, and handlers in the container.
     *
     * @param Simple_Container $container Container used to define services and aliases.
     *
     * @return void
     */
    public function register( Simple_Container $container ): void {
        $app = $this->app;

        // Repositories.
        $container->set( Player_Repository_Interface::class, fn( Simple_Container $c ): Player_Repository_Interface => new Player_Repository( Core_Service_Provider::resolve_wpdb( $c ) ) );
        $container->alias( Player_Repository::class, Player_Repository_Interface::class );

        $container->set( Player_Error_Repository_Interface::class, fn( Simple_Container $c ): Player_Error_Repository_Interface => new Player_Error_Repository( Core_Service_Provider::resolve_wpdb( $c ) ) );
        $container->alias( Player_Error_Repository::class, Player_Error_Repository_Interface::class );

        $container->set( Player_Statistics_Repository_Interface::class, fn( Simple_Container $c ): Player_Statistics_Repository_Interface => new Player_Statistics_Repository( Core_Service_Provider::resolve_wpdb( $c ) ) );
        $container->alias( Player_Statistics_Repository::class, Player_Statistics_Repository_Interface::class );

        // Services.
        $container->set(
            Player_Query_Service_Interface::class,
            fn( Simple_Container $c ): Player_Query_Service_Interface => new Player_Query_Service(
                $c->get( Player_Statistics_Repository_Interface::class ),
                $c->get( Competition_Repository_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Rubber_Repository_Interface::class ),
                fn() => $c->get( Event_Query_Service::class ),
                fn() => $c->get( League_Query_Service_Interface::class ),
                $c->get( Fixture_Relation_Loader::class ),
                fn() => $c->get( Fixture_Relation_Lookup::class )
            )
        );
        $container->alias( Player_Query_Service::class, Player_Query_Service_Interface::class );

        $container->set(
            Player_Stats_Service_Interface::class,
            fn( Simple_Container $c ): Player_Stats_Service_Interface => new Player_Stats_Service(
                $c->get( Player_Query_Service_Interface::class )
            )
        );
        $container->alias( Player_Stats_Service::class, Player_Stats_Service_Interface::class );

        $container->set(
            Player_Details_Validator::class,
            fn( Simple_Container $c ): Player_Details_Validator => new Player_Details_Validator(
                $c->get( Player_Repository_Interface::class )
            )
        );

        $container->set(
            Player_Service::class,
            fn( Simple_Container $c ): Player_Service => new Player_Service(
                $app,
                $c->get( Player_Repository_Interface::class ),
                $c->get( Player_Error_Repository_Interface::class ),
                $c->get( Club_Role_Repository_Interface::class ),
                $c->get( Rating_Gateway_Interface::class ),
                $c->get( League_Team_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Registration_Repository_Interface::class ),
                $c->get( Mailer_Interface::class ),
                $c->get( Player_Details_Validator::class )
            )
        );
        $container->alias( Player_Reader_Interface::class, Player_Service::class );
        $container->alias( Player_Lookup_Interface::class, Player_Service::class );
        $container->alias( Player_Directory_Interface::class, Player_Service::class );
        $container->alias( Player_Competition_Roster_Interface::class, Player_Service::class );
        $container->alias( Player_Error_Reader_Interface::class, Player_Service::class );
        $container->alias( Player_Club_Association_Interface::class, Player_Service::class );
        $container->alias( Player_Rating_Scheduler_Interface::class, Player_Service::class );
        $container->alias( Player_Registration_Interface::class, Player_Service::class );

        $container->set(
            Player_Validation_Service::class,
            fn( Simple_Container $c ): Player_Validation_Service => new Player_Validation_Service(
                $c->get( Registration_Service_Interface::class ),
                $c->get( Results_Checker_Repository_Interface::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Player_Details_Validator::class )
            )
        );

        // Query Handlers.
        $container->set(
            Get_Players_Handler::class,
            fn( Simple_Container $c ): Get_Players_Handler => new Get_Players_Handler(
                $c->get( Player_Repository_Interface::class ),
                $c->get( User_Repository_Interface::class )
            )
        );

        $container->set(
            Get_Player_Handler::class,
            fn( Simple_Container $c ): Get_Player_Handler => new Get_Player_Handler(
                $c->get( Player_Query_Service_Interface::class ),
                $c->get( Player_Stats_Service_Interface::class ),
                $c->get( Player_Lookup_Interface::class ),
                $c->get( Registration_Service_Interface::class ),
                $c->get( Tournament_Finder_Interface::class )
            )
        );

        $container->set(
            Get_Player_Search_Handler::class,
            fn( Simple_Container $c ): Get_Player_Search_Handler => new Get_Player_Search_Handler(
                $c->get( Player_Repository_Interface::class )
            )
        );

        // Application Command Handlers.
        $container->set(
            Update_Player_Handler::class,
            fn( Simple_Container $c ): Update_Player_Handler => new Update_Player_Handler(
                $c->get( Player_Registration_Interface::class )
            )
        );

        $container->set(
            Create_Player_Handler::class,
            fn( Simple_Container $c ): Create_Player_Handler => new Create_Player_Handler(
                $c->get( Player_Registration_Interface::class )
            )
        );

        // Application Query Handlers.
        $container->set(
            Get_Player_Details_Handler::class,
            fn( Simple_Container $c ): Get_Player_Details_Handler => new Get_Player_Details_Handler(
                $c->get( Player_Repository_Interface::class )
            )
        );

        $container->set(
            Search_Players_Handler::class,
            fn( Simple_Container $c ): Search_Players_Handler => new Search_Players_Handler(
                player_search_handler: $c->get( Get_Player_Search_Handler::class ),
                alert_handler: $c->get( Get_Alert_Handler::class )
            )
        );
    }
}
