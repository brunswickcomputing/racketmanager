<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Notification;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Application\Notification\Queries\Get_Notification_Fixture_Data_Handler;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;

final class Get_Notification_Fixture_Data_Handler_Test extends TestCase {
    private function fixture( string $home, string $away ): Fixture {
        $fixture = new Fixture();
        $fixture->set_league_id( 4 );
        $fixture->set_season( '2026' );
        $fixture->set_home_team( $home );
        $fixture->set_away_team( $away );

        return $fixture;
    }

    public function test_no_teams_tournament_or_placeholders_means_no_lookups(): void {
        $teams       = $this->createMock( Team_Repository_Interface::class );
        $tournaments = $this->createMock( Tournament_Repository_Interface::class );
        $fixtures    = $this->createMock( Fixture_Repository_Interface::class );
        $teams->expects( $this->never() )->method( 'find_by_id' );
        $tournaments->expects( $this->never() )->method( 'find_by_id' );
        $fixtures->expects( $this->never() )->method( 'find_by_criteria' );
        $handler = $this->make_handler( $teams, $this->createStub( Club_Repository_Interface::class ), $tournaments, $fixtures );

        $data = $handler->handle( $this->fixture( '0', '0' ) );

        $this->assertNull( $data->home_team );
        $this->assertNull( $data->home_club_shortcode );
        $this->assertNull( $data->tournament );
        $this->assertSame( array(), $data->league_fixtures );
        $this->assertSame( array(), $data->placeholder_team_details );
    }

    public function test_placeholder_team_loads_league_fixtures_and_tournament_is_looked_up_by_search_field(): void {
        $other = new Fixture();
        $other->set_final( 'semi' );
        $other->set_home_team( '10' );
        $other->set_away_team( '20' );
        $unrelated = new Fixture();
        $unrelated->set_final( 'quarter' );
        $unrelated->set_home_team( '30' );
        $unrelated->set_away_team( '40' );
        $home_details = new Team_Details_DTO( new Team(), null, null );
        $away_details = new Team_Details_DTO( new Team(), null, null );
        $team_service = $this->createMock( Team_Service_Interface::class );
        $team_service->expects( $this->exactly( 2 ) )->method( 'get_team_details' )->willReturnMap(
            array(
                array( 10, $home_details ),
                array( 20, $away_details ),
            )
        );
        $team_service->expects( $this->never() )->method( 'derive_team_details' );
        $tournaments = $this->createMock( Tournament_Repository_Interface::class );
        $tournaments->expects( $this->once() )->method( 'find_by_id' )->with( '7,2026', 'shortcode' )->willReturn( null );
        $fixtures = $this->createMock( Fixture_Repository_Interface::class );
        $fixtures->expects( $this->once() )->method( 'find_by_criteria' )->willReturn( array( $unrelated, $other ) );
        $handler = $this->make_handler(
            $this->createStub( Team_Repository_Interface::class ),
            $this->createStub( Club_Repository_Interface::class ),
            $tournaments,
            $fixtures,
            team_service: $team_service
        );

        $final = $this->fixture( '1_semi_1', '1_semi_2' );
        $final->set_final( 'final' );
        $data = $handler->handle( $final, '7,2026', 'shortcode', true );

        $this->assertSame( array( $unrelated, $other ), $data->league_fixtures );
        $this->assertCount( 2, $data->placeholder_team_details );
        $this->assertSame( $home_details, $data->placeholder_team_details['10'] );
        $this->assertSame( $away_details, $data->placeholder_team_details['20'] );
    }

    public function test_default_path_never_looks_up_placeholders_or_withdrawn_status(): void {
        $fixtures = $this->createMock( Fixture_Repository_Interface::class );
        $fixtures->expects( $this->never() )->method( 'find_by_criteria' );
        $team_service = $this->createMock( Team_Service_Interface::class );
        $team_service->expects( $this->never() )->method( 'derive_team_details' );
        $league_query = $this->createMock( League_Query_Service_Interface::class );
        $league_query->expects( $this->never() )->method( 'get_status' );
        $handler = $this->make_handler(
            $this->createStub( Team_Repository_Interface::class ),
            $this->createStub( Club_Repository_Interface::class ),
            null,
            $fixtures,
            team_service: $team_service,
            league_query: $league_query
        );
        $final = $this->fixture( '1_semi_1', '1_semi_2' );
        $final->set_final( 'final' );

        $data = $handler->handle( $final );

        $this->assertSame( array(), $data->placeholder_team_details );
    }

