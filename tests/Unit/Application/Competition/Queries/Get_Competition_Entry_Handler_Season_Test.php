<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Queries;

use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Competition\Ports\Event_Club_Team_Query_Interface;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Query;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Payment_Service_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Tests\Helpers\Club_Test_Factory;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

class Get_Competition_Entry_Handler_Season_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function make_event(): Event {
        return new class() extends Event {
            public function __construct() {
                $this->set_id( 201 );
                $this->set_name( 'Men Division 1' );
                $this->set_type( 'MD' );
                $this->set_status( '' );
                $this->set_teams( [] );
                $this->set_event_teams( [] );
            }
            public function get_id(): int {
                return 201;
            }
        };
    }

    private function make_season( string $name, int $open_days, int $closing_days, int $start_days, int $end_days ): array {
        return [
            'name'         => $name,
            'date_open'    => gmdate( 'Y-m-d', strtotime( '2026-06-01 +' . $open_days . ' days' ) ),
            'date_closing' => gmdate( 'Y-m-d', strtotime( '2026-06-01 +' . $closing_days . ' days' ) ),
            'date_start'   => gmdate( 'Y-m-d', strtotime( '2026-06-01 +' . $start_days . ' days' ) ),
            'date_end'     => gmdate( 'Y-m-d', strtotime( '2026-06-01 +' . $end_days . ' days' ) ),
        ];
    }

    private function build_handler( Competition $competition ): Get_Competition_Entry_Handler {
        $comp_service = $this->createStub( Competition_Event_Lookup_Interface::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $event = $this->make_event();
        $comp_service->method( 'get_entry_events' )->willReturn( [ $event ] );

        $club = Club_Test_Factory::create( id: 10, name: 'Crowstone TC', shortcode: 'crowstone' );
        $club_service = $this->createStub( Club_Query_Service_Interface::class );
        $club_service->method( 'get_club_by_shortcode' )->willReturn( $club );

        $selection = $this->createStub( Club_Entry_Selection_Service::class );
        $selection->method( 'available_clubs' )->willReturn( true );

        $team_service = $this->createStub( Team_Service_Interface::class );
        $team_service->method( 'get_teams_for_club' )->willReturn( [] );

        $event_query = $this->createStub( Event_Club_Team_Query_Interface::class );
        $event_query->method( 'get_teams' )->willReturn( [] );

        return new Get_Competition_Entry_Handler(
            club_entry_selection: $selection,
            competition_service: $comp_service,
            tournament_event: $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) ),
            tournament_lookup: $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) ),
            tournament_overview: $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) ),
            tournament_player: $this->createStubForIntersectionOfInterfaces( array( Tournament_Event_Query_Interface::class, Tournament_Lookup_Interface::class, Tournament_Overview_Query_Interface::class, Tournament_Player_Query_Interface::class ) ),
            player_service: $this->createStub( Player_Reader_Interface::class ),
            club_service: $club_service,
            team_service: $team_service,
            registration_service: $this->createStub( Registration_Service_Interface::class ),
            competition_entry_service: $this->createStub( Competition_Entry_Service_Interface::class ),
            finance_service: $this->createStub( Payment_Service_Interface::class ),
            event_query_service: $event_query,
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );
    }

    public function test_handler_sets_current_season_and_pending_phase_for_future_season(): void {
        $seasons = [
            'open'    => $this->make_season( 'open', -30, 30, 60, 120 ),
            'pending' => $this->make_season( 'pending', 30, 60, 90, 150 ),
        ];

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: $seasons,
            current_season: $seasons['open'],
        );
        $this->assertTrue( $competition->is_open );
        $this->assertFalse( $competition->is_pending );
        $this->assertFalse( $competition->is_closed );

        $handler = $this->build_handler( $competition );

        $query = new Get_Competition_Entry_Query(
            competition_name: 'Summer League',
            season: 'pending',
            club_name: 'crowstone',
            user_id: 1,
            is_admin: true,
            entry_level: 'captain'
        );

        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $competition, $result->competition );
        $this->assertSame( 'pending', $competition->current_season['name'] );
        $this->assertTrue( $competition->is_pending );
        $this->assertFalse( $competition->is_open );
        $this->assertFalse( $competition->is_closed );
        $this->assertSame( 'pending', $competition->current_phase );
        $this->assertFalse( $competition->is_started );
        $this->assertFalse( $competition->is_complete );
    }

    public function test_handler_returns_error_for_unknown_season_without_updating_context(): void {
        $seasons = [
            'current' => $this->make_season( 'current', -30, 30, 60, 120 ),
        ];

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: $seasons,
            current_season: $seasons['current'],
        );

        $handler = $this->build_handler( $competition );

        $query = new Get_Competition_Entry_Query(
            competition_name: 'Summer League',
            season: '9999',
            club_name: 'crowstone',
            user_id: 1,
            is_admin: true,
            entry_level: 'captain'
        );

        $result = $handler->handle( $query );

        $this->assertTrue( $result->is_error() );
        $this->assertSame( 'season_not_found', $result->error_message );
        $this->assertSame( 'current', $competition->current_season['name'] );
    }

    public function test_handler_sets_closed_phase_for_requested_cup_season(): void {
        $seasons = [
            'open'   => $this->make_season( 'open', -30, 30, 60, 120 ),
            'closed' => $this->make_season( 'closed', -60, -1, 30, 90 ),
        ];

        $competition = Competition_Test_Factory::create(
            id: 2,
            name: 'Knockout Cup',
            type: Competition_Type::CUP,
            seasons: $seasons,
            current_season: $seasons['open'],
        );
        $this->assertTrue( $competition->is_open );
        $this->assertFalse( $competition->is_pending );
        $this->assertFalse( $competition->is_closed );

        $handler = $this->build_handler( $competition );

        $query = new Get_Competition_Entry_Query(
            competition_name: 'Knockout Cup',
            season: 'closed',
            club_name: 'crowstone',
            user_id: 1,
            is_admin: true,
            entry_level: 'captain'
        );

        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $competition, $result->competition );
        $this->assertSame( 'closed', $competition->current_season['name'] );
        $this->assertFalse( $competition->is_pending );
        $this->assertFalse( $competition->is_open );
        $this->assertTrue( $competition->is_closed );
        $this->assertSame( 'close', $competition->current_phase );
        $this->assertFalse( $competition->is_started );
        $this->assertFalse( $competition->is_complete );
    }

    public function test_handler_sets_started_phase_for_requested_season(): void {
        $seasons = [
            'open'    => $this->make_season( 'open', -30, 30, 60, 120 ),
            'started' => $this->make_season( 'started', -90, -30, -5, 60 ),
        ];

        $competition = Competition_Test_Factory::create(
            id: 3,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: $seasons,
            current_season: $seasons['open'],
        );

        $handler = $this->build_handler( $competition );

        $query = new Get_Competition_Entry_Query(
            competition_name: 'Summer League',
            season: 'started',
            club_name: 'crowstone',
            user_id: 1,
            is_admin: true,
            entry_level: 'captain'
        );

        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $competition, $result->competition );
        $this->assertSame( 'started', $competition->current_season['name'] );
        $this->assertFalse( $competition->is_pending );
        $this->assertFalse( $competition->is_open );
        $this->assertFalse( $competition->is_closed );
        $this->assertTrue( $competition->is_started );
        $this->assertFalse( $competition->is_complete );
        $this->assertSame( 'start', $competition->current_phase );
    }

    public function test_handler_sets_complete_phase_for_requested_historical_season(): void {
        $seasons = [
            'open'     => $this->make_season( 'open', -30, 30, 60, 120 ),
            'complete' => $this->make_season( 'complete', -180, -120, -90, -10 ),
        ];

        $competition = Competition_Test_Factory::create(
            id: 4,
            name: 'Knockout Cup',
            type: Competition_Type::CUP,
            seasons: $seasons,
            current_season: $seasons['open'],
        );

        $handler = $this->build_handler( $competition );

        $query = new Get_Competition_Entry_Query(
            competition_name: 'Knockout Cup',
            season: 'complete',
            club_name: 'crowstone',
            user_id: 1,
            is_admin: true,
            entry_level: 'captain'
        );

        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $competition, $result->competition );
        $this->assertSame( 'complete', $competition->current_season['name'] );
        $this->assertFalse( $competition->is_pending );
        $this->assertFalse( $competition->is_open );
        $this->assertFalse( $competition->is_closed );
        $this->assertFalse( $competition->is_started );
        $this->assertTrue( $competition->is_complete );
        $this->assertSame( 'end', $competition->current_phase );
    }
}
