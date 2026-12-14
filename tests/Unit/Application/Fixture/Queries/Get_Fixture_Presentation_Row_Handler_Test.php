<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Queries;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Fixture\Rubber;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Tests\Helpers\League_Test_Factory;

final class Get_Fixture_Presentation_Row_Handler_Test extends TestCase {
    public function test_resolves_complete_row_and_keeps_fixture_unmodified(): void {
        $fixture = new Fixture();
        $fixture->set_id( 42 );
        $fixture->set_league_id( 5 );
        $fixture->set_home_team( '12' );
        $fixture->set_away_team( 'Pending finalist' );
        $fixture->set_link( 'fallback' );

        $league = $this->createStub( League::class );
        $league->method( 'get_event_id' )->willReturn( 6 );
        League_Test_Factory::set_property( $league, 'num_rubbers', 2 );
        $event = $this->createStub( Event::class );
        $event->method( 'get_competition_id' )->willReturn( 7 );
        $competition = $this->createStub( Competition::class );
        $lookup = $this->createMock( Competition_Event_Lookup_Interface::class );
        $lookup->expects( self::once() )->method( 'find_league_by_id' )->with( 5 )->willReturn( $league );
        $lookup->expects( self::once() )->method( 'get_event_by_id' )->with( 6 )->willReturn( $event );
        $lookup->expects( self::once() )->method( 'get_by_id' )->with( 7 )->willReturn( $competition );

        $home = new Team_Details_DTO( new Team(), null, null );
        $away = new Team_Details_DTO( new Team(), null, null );
        $teams = $this->createMock( Team_Service_Interface::class );
        $teams->expects( self::once() )->method( 'get_team_details' )->with( 12 )->willReturn( $home );
        $teams->expects( self::once() )->method( 'derive_team_details' )->with( 'Pending finalist' )->willReturn( $away );

        $links = $this->createMock( Fixture_Link_Service_Interface::class );
        $links->expects( self::once() )->method( 'get_fixture_link' )->with( $fixture, $league, $home, $away )->willReturn( 'resolved-link' );
        $permission = (object) array( 'user_can_update' => true );
        $permissions = $this->createMock( Fixture_Permission_Service_Interface::class );
        $permissions->expects( self::once() )->method( 'is_update_allowed' )->with( $fixture )->willReturn( $permission );
        $rubber = new Rubber();
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( self::once() )->method( 'find_by_fixture_id' )->with( 42 )->willReturn( array( $rubber ) );

        $row = new Get_Fixture_Presentation_Row_Handler( $lookup, $teams, $rubbers, $links, $permissions, $this->membership() )->handle( $fixture );

        self::assertSame( $fixture, $row->fixture );
        self::assertSame( $league, $row->league );
        self::assertSame( $event, $row->event );
        self::assertSame( $competition, $row->competition );
        self::assertSame( $home, $row->home_team_details );
        self::assertSame( $away, $row->away_team_details );
        self::assertSame( 'resolved-link', $row->link );
        self::assertSame( $permission, $row->is_update_allowed );
        self::assertSame( array( $rubber ), $row->rubbers );
        self::assertNull( $fixture->rubbers );
    }

    public function test_no_league_id_uses_attached_legacy_chain_and_fixture_link(): void {
        $fixture = new Fixture();
        $fixture->set_id( 8 );
        $fixture->set_link( 'original-link' );
        $competition = (object) array( 'name' => 'Cup' );
        $event = (object) array( 'competition' => $competition );
        $league = (object) array( 'num_rubbers' => 0, 'event' => $event );
        $fixture->set_league( $league );
        $lookup = $this->createMock( Competition_Event_Lookup_Interface::class );
        $lookup->expects( self::never() )->method( 'find_league_by_id' );
        $lookup->expects( self::never() )->method( 'get_event_by_id' );
        $lookup->expects( self::never() )->method( 'get_by_id' );
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( self::never() )->method( 'find_by_fixture_id' );

        $row = new Get_Fixture_Presentation_Row_Handler( $lookup, $this->createStub( Team_Service_Interface::class ), $rubbers, $this->createStub( Fixture_Link_Service_Interface::class ), $this->createStub( Fixture_Permission_Service_Interface::class ), $this->membership() )->handle( $fixture, resolve_link: false, resolve_permission: false );

        self::assertSame( $league, $row->league );
        self::assertSame( $event, $row->event );
        self::assertSame( $competition, $row->competition );
        self::assertSame( 'original-link', $row->link );
        self::assertFalse( $row->is_update_allowed->user_can_update );
        self::assertSame( array(), $row->rubbers );
    }