    public function test_placeholder_on_non_final_fixture_loads_nothing(): void {
        $fixtures = $this->createMock( Fixture_Repository_Interface::class );
        $fixtures->expects( $this->never() )->method( 'find_by_criteria' );
        $team_service = $this->createMock( Team_Service_Interface::class );
        $team_service->expects( $this->never() )->method( 'derive_team_details' );
        $handler = $this->make_handler(
            $this->createStub( Team_Repository_Interface::class ),
            $this->createStub( Club_Repository_Interface::class ),
            $this->createStub( Tournament_Repository_Interface::class ),
            $fixtures,
            team_service: $team_service
        );

        $fixture = $this->fixture( '1_semi_1', '1_semi_2' );
        $fixture->set_final( 'semi' );
        $data = $handler->handle( $fixture );

        $this->assertSame( array(), $data->placeholder_team_details );
    }

    public function test_final_with_no_matching_round_resolves_no_team_details(): void {
        $other = new Fixture();
        $other->set_final( 'quarter' );
        $other->set_home_team( '10' );
        $other->set_away_team( '20' );
        $fixtures = $this->createMock( Fixture_Repository_Interface::class );
        $fixtures->expects( $this->once() )->method( 'find_by_criteria' )->willReturn( array( $other ) );
        $team_service = $this->createMock( Team_Service_Interface::class );
        $team_service->expects( $this->never() )->method( 'get_team_details' );
        $handler = $this->make_handler(
            $this->createStub( Team_Repository_Interface::class ),
            $this->createStub( Club_Repository_Interface::class ),
            $this->createStub( Tournament_Repository_Interface::class ),
            $fixtures,
            team_service: $team_service
        );

        $fixture = $this->fixture( '1_semi_1', '1_semi_2' );
        $fixture->set_final( 'final' );
        $data = $handler->handle( $fixture, null, 'id', true );

        $this->assertSame( array(), $data->placeholder_team_details );
    }

    public function test_rubbers_are_loaded_onto_the_row_without_mutating_the_fixture(): void {
        $loaded  = array( new \stdClass() );
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( $this->once() )->method( 'find_by_fixture_id' )->with( 55 )->willReturn( $loaded );
        $fixture = $this->fixture( '10', '20' );
        $fixture->set_id( 55 );

        $data = $this->handler( array(), array(), $this->row_handler( $rubbers ) )->handle( $fixture );

        $this->assertNull( $fixture->rubbers );
        $this->assertSame( $loaded, $data->presentation_row->rubbers );
    }

    public function test_rubbers_are_not_reloaded_when_already_set(): void {
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( $this->never() )->method( 'find_by_fixture_id' );
        $fixture = $this->fixture( '10', '20' );
        $fixture->set_id( 55 );
        $fixture->set_rubbers( array() );

        $data = $this->handler( array(), array(), $this->row_handler( $rubbers ) )->handle( $fixture );

        $this->assertSame( array(), $fixture->rubbers );
        $this->assertSame( array(), $data->presentation_row->rubbers );
    }

    public function test_teams_and_club_shortcodes_are_returned(): void {
        $home = $this->team( 1 );
        $away = $this->team( 2 );
        $data = $this->handler( array( 10 => $home, 20 => $away ), array( 1 => $this->club( 'AAA' ), 2 => $this->club( 'BBB' ) ) )->handle( $this->fixture( '10', '20' ) );

        $this->assertSame( $home, $data->home_team );
        $this->assertSame( $away, $data->away_team );
        $this->assertSame( 'AAA', $data->home_club_shortcode );
        $this->assertSame( 'BBB', $data->away_club_shortcode );
    }

    public function test_club_shortcode_is_null_for_empty_shortcode_missing_club_or_no_club_id(): void {
        $data = $this->handler( array( 10 => $this->team( 1 ), 20 => $this->team( null ) ), array( 1 => $this->club( '' ) ) )->handle( $this->fixture( '10', '20' ) );

        $this->assertNotNull( $data->home_team );
        $this->assertNull( $data->home_club_shortcode );
        $this->assertNull( $data->away_club_shortcode );

        $data = $this->handler( array( 10 => $this->team( 3 ) ), array() )->handle( $this->fixture( '10', '0' ) );
        $this->assertNull( $data->home_club_shortcode );
        $this->assertNull( $data->away_team );
    }

