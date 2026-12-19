<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Helpers;

use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Command_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Payment_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Finder_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Event_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Draw_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Fixture_Query_Interface;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Repositories\League_Repository;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Application\Competition\Ports\Competition_Event_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Rating_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Finder_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Config_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Command_Interface;
use Racketmanager\Application\Competition\Ports\Competition_League_Setup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Scheduled_Tasks_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Plan_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Setup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Listing_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Fixture\Fixture_Detail_Service;
use Racketmanager\Services\Fixture_Service;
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
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;

trait Creates_Test_Container {
    protected function create_test_container(
        array $teams = [
            '1' => [ 'name' => 'Red Club 1st Team', 'type' => 'T' ],
            '2' => [ 'name' => 'Blue Club 2nd Team', 'type' => 'T' ],
        ],
    ): Simple_Container {
        $container    = new Simple_Container();
        $team_service = $this->createStub( Team_Service::class );

        $team_dtos = [];
        foreach ( $teams as $id => $info ) {
            $entity = $this->createStub( Team::class );
            $entity->method( 'get_name' )->willReturn( $info['name'] );
            $entity->method( 'get_team_type' )->willReturn( $info['type'] );
            $entity->method( 'get_id' )->willReturn( (int) $id );
            ( new \ReflectionProperty( Team::class, 'id' ) )->setValue( $entity, (int) $id );
            $team_dtos[ (int) $id ] = new Team_Details_DTO( team: $entity );
        }

        $team_service->method( 'get_team_details' )->willReturnCallback(
            static fn( $id ) => $team_dtos[ (int) $id ] ?? null
        );

        $default_competition_service = $this->createStub( Competition_Service::class );
        $container->set( Competition_Service::class, fn() => $default_competition_service );
        $container->set( Competition_Event_Reader_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_Event_Removal_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_Rating_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_Event_Lookup_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_Lookup_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_Finder_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_Event_Query_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_Overview_Query_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_Participant_Query_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_Config_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_Season_Command_Interface::class, fn() => $default_competition_service );
        $container->set( Competition_League_Setup_Interface::class, fn() => $default_competition_service );
        $container->set( Club_Query_Service_Interface::class, fn() => $this->createStub( Club_Service::class ) );
        $container->set( Finance_Service::class, fn() => $this->createStub( Finance_Service::class ) );
        $container->alias( Invoice_Query_Service_Interface::class, Finance_Service::class );
        $container->alias( Invoice_Command_Service_Interface::class, Finance_Service::class );
        $container->alias( Charge_Service_Interface::class, Finance_Service::class );
        $container->alias( Payment_Service_Interface::class, Finance_Service::class );
        $player_service = $this->createStub( Player_Service::class );
        $container->set( Player_Service::class, fn() => $player_service );
        $container->set( Player_Reader_Interface::class, fn() => $player_service );
        $container->set( Player_Lookup_Interface::class, fn() => $player_service );
        $container->set( Player_Directory_Interface::class, fn() => $player_service );
        $container->set( Player_Competition_Roster_Interface::class, fn() => $player_service );
        $container->set( Player_Error_Reader_Interface::class, fn() => $player_service );
        $container->set( Player_Club_Association_Interface::class, fn() => $player_service );
        $container->set( Player_Rating_Scheduler_Interface::class, fn() => $player_service );
        $container->set( Player_Registration_Interface::class, fn() => $player_service );
        $container->set( Registration_Service_Interface::class, fn() => $this->createStub( Registration_Service::class ) );
        $container->set( Team_Service_Interface::class, fn() => $team_service );
        $default_tournament_service = $this->createStub( Tournament_Service::class );
        $container->set( Tournament_Lookup_Interface::class, fn() => $default_tournament_service );
        $container->set( Tournament_Finder_Interface::class, fn() => $default_tournament_service );
        $container->set( Tournament_Overview_Query_Interface::class, fn() => $default_tournament_service );
        $container->set( Tournament_Event_Query_Interface::class, fn() => $default_tournament_service );
        $container->set( Tournament_Draw_Query_Interface::class, fn() => $default_tournament_service );
        $container->set( Tournament_Player_Query_Interface::class, fn() => $default_tournament_service );
        $container->set( Tournament_Fixture_Query_Interface::class, fn() => $default_tournament_service );
        $container->set( Tournament_Scheduled_Tasks_Interface::class, fn() => $default_tournament_service );
        $container->set( Tournament_Plan_Interface::class, fn() => $default_tournament_service );
        $container->set( Tournament_Setup_Interface::class, fn() => $default_tournament_service );
        $container->set( Tournament_Listing_Interface::class, fn() => $default_tournament_service );
        $container->set( Competition_Entry_Service_Interface::class, fn() => $this->createStub( Competition_Entry_Service::class ) );
        $container->set( Fixture_Service_Interface::class, fn() => $this->createStub( Fixture_Service::class ) );
        $container->set( Fixture_Detail_Service_Interface::class, fn() => $this->createStub( Fixture_Detail_Service::class ) );
        $container->set( Competition_Repository_Interface::class, fn() => $this->createStub( Competition_Repository_Interface::class ) );
        $container->set( Fixture_Repository_Interface::class, fn() => $this->createStub( Fixture_Repository_Interface::class ) );

        return $container;
    }

    protected function configure_league_repository(
        Simple_Container $container,
        int $league_id,
        string $title,
        Competition_Type $type = Competition_Type::LEAGUE,
    ): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $league_mock  = $this->createStub( League::class );
        $event_mock   = new Event();

        $comp_mock               = (object) [ 'type' => $type ];
        $event_mock->set_competition( $comp_mock );
        $league_mock->method( 'get_name' )->willReturn( $title );
        League_Test_Factory::set_property( $league_mock, 'title', $title );
        League_Test_Factory::set_property( $league_mock, 'id', $league_id );
        League_Test_Factory::set_property( $league_mock, 'event', $event_mock );

        $comp_service->method( 'find_league_by_id' )->willReturn( $league_mock );

        $container->set( Competition_Service::class, fn() => $comp_service );
        $container->set( Competition_Event_Reader_Interface::class, fn() => $comp_service );
        $container->set( Competition_Event_Removal_Interface::class, fn() => $comp_service );
        $container->set( Competition_Rating_Interface::class, fn() => $comp_service );
        $container->set( Competition_Event_Lookup_Interface::class, fn() => $comp_service );
        $container->set( Competition_Lookup_Interface::class, fn() => $comp_service );
        $container->set( Competition_Finder_Interface::class, fn() => $comp_service );
        $container->set( Competition_Event_Query_Interface::class, fn() => $comp_service );
        $container->set( Competition_Overview_Query_Interface::class, fn() => $comp_service );
        $container->set( Competition_Participant_Query_Interface::class, fn() => $comp_service );
        $container->set( Competition_Config_Interface::class, fn() => $comp_service );
        $container->set( Competition_Season_Command_Interface::class, fn() => $comp_service );
        $container->set( Competition_League_Setup_Interface::class, fn() => $comp_service );
    }

    protected function create_container_with_services( array $services = [] ): Simple_Container {
        $container = new Simple_Container();
        foreach ( $services as $key => $instance ) {
            $container->set( (string) $key, static fn() => $instance );
        }
        return $container;
    }

    protected function create_app_with_services( array $services = [] ): object {
        $container                = $this->create_container_with_services( $services );
        $app                      = new \stdClass();
        $app->container           = $container;
        return $app;
    }
}