    public function test_does_not_reload_rubbers_when_preloaded(): void {
        $fixture = new Fixture();
        $fixture->set_id( 3 );
        $rubber = new Rubber();
        $fixture->set_rubbers( array( $rubber ) );
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( self::never() )->method( 'find_by_fixture_id' );

        $row = $this->handler( $rubbers )->handle( $fixture );

        self::assertSame( array( $rubber ), $row->rubbers );
    }

    public function test_does_not_load_rubbers_for_unsaved_fixture(): void {
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( self::never() )->method( 'find_by_fixture_id' );

        self::assertSame( array(), $this->handler( $rubbers )->handle( new Fixture() )->rubbers );
    }

    public function test_missing_league_allows_loading_rubbers_and_uses_original_link(): void {
        $fixture = new Fixture();
        $fixture->set_id( 9 );
        $fixture->set_link( 'original-link' );
        $rubber = new Rubber();
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( self::once() )->method( 'find_by_fixture_id' )->with( 9 )->willReturn( array( $rubber ) );
        $links = $this->createMock( Fixture_Link_Service_Interface::class );
        $links->expects( self::never() )->method( 'get_fixture_link' );

        $row = new Get_Fixture_Presentation_Row_Handler( $this->createStub( Competition_Event_Lookup_Interface::class ), $this->createStub( Team_Service_Interface::class ), $rubbers, $links, $this->createStub( Fixture_Permission_Service_Interface::class ), $this->membership() )->handle( $fixture );

        self::assertSame( array( $rubber ), $row->rubbers );
        self::assertSame( 'original-link', $row->link );
        self::assertNull( $fixture->rubbers );
    }

    public function test_empty_service_link_falls_back_to_original_and_zero_link_is_preserved(): void {
        $fixture = new Fixture();
        $fixture->set_link( 'original-link' );
        $fixture->set_league( (object) array( 'num_rubbers' => 0 ) );
        $links = $this->createMock( Fixture_Link_Service_Interface::class );
        $links->expects( self::once() )->method( 'get_fixture_link' )->willReturn( '0' );

        $handler = new Get_Fixture_Presentation_Row_Handler( $this->createStub( Competition_Event_Lookup_Interface::class ), $this->createStub( Team_Service_Interface::class ), $this->createStub( Rubber_Repository_Interface::class ), $links, $this->createStub( Fixture_Permission_Service_Interface::class ), $this->membership() );

        self::assertSame( 'original-link', $handler->handle( $fixture )->link );

        $zero = new Fixture();
        $zero->set_link( '0' );
        self::assertSame( '0', $handler->handle( $zero )->link );
    }

    public function test_explicit_opt_out_keeps_unhydrated_rubbers_unloaded(): void {
        $fixture = new Fixture();
        $fixture->set_id( 11 );
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( self::never() )->method( 'find_by_fixture_id' );

        self::assertSame( array(), $this->handler( $rubbers )->handle( $fixture, false )->rubbers );
    }

