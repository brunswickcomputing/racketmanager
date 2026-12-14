<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Helpers;

use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Team;

/**
 * Builds the fixture row collaborators required by Event_Shortcode_Adapter.
 */
trait Creates_Event_Row_Collaborators {
    protected function create_fixture_row_handler( ?Club_Repository_Interface $clubs = null, array $team_names = array() ): Get_Fixture_Presentation_Row_Handler {
        $teams = $this->createStub( Team_Service_Interface::class );
        $teams->method( 'get_team_details' )->willReturnCallback(
            static function ( int $id ) use ( $team_names ): Team_Details_DTO {
                $team = new Team();
                $team->set_id( $id );
                $team->set_name( $team_names[ $id ] ?? '' );
                return new Team_Details_DTO( $team, null, null );
            }
        );
        $teams->method( 'derive_team_details' )->willReturnCallback( static fn(): Team_Details_DTO => new Team_Details_DTO( new Team(), null, null ) );

        return new Get_Fixture_Presentation_Row_Handler(
            $this->createStub( Competition_Event_Lookup_Interface::class ),
            $teams,
            $this->createStub( Rubber_Repository_Interface::class ),
            $this->createStub( Fixture_Link_Service_Interface::class ),
            $this->createStub( Fixture_Permission_Service_Interface::class ),
            new Fixture_Club_Membership_Query( $clubs ?? $this->createStub( Club_Repository_Interface::class ) )
        );
    }

    protected function create_current_user( int $id = 0 ): Current_User_Interface {
        $user = $this->createStub( Current_User_Interface::class );
        $user->method( 'id' )->willReturn( $id );
        return $user;
    }
}
