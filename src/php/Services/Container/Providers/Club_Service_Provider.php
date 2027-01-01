<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Container\Providers;

use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Event_Team_Reader_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Finder_Interface;
use Racketmanager\Application\Club\Ports\Club_Authorization_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Command_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Role_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Validator_Factory_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Club\Queries\Get_Club_Competitions_Handler;
use Racketmanager\Application\Club\Queries\Get_Club_Handler;
use Racketmanager\Application\Club\Queries\Get_Club_Invoices_Handler;
use Racketmanager\Application\Club\Queries\Get_Club_Players_Handler;
use Racketmanager\Application\Club\Queries\Get_Club_Role_Modal_Handler;
use Racketmanager\Application\Club\Queries\Get_Club_Roles_Handler;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Application\General\Queries\Get_Team_Order_Handler;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Services\Player_Service;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Controller;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Repositories\Club_Repository;
use Racketmanager\Repositories\Club_Role_Repository;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Services\Fixture\Fixture_Relation_Lookup;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Repositories\Registration_Repository;
use Racketmanager\Repositories\Team_Repository;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Validator\Club_Validator_Factory;

/**
 * Service provider for Club and Team bounded context.
 */
final readonly class Club_Service_Provider implements Service_Provider_Interface {
    /**
     * Register services.
     *
     * @param Simple_Container $container Simple container.
     *
     * @return void
     */
    public function register( Simple_Container $container ): void {
        // Repositories.
        $container->set( Club_Repository_Interface::class, fn( Simple_Container $c ): Club_Repository_Interface => new Club_Repository( Core_Service_Provider::resolve_wpdb( $c ) ) );
        $container->alias( Club_Repository::class, Club_Repository_Interface::class );

        $container->set( Registration_Repository_Interface::class, fn( Simple_Container $c ): Registration_Repository_Interface => new Registration_Repository( Core_Service_Provider::resolve_wpdb( $c ) ) );
        $container->alias( Registration_Repository::class, Registration_Repository_Interface::class );

        $container->set( Club_Role_Repository_Interface::class, fn( Simple_Container $c ): Club_Role_Repository_Interface => new Club_Role_Repository( $c->get( User_Repository_Interface::class ), Core_Service_Provider::resolve_wpdb( $c ) ) );
        $container->alias( Club_Role_Repository::class, Club_Role_Repository_Interface::class );

        $container->set(
            Team_Repository_Interface::class,
            fn( Simple_Container $c ): Team_Repository_Interface => new Team_Repository(
                Core_Service_Provider::resolve_wpdb( $c ),
                $c->get( Player_Repository_Interface::class ),
                fn() => $c->get( Fixture_Relation_Lookup::class )
            )
        );
        $container->alias( Team_Repository::class, Team_Repository_Interface::class );

        // Services.
        $container->set(
            Club_Service::class,
            fn( Simple_Container $c ): Club_Service => new Club_Service(
                $c->get( Club_Repository_Interface::class ),
                $c->get( Registration_Repository_Interface::class ),
                $c->get( Club_Role_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Team_Repository_Interface::class ),
                $c->get( Player_Service::class ),
                $c->get( Option_Service::class )
            )
        );
        $container->alias( Club_Query_Service_Interface::class, Club_Service::class );
        $container->alias( Club_Command_Service_Interface::class, Club_Service::class );
        $container->alias( Club_Role_Service_Interface::class, Club_Service::class );
        $container->alias( Club_Authorization_Service_Interface::class, Club_Service::class );

        $container->set(
            Registration_Service_Interface::class,
            fn( Simple_Container $c ): Registration_Service_Interface => new Registration_Service(
                $c->get( Option_Service::class ),
                $c->get( Registration_Repository_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Player_Service::class ),
                $c->get( Mailer_Interface::class ),
                $c->get( Clock_Interface::class ),
                $c->get( Domain_Event_Dispatcher_Interface::class )
            )
        );
        $container->alias( Registration_Service::class, Registration_Service_Interface::class );

        $container->set(
            Team_Service_Interface::class,
            fn( Simple_Container $c ): Team_Service_Interface => new Team_Service(
                $c->get( Team_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Event_Repository_Interface::class ),
                $c->get( Player_Service::class ),
                $c->get( Fixture_Repository_Interface::class ),
                $c->get( Event_Query_Service::class )
            )
        );
        $container->alias( Team_Service::class, Team_Service_Interface::class );

        // Validator Factory.
        $container->set(
            Club_Validator_Factory_Interface::class,
            fn( Simple_Container $c ): Club_Validator_Factory_Interface => new Club_Validator_Factory(
                club_role_repository: $c->has( Club_Role_Repository_Interface::class ) ? $c->get( Club_Role_Repository_Interface::class ) : null,
                player_repository: $c->has( Player_Repository_Interface::class ) ? $c->get( Player_Repository_Interface::class ) : null,
                user_repository: $c->has( User_Repository_Interface::class ) ? $c->get( User_Repository_Interface::class ) : null,
                club_repository: $c->has( Club_Repository_Interface::class ) ? $c->get( Club_Repository_Interface::class ) : null,
            )
        );
        $container->alias( Club_Validator_Factory::class, Club_Validator_Factory_Interface::class );

        // Query Handlers.
        $container->set(
            Get_Club_Handler::class,
            fn( Simple_Container $c ): Get_Club_Handler => new Get_Club_Handler(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Authorization_Service_Interface::class ),
                $c->get( Settings_Service_Interface::class ),
                $c->get( Security_Service_Interface::class )
            )
        );

        $container->set(
            Get_Club_Players_Handler::class,
            fn( Simple_Container $c ): Get_Club_Players_Handler => new Get_Club_Players_Handler(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Authorization_Service_Interface::class ),
                $c->get( Player_Reader_Interface::class ),
                $c->get( Registration_Service_Interface::class ),
                $c->get( Option_Gateway_Interface::class )
            )
        );

        $container->set(
            Get_Club_Roles_Handler::class,
            fn( Simple_Container $c ): Get_Club_Roles_Handler => new Get_Club_Roles_Handler(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Role_Service_Interface::class )
            )
        );

        $container->set(
            Get_Club_Role_Modal_Handler::class,
            fn( Simple_Container $c ): Get_Club_Role_Modal_Handler => new Get_Club_Role_Modal_Handler(
                $c->get( Club_Role_Service_Interface::class )
            )
        );

        $container->set(
            Get_Club_Competitions_Handler::class,
            fn( Simple_Container $c ): Get_Club_Competitions_Handler => new Get_Club_Competitions_Handler(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Authorization_Service_Interface::class ),
                $c->get( Competition_Event_Query_Interface::class ),
                $c->get( Competition_Finder_Interface::class ),
                $c->get( Competition_Repository_Interface::class ),
                $c->get( Event_Team_Reader_Interface::class )
            )
        );

        $container->set(
            Get_Club_Invoices_Handler::class,
            fn( Simple_Container $c ): Get_Club_Invoices_Handler => new Get_Club_Invoices_Handler(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Authorization_Service_Interface::class ),
                $c->get( Invoice_Query_Service_Interface::class ),
                $c->get( Settings_Service_Interface::class ),
                $c->get( Option_Gateway_Interface::class )
            )
        );

        $container->set(
            Get_Team_Order_Handler::class,
            fn( Simple_Container $c ): Get_Team_Order_Handler => new Get_Team_Order_Handler(
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Event_Repository_Interface::class )
            )
        );

        // Shortcode Adapter (autowired via container class resolution).

        // AJAX Adapter & Controller.
        $container->set(
            Club_Ajax_Adapter::class,
            fn( Simple_Container $c ): Club_Ajax_Adapter => new Club_Ajax_Adapter(
                $c->get( Security_Service_Interface::class ),
                $c->get( Json_Response_Factory_Interface::class ),
                $c->get( Club_Query_Service_Interface::class ),
                $c->get( Club_Command_Service_Interface::class ),
                $c->get( Club_Role_Service_Interface::class ),
                $c->get( Registration_Service_Interface::class ),
                $c->get( User_Repository_Interface::class ),
                $c->get( Club_Role_Repository_Interface::class ),
                $c->get( \Racketmanager\Domain\Ports\Lta_Player_Lookup_Interface::class ),
                $c->get( Club_Authorization_Service_Interface::class ),
                $c->get( Player_Repository_Interface::class ),
                $c->get( Club_Repository_Interface::class ),
                $c->get( Club_Validator_Factory_Interface::class )
            )
        );

        $container->set(
            Club_Ajax_Controller::class,
            fn( Simple_Container $c ): Club_Ajax_Controller => new Club_Ajax_Controller(
                $c->get( Club_Ajax_Adapter::class ),
                $c->get( Http_Request_Interface::class )
            )
        );
    }
}