    public function test_withdrawn_status_uses_fixture_season_on_row_team_details(): void {
        $league = $this->createStub( League::class );
        $lookup = $this->createStub( Competition_Event_Lookup_Interface::class );
        $lookup->method( 'find_league_by_id' )->willReturn( $league );
        $home = new Team_Details_DTO( new Team(), null, null );
        $away = new Team_Details_DTO( new Team(), null, null );
        $team_service = $this->createStub( Team_Service_Interface::class );
        $team_service->method( 'get_team_details' )->willReturnMap(
            array(
                array( 10, $home ),
                array( 20, $away ),
            )
        );
        $league_query = $this->createMock( League_Query_Service_Interface::class );
        $league_query->expects( $this->exactly( 2 ) )
            ->method( 'get_status' )
            ->with( $league, $this->logicalOr( 10, 20 ), '2026' )
            ->willReturnCallback( static fn( object $resolved_league, int $team_id, string $season ): string => 10 === $team_id ? 'W' : 'A' ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
        $row_handler = new Get_Fixture_Presentation_Row_Handler(
            $lookup,
            $team_service,
            $this->createStub( Rubber_Repository_Interface::class ),
            $this->createStub( Fixture_Link_Service_Interface::class ),
            $this->createStub( Fixture_Permission_Service_Interface::class ),
            new \Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query( $this->createStub( Club_Repository_Interface::class ) )
        );

        $data = $this->handler( array(), array(), $row_handler, $team_service, $league_query )->handle( $this->fixture( '10', '20' ), null, 'id', true );

        $this->assertTrue( $data->presentation_row->home_team_details->is_withdrawn );
        $this->assertFalse( $data->presentation_row->away_team_details->is_withdrawn );
    }

    private function team( ?int $club_id ): Team {
        $team = new Team();
        $team->set_club_id( $club_id );

        return $team;
    }

    private function club( ?string $shortcode ): Club {
        $club = new Club();
        $club->set_shortcode( $shortcode );

        return $club;
    }

    /**
     * @param array<int, Team|null> $teams Teams keyed by id.
     * @param array<int, Club|null> $clubs Clubs keyed by id.
     */
    private function handler( array $teams, array $clubs, ?Get_Fixture_Presentation_Row_Handler $row_handler = null, ?Team_Service_Interface $team_service = null, ?League_Query_Service_Interface $league_query = null ): Get_Notification_Fixture_Data_Handler {
        $team_repo = $this->createStub( Team_Repository_Interface::class );
        $team_repo->method( 'find_by_id' )->willReturnCallback( static fn( $id ) => $teams[ $id ] ?? null );
        $club_repo = $this->createStub( Club_Repository_Interface::class );
        $club_repo->method( 'find_by_id' )->willReturnCallback( static fn( $id ) => $clubs[ $id ] ?? null );

        return $this->make_handler( $team_repo, $club_repo, row_handler: $row_handler, team_service: $team_service, league_query: $league_query );
    }

    private function make_handler(
        Team_Repository_Interface $teams,
        Club_Repository_Interface $clubs,
        ?Tournament_Repository_Interface $tournaments = null,
        ?Fixture_Repository_Interface $fixtures = null,
        ?Get_Fixture_Presentation_Row_Handler $row_handler = null,
        ?Team_Service_Interface $team_service = null,
        ?League_Query_Service_Interface $league_query = null
    ): Get_Notification_Fixture_Data_Handler {
        return new Get_Notification_Fixture_Data_Handler(
            $teams,
            $clubs,
            $tournaments ?? $this->createStub( Tournament_Repository_Interface::class ),
            $fixtures ?? $this->createStub( Fixture_Repository_Interface::class ),
            $row_handler ?? $this->row_handler( null, true ),
            $team_service ?? $this->createStub( Team_Service_Interface::class ),
            $league_query ?? $this->createStub( League_Query_Service_Interface::class )
        );
    }

    private function tournament_lookup(): Competition_Event_Lookup_Interface {
        $league = $this->createStub( League::class );
        $league->method( 'get_event_id' )->willReturn( 5 );
        $event = $this->createStub( \Racketmanager\Domain\Competition\Event::class );
        $event->method( 'get_competition_id' )->willReturn( 6 );
        $lookup = $this->createStub( Competition_Event_Lookup_Interface::class );
        $lookup->method( 'find_league_by_id' )->willReturn( $league );
        $lookup->method( 'get_event_by_id' )->willReturn( $event );
        $lookup->method( 'get_by_id' )->willReturn( \Racketmanager\Domain\Competition\Competition::create( 'Cup', 'tournament', '' ) );

        return $lookup;
    }

    private function row_handler( ?Rubber_Repository_Interface $rubbers = null, bool $tournament = false ): Get_Fixture_Presentation_Row_Handler {
        return new Get_Fixture_Presentation_Row_Handler(
            $tournament ? $this->tournament_lookup() : $this->createStub( Competition_Event_Lookup_Interface::class ),
            $this->createStub( Team_Service_Interface::class ),
            $rubbers ?? $this->createStub( Rubber_Repository_Interface::class ),
            $this->createStub( Fixture_Link_Service_Interface::class ),
            $this->createStub( Fixture_Permission_Service_Interface::class ),
            new \Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query( $this->createStub( Club_Repository_Interface::class ) )
        );
    }
}