    public function test_caller_can_opt_out_of_optional_link_and_permission_lookups(): void {
        $fixture = new Fixture();
        $fixture->set_link( 'original-link' );
        $fixture->set_league( (object) array( 'num_rubbers' => 0 ) );
        $links = $this->createMock( Fixture_Link_Service_Interface::class );
        $links->expects( self::never() )->method( 'get_fixture_link' );
        $permissions = $this->createMock( Fixture_Permission_Service_Interface::class );
        $permissions->expects( self::never() )->method( 'is_update_allowed' );
        $handler = new Get_Fixture_Presentation_Row_Handler( $this->createStub( Competition_Event_Lookup_Interface::class ), $this->createStub( Team_Service_Interface::class ), $this->createStub( Rubber_Repository_Interface::class ), $links, $permissions, $this->membership() );

        $row = $handler->handle( $fixture, resolve_link: false, resolve_permission: false );

        self::assertSame( 'original-link', $row->link );
        self::assertFalse( $row->is_update_allowed->user_can_update );
    }

    public function test_membership_flags_use_user_id_and_skip_without_one(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '12' );
        $fixture->set_away_team( '-1' );
        $home_team = new Team();
        $home_team->set_id( 12 );
        $teams = $this->createStub( Team_Service_Interface::class );
        $home_details = new Team_Details_DTO( $home_team, null, null );
        $teams->method( 'get_team_details' )->willReturnCallback( static fn( int $id ) => 12 === $id ? $home_details : new Team_Details_DTO( new Team(), null, null ) );
        $teams->method( 'derive_team_details' )->willReturn( null );
        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( self::once() )->method( 'is_player_in_club' )
            ->with( array( 'team' => 12, 'player' => 7, 'active' => true ) )->willReturn( true );
        $handler = new Get_Fixture_Presentation_Row_Handler( $this->createStub( Competition_Event_Lookup_Interface::class ), $teams, $this->createStub( Rubber_Repository_Interface::class ), $this->createStub( Fixture_Link_Service_Interface::class ), $this->createStub( Fixture_Permission_Service_Interface::class ), $this->membership( $clubs ) );

        $row = $handler->handle( $fixture, user_id: 7 );
        self::assertTrue( $row->player_in_either_club );

        $anon = $handler->handle( $fixture );
        self::assertFalse( $anon->player_in_either_club );
    }

    private function handler( Rubber_Repository_Interface $rubbers ): Get_Fixture_Presentation_Row_Handler {
        return new Get_Fixture_Presentation_Row_Handler( $this->createStub( Competition_Event_Lookup_Interface::class ), $this->createStub( Team_Service_Interface::class ), $rubbers, $this->createStub( Fixture_Link_Service_Interface::class ), $this->createStub( Fixture_Permission_Service_Interface::class ), $this->membership() );
    }

    private function membership( ?Club_Repository_Interface $clubs = null ): Fixture_Club_Membership_Query {
        return new Fixture_Club_Membership_Query( $clubs ?? $this->createStub( Club_Repository_Interface::class ) );
    }

    public function test_membership_flag_requires_user_id_and_numeric_teams(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '-1' );
        $fixture->set_away_team( '20' );
        $clubs = $this->createMock( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class );
        $clubs->expects( self::once() )->method( 'is_player_in_club' )
            ->with( array( 'team' => 20, 'player' => 5, 'active' => true ) )->willReturn( true );
        $teams = $this->createStub( Team_Service_Interface::class );
        $teams->method( 'get_team_details' )->willReturnCallback(
            static function ( int $id ): Team_Details_DTO {
                $team = new Team();
                $team->set_id( $id );
                return new Team_Details_DTO( $team, null, null );
            }
        );
        $teams->method( 'derive_team_details' )->willReturn( new Team_Details_DTO( new Team(), null, null ) );
        $handler = new Get_Fixture_Presentation_Row_Handler( $this->createStub( Competition_Event_Lookup_Interface::class ), $teams, $this->createStub( Rubber_Repository_Interface::class ), $this->createStub( Fixture_Link_Service_Interface::class ), $this->createStub( Fixture_Permission_Service_Interface::class ), $this->membership( $clubs ) );

        self::assertFalse( $handler->handle( $fixture, false )->player_in_either_club );
        self::assertTrue( $handler->handle( $fixture, false, user_id: 5 )->player_in_either_club );
    }
}
