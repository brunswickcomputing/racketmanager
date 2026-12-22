<?php

namespace Racketmanager\Tests\Unit\Application\Fixture\Services;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Rubber;
use Racketmanager\Application\Fixture\Services\Fixture_Details_Assembler;
use Racketmanager\Domain\Player\Player_Factory;
use Racketmanager\Domain\DTO\Club\Club_Player_DTO;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Club\Club_Player;
use Racketmanager\Domain\Team\Team;

use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;

class Fixture_Details_Assembler_Test extends TestCase {
    private Fixture_Details_Assembler $service;
    private $permission_service;
    private $player_repository;
    private $league_team_repository;
    private $club_repository;
    private $team_repository;
    private $club_role_repository;
    private $league_repository;
    private $event_repository;
    private $competition_repository;
    private $rubber_repository;

    protected function setUp(): void {
        parent::setUp();

        $this->permission_service = $this->createStub( Fixture_Permission_Service_Interface::class );
        $this->player_repository = $this->createStub( Player_Repository_Interface::class );
        $this->league_team_repository = $this->createStub( League_Team_Repository_Interface::class );
        $this->club_repository = $this->createStub( Club_Repository_Interface::class );
        $this->team_repository = $this->createStub( Team_Repository_Interface::class );
        $this->club_role_repository = $this->createStub( Club_Role_Repository_Interface::class );
        $this->league_repository = $this->createStub( League_Repository_Interface::class );
        $this->event_repository = $this->createStub( Event_Repository_Interface::class );
        $this->competition_repository = $this->createStub( Competition_Repository_Interface::class );
        $this->rubber_repository = $this->createStub( Rubber_Repository_Interface::class );

        $this->service = new Fixture_Details_Assembler(
            $this->league_repository,
            $this->event_repository,
            $this->competition_repository,
            $this->team_repository,
            $this->club_repository,
            $this->rubber_repository,
            $this->league_team_repository,
            $this->player_repository,
            $this->createStub( Fixture_Link_Service_Interface::class ),
            $this->permission_service,
            $this->club_role_repository
        );
    }

    public function test_enrich_sets_is_knockout_true_when_final_is_present() {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_final' )->willReturn( 'final' );
        $fixture->method( 'get_league_id' )->willReturn( null );
        $fixture->method( 'get_season' )->willReturn( '2025' );

        $this->permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => true ] );

        $dto = new Fixture_Details_DTO( $fixture );
        $result = $this->service->enrich( $dto );

        $this->assertTrue( $result->enriched_data['is_knockout'] );
        $this->assertTrue( $result->is_update_allowed->user_can_update );
    }

    public function test_enrich_sets_is_knockout_false_when_final_is_empty() {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_final' )->willReturn( null );
        $fixture->method( 'get_league_id' )->willReturn( null );
        $fixture->method( 'get_season' )->willReturn( '2025' );

        $dto = new Fixture_Details_DTO( $fixture );
        $result = $this->service->enrich( $dto );

        $this->assertFalse( $result->enriched_data['is_knockout'] );
    }

    public function test_enrich_resolves_captain_and_contact_details() {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_season' )->willReturn( '2025' );
        $fixture->method( 'get_home_team' )->willReturn( '1' );
        $fixture->method( 'get_away_team' )->willReturn( '2' );

        $league_team_home = \Racketmanager\Domain\Competition\League_Team::from_array(
            [
                'captain'      => 50,
                'contactno'    => '0777111',
                'contactemail' => 'home@capt.com',
            ]
        );

        $league_team_away = \Racketmanager\Domain\Competition\League_Team::from_array(
            [
                'captain'      => 60,
                'contactno'    => '0777222',
                'contactemail' => 'away@capt.com',
            ]
        );

        $this->league_team_repository->method( 'find_by_team_league_and_season' )->willReturnCallback(
            function ( $team_id, $league_id, $season ) use ( $league_team_home, $league_team_away ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                if ( 1 === $team_id ) {
                    return $league_team_home;
                }
                if ( 2 === $team_id ) {
                    return $league_team_away;
                }
                return null;
            }
        );

        $home_player = $this->createStub( \Racketmanager\Domain\Player\Player::class );
        $home_player->method( 'get_fullname' )->willReturn( 'Home Captain' );
        $home_player->method( 'get_contactno' )->willReturn( '0777111' );
        $home_player->method( 'get_email' )->willReturn( 'home@capt.com' );

        $away_player = $this->createStub( \Racketmanager\Domain\Player\Player::class );
        $away_player->method( 'get_fullname' )->willReturn( 'Away Captain' );
        $away_player->method( 'get_contactno' )->willReturn( '0777222' );
        $away_player->method( 'get_email' )->willReturn( 'away@capt.com' );

        $this->player_repository->method( 'find' )->willReturnCallback(
            function ( $id ) use ( $home_player, $away_player ) {
                if ( 50 === $id ) {
                    return $home_player;
                }
                if ( 60 === $id ) {
                    return $away_player;
                }
                return null;
            }
        );

        $dto = new Fixture_Details_DTO( $fixture );
        $result = $this->service->enrich( $dto );

        $this->assertEquals( 'Home Captain', $result->home_captain_name );
        $this->assertEquals( '0777111', $result->home_captain_contactno );
        $this->assertEquals( 'home@capt.com', $result->home_captain_email );
        $this->assertEquals( 'Away Captain', $result->away_captain_name );
        $this->assertEquals( '0777222', $result->away_captain_contactno );
        $this->assertEquals( 'away@capt.com', $result->away_captain_email );
    }

    public function test_get_team_details_resolves_match_secretary() {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_season' )->willReturn( '2025' );
        $fixture->method( 'get_home_team' )->willReturn( '1' );
        $fixture->method( 'get_away_team' )->willReturn( '2' );

        $team = $this->createStub( \Racketmanager\Domain\Team\Team::class );
        $team->method( 'get_club_id' )->willReturn( 5 );
        $team->method( 'get_name' )->willReturn( 'Home Team' );
        $this->team_repository->method( 'find_by_id' )->willReturn( $team );

        $club = $this->createStub( \Racketmanager\Domain\Club\Club::class );
        $club->method( 'get_id' )->willReturn( 5 );
        $this->club_repository->method( 'find_by_id' )->willReturn( $club );

        $role = $this->createStub( \Racketmanager\Domain\Club\Club_Role::class );
        $role->method( 'get_user_id' )->willReturn( 100 );
        $this->club_role_repository->method( 'search' )->willReturn( [ $role ] );

        $secretary = $this->createStub( \Racketmanager\Domain\Player\Player::class );
        $secretary->method( 'get_fullname' )->willReturn( 'John Sec' );
        $this->player_repository->method( 'find' )->willReturnCallback(
            function ( $id ) use ( $secretary ) {
                if ( 100 === $id ) {
                    return $secretary;
                }
                return null;
            }
        );

        $dto = new Fixture_Details_DTO( $fixture );
        $result = $this->service->enrich( $dto );

        $this->assertNotNull( $result->home_team );
        $this->assertNotNull( $result->home_team->match_secretary );
        $this->assertEquals( 'John Sec', $result->home_team->match_secretary->get_fullname() );
    }

    public function test_enrich_resolves_fixture_link() {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_season' )->willReturn( '2025' );

        $league = $this->createStub( League::class );

        $league_repo = $this->createStub( League_Repository_Interface::class );
        $league_repo->method( 'find_by_id' )->willReturn( $league );

        $link_service = $this->createStub( Fixture_Link_Service_Interface::class );
        $link_service->method( 'get_fixture_link' )->willReturn( 'https://example.com/match/123' );

        $this->service = new Fixture_Details_Assembler(
            $league_repo,
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( Competition_Repository_Interface::class ),
            $this->team_repository,
            $this->club_repository,
            $this->createStub( Rubber_Repository_Interface::class ),
            $this->league_team_repository,
            $this->player_repository,
            $link_service,
            $this->permission_service,
            $this->club_role_repository
        );

        $dto = new Fixture_Details_DTO( $fixture );
        $result = $this->service->enrich( $dto );

        $this->assertEquals( 'https://example.com/match/123', $result->fixture_link );
        $this->assertEquals( 'https://example.com/match/123', $result->link );
    }

    private function enrich_with_leg( ?int $leg, int $tie_calls ): Fixture_Details_DTO {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_season' )->willReturn( '2025' );
        $fixture->method( 'get_leg' )->willReturn( $leg );

        $league_repo = $this->createStub( League_Repository_Interface::class );
        $league_repo->method( 'find_by_id' )->willReturn( $this->createStub( League::class ) );

        $link_service = $this->createMock( Fixture_Link_Service_Interface::class );
        $link_service->method( 'get_fixture_link' )->willReturn( '/match/x/leg-2/' );
        $link_service->expects( $this->exactly( $tie_calls ) )->method( 'get_tie_link' )->willReturn( '/match/x/' );

        $service = new Fixture_Details_Assembler(
            $league_repo,
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( Competition_Repository_Interface::class ),
            $this->team_repository,
            $this->club_repository,
            $this->createStub( Rubber_Repository_Interface::class ),
            $this->league_team_repository,
            $this->player_repository,
            $link_service,
            $this->permission_service,
            $this->club_role_repository
        );

        return $service->enrich( new Fixture_Details_DTO( $fixture ) );
    }

    public function test_enrich_sets_tie_link_for_leg_fixture(): void {
        $result = $this->enrich_with_leg( 2, 1 );

        $this->assertSame( '/match/x/', $result->tie_link );
        $this->assertSame( '/match/x/leg-2/', $result->link );
    }

    public function test_enrich_leaves_tie_link_null_without_leg(): void {
        $result = $this->enrich_with_leg( null, 0 );

        $this->assertNull( $result->tie_link );
    }

    public function test_enrich_populates_club_players_filtered_by_gender(): void {
        $event_types_men_only   = [ 'MD', 'MS', 'BD', 'BS' ];
        $event_types_women_only = [ 'WD', 'WS', 'GD', 'GS' ];
        $event_types_both       = [ 'XD', 'LD', 'UNKNOWN' ];

        $all_types = array_merge( $event_types_men_only, $event_types_women_only, $event_types_both );

        $leagues_map = [];
        $events_map  = [];
        $fixtures    = [];

        $league_id_base = 100;
        $event_id_base  = 500;
        $fixture_id_base = 1000;

        foreach ( $all_types as $idx => $type ) {
            $league_id  = $league_id_base + $idx;
            $event_id   = $event_id_base + $idx;
            $fixture_id = $fixture_id_base + $idx;

            $fixture = $this->createStub( \Racketmanager\Domain\Fixture\Fixture::class );
            $fixture->method( 'get_id' )->willReturn( $fixture_id );
            $fixture->method( 'get_league_id' )->willReturn( $league_id );
            $fixture->method( 'get_home_team' )->willReturn( '10' );
            $fixture->method( 'get_away_team' )->willReturn( '20' );
            $fixture->method( 'get_season' )->willReturn( '2025' );
            $fixtures[ $type ] = $fixture;

            $league = $this->createStub( \Racketmanager\Domain\Competition\League::class );
            $league->method( 'get_event_id' )->willReturn( $event_id );
            $leagues_map[] = [ $league_id, $league ];

            $event = $this->createStub( \Racketmanager\Domain\Competition\Event::class );
            $event->method( 'get_type' )->willReturn( $type );
            $events_map[] = [ $event_id, $event ];
        }

        $this->league_repository = $this->createStub( League_Repository_Interface::class );
        $this->league_repository->method( 'find_by_id' )->willReturnMap( $leagues_map );

        $this->event_repository = $this->createStub( Event_Repository_Interface::class );
        $this->event_repository->method( 'find_by_id' )->willReturnMap( $events_map );

        $this->service = new Fixture_Details_Assembler(
            $this->league_repository,
            $this->event_repository,
            $this->createStub( Competition_Repository_Interface::class ),
            $this->team_repository,
            $this->club_repository,
            $this->createStub( Rubber_Repository_Interface::class ),
            $this->league_team_repository,
            $this->player_repository,
            $this->createStub( Fixture_Link_Service_Interface::class ),
            $this->permission_service,
            $this->club_role_repository
        );

        $home_team = $this->createStub( \Racketmanager\Domain\Team\Team::class );
        $home_team->method( 'get_club_id' )->willReturn( 100 );
        $away_team = $this->createStub( \Racketmanager\Domain\Team\Team::class );
        $away_team->method( 'get_club_id' )->willReturn( 200 );
        $this->team_repository->method( 'find_by_id' )->willReturnMap(
            [
                [ 10, $home_team ],
                [ 20, $away_team ],
            ]
        );

        $player_m = Player_Factory::from_object( (object) [ 'display_name' => 'Male Player', 'ID' => 1001, 'year_of_birth' => null ] );
        $player_f = Player_Factory::from_object( (object) [ 'display_name' => 'Female Player', 'ID' => 2001, 'year_of_birth' => null ] );

        $this->player_repository->method( 'find_club_players_with_details' )->willReturnCallback(
            function ( $club_id, $status, $gender ) {
                if ( 'm' === $gender ) {
                      return [ (object) [ 'registration_id' => 5001, 'user_id' => 1001 ] ];
                }
                if ( 'f' === $gender ) {
                    return [ (object) [ 'registration_id' => 6001, 'user_id' => 2001 ] ];
                }
                return [];
            }
        );

        $this->player_repository->method( 'find' )->willReturnCallback(
            function ( $id ) use ( $player_m, $player_f ) {
                if ( 1001 === $id ) {
                      return $player_m;
                }
                if ( 2001 === $id ) {
                    return $player_f;
                }
                return null;
            }
        );

        // Test men-only event types (MD, MS, BD, BS)
        foreach ( $event_types_men_only as $type ) {
            $dto = new Fixture_Details_DTO( $fixtures[ $type ] );
            $this->service->enrich( $dto );
            $this->assertCount( 1, $dto->club_players['home']['m'], "Type {$type} should have male players" );
            $this->assertEmpty( $dto->club_players['home']['f'], "Type {$type} should have empty female players" );
        }

        // Test women-only event types (WD, WS, GD, GS)
        foreach ( $event_types_women_only as $type ) {
            $dto = new Fixture_Details_DTO( $fixtures[ $type ] );
            $this->service->enrich( $dto );
            $this->assertEmpty( $dto->club_players['home']['m'], "Type {$type} should have empty male players" );
            $this->assertCount( 1, $dto->club_players['home']['f'], "Type {$type} should have female players" );
        }

        // Test both-gender event types (XD, LD, fallback)
        foreach ( $event_types_both as $type ) {
            $dto = new Fixture_Details_DTO( $fixtures[ $type ] );
            $this->service->enrich( $dto );
            $this->assertCount( 1, $dto->club_players['home']['m'], "Type {$type} should have male players" );
            $this->assertCount( 1, $dto->club_players['home']['f'], "Type {$type} should have female players" );
        }
    }

    public function test_enrich_resolves_competition_when_event_has_competition_id(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_season' )->willReturn( '2025' );

        $league = $this->createStub( League::class );
        $league->method( 'get_event_id' )->willReturn( 20 );

        $event = $this->createStub( \Racketmanager\Domain\Competition\Event::class );
        $event->method( 'get_competition_id' )->willReturn( 30 );

        $competition = $this->createStub( \Racketmanager\Domain\Competition\Competition::class );

        // Key each lookup to expected IDs to prove exact ID propagation along the chain
        $this->league_repository->method( 'find_by_id' )->willReturnCallback( fn( $id ) => 10 === $id ? $league : null );
        $this->event_repository->method( 'find_by_id' )->willReturnCallback( fn( $id ) => 20 === $id ? $event : null );
        $this->competition_repository->method( 'find_by_id' )->willReturnCallback( fn( $id ) => 30 === $id ? $competition : null );

        $dto = new Fixture_Details_DTO( $fixture );
        $result = $this->service->enrich( $dto );

        $this->assertSame( $league, $result->league );
        $this->assertSame( $event, $result->event );
        $this->assertSame( $competition, $result->competition );
    }

    public function test_enrich_resolves_home_and_away_approver_names(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_season' )->willReturn( '2025' );
        $fixture->method( 'get_home_approver' )->willReturn( 101 );
        $fixture->method( 'get_away_approver' )->willReturn( 102 );

        $home_approver = $this->createStub( \Racketmanager\Domain\Player\Player::class );
        $home_approver->method( 'get_fullname' )->willReturn( 'Alice Home Approver' );

        $away_approver = $this->createStub( \Racketmanager\Domain\Player\Player::class );
        $away_approver->method( 'get_fullname' )->willReturn( 'Bob Away Approver' );

        $this->player_repository->method( 'find' )->willReturnCallback(
            function ( $id ) use ( $home_approver, $away_approver ) {
                if ( 101 === $id ) {
                      return $home_approver;
                }
                if ( 102 === $id ) {
                    return $away_approver;
                }
                return null;
            }
        );

        $dto = new Fixture_Details_DTO( $fixture );
        $result = $this->service->enrich( $dto );

        $this->assertSame( 'Alice Home Approver', $result->home_approver_name );
        $this->assertSame( 'Bob Away Approver', $result->away_approver_name );
    }

    public function test_enrich_handles_approver_not_found(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_season' )->willReturn( '2025' );
        $fixture->method( 'get_home_approver' )->willReturn( 991 );
        $fixture->method( 'get_away_approver' )->willReturn( 992 );

        $this->player_repository->method( 'find' )->willReturn( null );

        $dto = new Fixture_Details_DTO( $fixture );
        $result = $this->service->enrich( $dto );

        $this->assertNull( $result->home_approver_name );
        $this->assertNull( $result->away_approver_name );
    }

    public function test_enrich_uses_unknown_team_name_when_team_details_are_null(): void {
        $home_team = $this->createStub( \Racketmanager\Domain\Team\Team::class );
        $home_team->method( 'get_name' )->willReturn( 'Home Team' );
        $home_team->method( 'get_club_id' )->willReturn( 10 );

        $away_team = $this->createStub( \Racketmanager\Domain\Team\Team::class );
        $away_team->method( 'get_name' )->willReturn( 'Away Team' );
        $away_team->method( 'get_club_id' )->willReturn( 20 );

        $this->team_repository->method( 'find_by_id' )->willReturnCallback(
            function ( $id ) use ( $home_team, $away_team ) {
                if ( 1 === $id ) {
                      return $home_team;
                }
                if ( 2 === $id ) {
                    return $away_team;
                }
                return null; // ID 0 or missing (e.g. 999) returns null
            }
        );

        // Scenario 1: Home resolves, away is not found -> "Home Team vs Unknown"
        $fixture_home_only = $this->createStub( Fixture::class );
        $fixture_home_only->method( 'get_id' )->willReturn( 1 );
        $fixture_home_only->method( 'get_season' )->willReturn( '2025' );
        $fixture_home_only->method( 'get_home_team' )->willReturn( '1' );
        $fixture_home_only->method( 'get_away_team' )->willReturn( '999' );

        $dto_home_only = new Fixture_Details_DTO( $fixture_home_only );
        $this->service->enrich( $dto_home_only );
        $this->assertNotNull( $dto_home_only->home_team );
        $this->assertNull( $dto_home_only->away_team );
        $this->assertNull( $dto_home_only->fixture_title );

        // Scenario 2: Home is ID 0, away resolves -> "Unknown vs Away Team"
        $fixture_away_only = $this->createStub( Fixture::class );
        $fixture_away_only->method( 'get_id' )->willReturn( 2 );
        $fixture_away_only->method( 'get_season' )->willReturn( '2025' );
        $fixture_away_only->method( 'get_home_team' )->willReturn( '0' );
        $fixture_away_only->method( 'get_away_team' )->willReturn( '2' );

        $dto_away_only = new Fixture_Details_DTO( $fixture_away_only );
        $this->service->enrich( $dto_away_only );
        $this->assertNull( $dto_away_only->home_team );
        $this->assertNotNull( $dto_away_only->away_team );
        $this->assertNull( $dto_away_only->fixture_title );

        // Scenario 3: Both teams null -> "Unknown vs Unknown"
        $fixture_both_unknown = $this->createStub( Fixture::class );
        $fixture_both_unknown->method( 'get_id' )->willReturn( 3 );
        $fixture_both_unknown->method( 'get_season' )->willReturn( '2025' );
        $fixture_both_unknown->method( 'get_home_team' )->willReturn( '0' );
        $fixture_both_unknown->method( 'get_away_team' )->willReturn( '999' );

        $dto_both_unknown = new Fixture_Details_DTO( $fixture_both_unknown );
        $this->service->enrich( $dto_both_unknown );
        $this->assertNull( $dto_both_unknown->home_team );
        $this->assertNull( $dto_both_unknown->away_team );
        $this->assertNull( $dto_both_unknown->fixture_title );
    }

    public function test_get_team_details_detects_withdrawn_status(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_season' )->willReturn( '2025' );
        $fixture->method( 'get_home_team' )->willReturn( '5' );
        $fixture->method( 'get_away_team' )->willReturn( '6' );

        $team_home = $this->createStub( \Racketmanager\Domain\Team\Team::class );
        $team_home->method( 'get_name' )->willReturn( 'Home Withdrawn Team' );
        $team_home->method( 'get_club_id' )->willReturn( 50 );

        $team_away = $this->createStub( \Racketmanager\Domain\Team\Team::class );
        $team_away->method( 'get_name' )->willReturn( 'Away Active Team' );
        $team_away->method( 'get_club_id' )->willReturn( 60 );

        $this->team_repository->method( 'find_by_id' )->willReturnCallback(
            function ( $id ) use ( $team_home, $team_away ) {
                if ( 5 === $id ) {
                      return $team_home;
                }
                if ( 6 === $id ) {
                    return $team_away;
                }
                return null;
            }
        );

        $league_team_home = \Racketmanager\Domain\Competition\League_Team::from_array(
            [
                'status' => 'withdrawn',
            ]
        );
        $league_team_away = \Racketmanager\Domain\Competition\League_Team::from_array(
            [
                'status' => 'active',
            ]
        );

        $this->league_team_repository->method( 'find_by_team_league_and_season' )->willReturnCallback(
            function ( $team_id, $league_id, $season ) use ( $league_team_home, $league_team_away ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
                if ( 5 === $team_id ) {
                    return $league_team_home;
                }
                if ( 6 === $team_id ) {
                    return $league_team_away;
                }
                return null;
            }
        );

        $dto = new Fixture_Details_DTO( $fixture );
        $result = $this->service->enrich( $dto );

        $this->assertNotNull( $result->home_team );
        $this->assertTrue( $result->home_team->is_withdrawn );
        $this->assertNotNull( $result->away_team );
        $this->assertFalse( $result->away_team->is_withdrawn );
    }

    public function test_get_team_details_withdrawn_false_when_league_team_is_null(): void {
        $reflection = new \ReflectionClass( $this->service );
        $method = $reflection->getMethod( 'get_team_details' );

        $team = $this->createStub( \Racketmanager\Domain\Team\Team::class );
        $team->method( 'get_club_id' )->willReturn( 50 );
        $this->team_repository->method( 'find_by_id' )->willReturn( $team );

        // league_team is null (find_by_team_league_and_season returns null)
        $this->league_team_repository->method( 'find_by_team_league_and_season' )->willReturn( null );

        $details = $method->invoke( $this->service, 5, 10, '2025' );
        $this->assertNotNull( $details );
        $this->assertFalse( $details->is_withdrawn );
    }

    public function test_get_team_details_returns_null_when_team_id_is_zero_or_not_found(): void {
        $reflection = new \ReflectionClass( $this->service );
        $method = $reflection->getMethod( 'get_team_details' );

        // 1. When team_id is 0: configure team_repository to return a real Team object for any call.
        // If the 0 === $team_id guard were removed or broken, find_by_id(0) would return this team and result would NOT be null.
        $team = $this->createStub( \Racketmanager\Domain\Team\Team::class );
        $this->team_repository->method( 'find_by_id' )->willReturn( $team );

        $result_zero = $method->invoke( $this->service, 0, 10, '2025' );
        $this->assertNull( $result_zero, 'get_team_details must return null for team ID 0 without querying repository' );

        // 2. When team_repository->find_by_id() explicitly returns null for a missing team ID
        $team_repo_missing = $this->createStub( Team_Repository_Interface::class );
        $team_repo_missing->method( 'find_by_id' )->willReturnCallback( fn( $id ) => null ); // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found

        $service_with_missing_repo = new Fixture_Details_Assembler(
            $this->league_repository,
            $this->event_repository,
            $this->competition_repository,
            $team_repo_missing,
            $this->club_repository,
            $this->createStub( Rubber_Repository_Interface::class ),
            $this->league_team_repository,
            $this->player_repository,
            $this->createStub( Fixture_Link_Service_Interface::class ),
            $this->permission_service,
            $this->club_role_repository
        );

        $result_not_found = $method->invoke( $service_with_missing_repo, 404, 10, '2025' );
        $this->assertNull( $result_not_found, 'get_team_details must return null when team is not found in repository' );
    }

    /**
     * Helper to create a domain-accurate Club_Player_DTO.
     */
    private function create_club_player_dto( int $registration_id, int $user_id, string $name, ?string $gender = 'm' ): Club_Player_DTO {
        $player = Player_Factory::from_object(
            (object) [
                'ID'           => $user_id,
                'display_name' => $name,
                'gender'       => $gender,
            ]
        );
        $club = new Club();
        $reg  = Club_Player::from_array(
            [
                'id'        => $registration_id,
                'player_id' => $user_id,
                'club_id'   => 1,
            ]
        );
        return new Club_Player_DTO( $player, $club, $reg );
    }

    public function test_enrich_appends_rubber_assigned_players_and_sorts_alphabetically(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 100 );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_home_team' )->willReturn( '1' );
        $fixture->method( 'get_away_team' )->willReturn( '2' );
        $fixture->method( 'get_season' )->willReturn( '2025' );

        $league = $this->createStub( League::class );
        $league->method( 'get_event_id' )->willReturn( 20 );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );

        $event = $this->createStub( Event::class );
        $event->method( 'get_type' )->willReturn( 'XD' ); // supports both 'm' and 'f'
        $this->event_repository->method( 'find_by_id' )->willReturn( $event );

        $home_team = $this->createStub( Team::class );
        $home_team->method( 'get_club_id' )->willReturn( 10 );
        $away_team = $this->createStub( Team::class );
        $away_team->method( 'get_club_id' )->willReturn( 20 );
        $this->team_repository->method( 'find_by_id' )->willReturnCallback(
            function ( $id ) use ( $home_team, $away_team ) {
                if ( 1 === $id ) {
                    return $home_team;
                }
                if ( 2 === $id ) {
                    return $away_team;
                }
                return null;
            }
        );

        // Initial club players from repository (before rubber enrichment)
        // Club 10 (home): Charlie Brown (m), Wendy Darling (f)
        // Club 20 (away): Bob Jones (m), Tina Turner (f)
        $this->player_repository->method( 'find_club_players_with_details' )->willReturnCallback(
            function ( $club_id, $status, $gender ) {
                if ( 10 === $club_id && 'm' === $gender ) {
                    return [ (object) [ 'user_id' => 11, 'registration_id' => 110 ] ];
                }
                if ( 10 === $club_id && 'f' === $gender ) {
                    return [ (object) [ 'user_id' => 12, 'registration_id' => 120 ] ];
                }
                if ( 20 === $club_id && 'm' === $gender ) {
                    return [ (object) [ 'user_id' => 21, 'registration_id' => 210 ] ];
                }
                if ( 20 === $club_id && 'f' === $gender ) {
                    return [ (object) [ 'user_id' => 22, 'registration_id' => 220 ] ];
                }
                return [];
            }
        );

        $player_names = [
            11 => [ 'name' => 'Charlie Brown', 'gender' => 'm' ],
            12 => [ 'name' => 'Wendy Darling', 'gender' => 'f' ],
            21 => [ 'name' => 'Bob Jones', 'gender' => 'm' ],
            22 => [ 'name' => 'Tina Turner', 'gender' => 'f' ],
            // Rubber assigned players
            31 => [ 'name' => 'Aaron Adams', 'gender' => 'm' ],
            32 => [ 'name' => 'Alice Cooper', 'gender' => 'f' ],
            33 => [ 'name' => 'David Davies', 'gender' => 'm' ],
            41 => [ 'name' => 'Adam Ant', 'gender' => 'm' ],
            42 => [ 'name' => 'Abby Gale', 'gender' => 'f' ],
            43 => [ 'name' => 'Daniel Day', 'gender' => 'm' ],
        ];

        $this->player_repository->method( 'find' )->willReturnCallback(
            function ( $id ) use ( $player_names ) {
                if ( isset( $player_names[ $id ] ) ) {
                    return Player_Factory::from_object(
                        (object) [
                            'ID'           => $id,
                            'display_name' => $player_names[ $id ]['name'],
                            'gender'       => $player_names[ $id ]['gender'],
                        ]
                    );
                }
                return null;
            }
        );

        // Rubbers with assigned players
        $rubber1 = new Rubber();
        $rubber1->set_players(
            [
                'home' => [
                    1 => $this->create_club_player_dto( 310, 31, 'Aaron Adams', 'm' ),
                    2 => $this->create_club_player_dto( 320, 32, 'Alice Cooper', 'f' ),
                ],
                'away' => [
                    1 => $this->create_club_player_dto( 410, 41, 'Adam Ant', 'm' ),
                    2 => $this->create_club_player_dto( 420, 42, 'Abby Gale', 'f' ),
                ],
            ]
        );

        $rubber2 = new Rubber();
        $rubber2->set_players(
            [
                'home' => [
                    1 => $this->create_club_player_dto( 330, 33, 'David Davies', 'm' ),
                ],
                'away' => [
                    1 => $this->create_club_player_dto( 430, 43, 'Daniel Day', 'm' ),
                ],
            ]
        );

        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [ $rubber1, $rubber2 ] );

        $dto = new Fixture_Details_DTO( $fixture );
        $this->service->enrich( $dto );

        // 1. Assert counts
        $this->assertCount( 3, $dto->club_players['home']['m'] );
        $this->assertCount( 2, $dto->club_players['home']['f'] );
        $this->assertCount( 3, $dto->club_players['away']['m'] );
        $this->assertCount( 2, $dto->club_players['away']['f'] );

        // 2. Assert alphabetical sorting by full name for each opponent and gender
        $home_m_names = array_map( fn( $p ) => $p->get_fullname(), $dto->club_players['home']['m'] );
        $this->assertSame( [ 'Aaron Adams', 'Charlie Brown', 'David Davies' ], $home_m_names );

        $home_f_names = array_map( fn( $p ) => $p->get_fullname(), $dto->club_players['home']['f'] );
        $this->assertSame( [ 'Alice Cooper', 'Wendy Darling' ], $home_f_names );

        $away_m_names = array_map( fn( $p ) => $p->get_fullname(), $dto->club_players['away']['m'] );
        $this->assertSame( [ 'Adam Ant', 'Bob Jones', 'Daniel Day' ], $away_m_names );

        $away_f_names = array_map( fn( $p ) => $p->get_fullname(), $dto->club_players['away']['f'] );
        $this->assertSame( [ 'Abby Gale', 'Tina Turner' ], $away_f_names );

        // 3. Assert player identity mutation (Player ID set to registration_id)
        $home_m_ids = array_map( fn( $p ) => $p->get_id(), $dto->club_players['home']['m'] );
        $this->assertSame( [ 310, 110, 330 ], $home_m_ids );

        $home_f_ids = array_map( fn( $p ) => $p->get_id(), $dto->club_players['home']['f'] );
        $this->assertSame( [ 320, 120 ], $home_f_ids );

        $away_m_ids = array_map( fn( $p ) => $p->get_id(), $dto->club_players['away']['m'] );
        $this->assertSame( [ 410, 210, 430 ], $away_m_ids );

        $away_f_ids = array_map( fn( $p ) => $p->get_id(), $dto->club_players['away']['f'] );
        $this->assertSame( [ 420, 220 ], $away_f_ids );

        // 4. Assert side isolation: no home player in away, no away player in home
        foreach ( $home_m_names as $name ) {
            $this->assertNotContains( $name, $away_m_names );
        }
        foreach ( $home_f_names as $name ) {
            $this->assertNotContains( $name, $away_f_names );
        }

        // 5. Assert gender isolation: no male player in female, no female player in male
        foreach ( $home_m_names as $name ) {
            $this->assertNotContains( $name, $home_f_names );
        }
        foreach ( $away_m_names as $name ) {
            $this->assertNotContains( $name, $away_f_names );
        }
    }

    public function test_append_single_assigned_player_deduplicates_by_registration_id(): void {
        $reflection = new \ReflectionClass( $this->service );
        $method     = $reflection->getMethod( 'append_single_assigned_player' );

        $fixture = $this->createStub( Fixture::class );
        $dto     = new Fixture_Details_DTO( $fixture );

        // Pre-populate home and away club players with an existing player
        // Existing player has registration_id = 500, but user_id = 100
        $existing_player = Player_Factory::from_object(
            (object) [
                'ID'           => 100,
                'display_name' => 'Existing Home Player',
                'gender'       => 'm',
            ]
        );
        $existing_player->set_id( 500 );
        $dto->club_players['home']['m'] = [ $existing_player ];
        $dto->club_players['away']['m'] = [];

        // Return matching players from the repository during this test.
        $this->player_repository->method( 'find' )->willReturnCallback(
            function ( $id ) {
                return Player_Factory::from_object(
                    (object) [
                        'ID'           => $id,
                        'display_name' => "Player User $id",
                        'gender'       => 'm',
                    ]
                );
            }
        );

        // Case 1: Same registration_id (500)
        // Must be deduplicated (not appended) because get_id() === 500
        $player_same_reg = (object) [
            'registration_id' => 500,
            'user_id'         => 101,
            'gender'          => 'm',
        ];
        $method->invoke( $this->service, $dto, 'home', $player_same_reg );

        $this->assertCount( 1, $dto->club_players['home']['m'], 'Player with matching registration_id must be deduplicated' );
        $this->assertSame( 500, $dto->club_players['home']['m'][0]->get_id() );
        $this->assertSame( 'Existing Home Player', $dto->club_players['home']['m'][0]->get_fullname() );

        // Case 2: DIFFERENT registration_id (501)
        // Must NOT be deduplicated; must be appended with its ID mutated to 501
        $player_diff_reg = (object) [
            'registration_id' => 501,
            'user_id'         => 100,
            'gender'          => 'm',
        ];
        $method->invoke( $this->service, $dto, 'home', $player_diff_reg );

        $this->assertCount( 2, $dto->club_players['home']['m'], 'Player with different registration_id must be appended' );
        $this->assertSame( 500, $dto->club_players['home']['m'][0]->get_id() );
        $this->assertSame( 501, $dto->club_players['home']['m'][1]->get_id() );

        // Case 3: Same registration_id (500) on DIFFERENT opponent side ('away')
        // Must NOT be deduplicated against home; must be appended to away side
        $player_away = (object) [
            'registration_id' => 500,
            'user_id'         => 102,
            'gender'          => 'm',
        ];
        $method->invoke( $this->service, $dto, 'away', $player_away );

        $this->assertCount( 1, $dto->club_players['away']['m'], 'Deduplication must be scoped to the opponent side' );
        $this->assertSame( 500, $dto->club_players['away']['m'][0]->get_id() );
    }

    public function test_append_single_assigned_player_defaults_gender_to_male_and_normalizes_case(): void {
        $reflection = new \ReflectionClass( $this->service );
        $method     = $reflection->getMethod( 'append_single_assigned_player' );

        $fixture = $this->createStub( Fixture::class );
        $dto     = new Fixture_Details_DTO( $fixture );

        $this->player_repository->method( 'find' )->willReturnCallback(
            function ( $id ) {
                return Player_Factory::from_object(
                    (object) [
                        'ID'           => $id,
                        'display_name' => "Player $id",
                    ]
                );
            }
        );

        // 1. Missing / null gender defaults to 'm'
        $player_no_gender = (object) [
            'registration_id' => 701,
            'user_id'         => 71,
        ];
        $method->invoke( $this->service, $dto, 'home', $player_no_gender );

        $this->assertCount( 1, $dto->club_players['home']['m'] );
        $this->assertEmpty( $dto->club_players['home']['f'] ?? [] );
        $this->assertSame( 701, $dto->club_players['home']['m'][0]->get_id() );

        // 2. Uppercase 'F' normalized to 'f'
        $player_upper_f = (object) [
            'registration_id' => 702,
            'user_id'         => 72,
            'gender'          => 'F',
        ];
        $method->invoke( $this->service, $dto, 'home', $player_upper_f );

        $this->assertCount( 1, $dto->club_players['home']['f'] );
        $this->assertSame( 702, $dto->club_players['home']['f'][0]->get_id() );

        // 3. Uppercase 'M' normalized to 'm'
        $player_upper_m = (object) [
            'registration_id' => 703,
            'user_id'         => 73,
            'gender'          => 'M',
        ];
        $method->invoke( $this->service, $dto, 'home', $player_upper_m );

        $this->assertCount( 2, $dto->club_players['home']['m'] );
        $this->assertSame( 703, $dto->club_players['home']['m'][1]->get_id() );
    }

    public function test_append_single_assigned_player_skips_when_player_not_found_in_repository(): void {
        $reflection = new \ReflectionClass( $this->service );
        $method     = $reflection->getMethod( 'append_single_assigned_player' );

        $fixture = $this->createStub( Fixture::class );
        $dto     = new Fixture_Details_DTO( $fixture );

        // player_repository returns null for ID 9999
        $this->player_repository->method( 'find' )->willReturn( null );

        $player_missing = (object) [
            'registration_id' => 801,
            'user_id'         => 9999,
            'gender'          => 'm',
        ];

        $method->invoke( $this->service, $dto, 'home', $player_missing );

        $this->assertEmpty( $dto->club_players['home']['m'] );
    }

    public function test_append_rubber_assigned_players_handles_empty_rubbers_and_null_player_slots(): void {
        $reflection = new \ReflectionClass( $this->service );
        $method     = $reflection->getMethod( 'append_rubber_assigned_players' );

        $fixture = $this->createStub( Fixture::class );
        $dto     = new Fixture_Details_DTO( $fixture );

        // 1. When $dto->rubbers is empty: exits cleanly
        $dto->rubbers = [];
        $dto->club_players['home'] = [ 'm' => [], 'f' => [] ];
        $dto->club_players['away'] = [ 'm' => [], 'f' => [] ];

        $method->invoke( $this->service, $dto, [ 'home', 'away' ] );
        $this->assertEmpty( $dto->club_players['home']['m'] );

        // 2. Rubber with null player slot and missing opponent array
        $valid_player_dto = $this->create_club_player_dto( 901, 91, 'Valid Rubber Player', 'm' );
        $this->player_repository->method( 'find' )->willReturnCallback(
            function ( $id ) {
                return Player_Factory::from_object(
                    (object) [
                        'ID'           => $id,
                        'display_name' => 'Valid Rubber Player',
                        'gender'       => 'm',
                    ]
                );
            }
        );

        $rubber = new Rubber();
        // home has a null entry (unassigned slot) and a valid player; away is omitted entirely
        $rubber->set_players(
            [
                'home' => [
                    1 => null,
                    2 => $valid_player_dto,
                ],
            ]
        );

        $dto->rubbers = [ $rubber ];
        $method->invoke( $this->service, $dto, [ 'home', 'away' ] );

        $this->assertCount( 1, $dto->club_players['home']['m'] );
        $this->assertSame( 901, $dto->club_players['home']['m'][0]->get_id() );
        $this->assertSame( 'Valid Rubber Player', $dto->club_players['home']['m'][0]->get_fullname() );
        $this->assertEmpty( $dto->club_players['away']['m'] );
    }

    public function test_sort_club_players_alphabetically(): void {
        $reflection = new \ReflectionClass( $this->service );
        $method     = $reflection->getMethod( 'sort_club_players_alphabetically' );

        $fixture = $this->createStub( Fixture::class );
        $dto     = new Fixture_Details_DTO( $fixture );

        $p_zara    = Player_Factory::from_object( (object) [ 'ID' => 1, 'display_name' => 'Zara Young' ] );
        $p_adam    = Player_Factory::from_object( (object) [ 'ID' => 2, 'display_name' => 'Adam Brown' ] );
        $p_charlie = Player_Factory::from_object( (object) [ 'ID' => 3, 'display_name' => 'Charlie Cox' ] );

        $dto->club_players['home']['m'] = [ $p_zara, $p_adam, $p_charlie ];
        $dto->club_players['home']['f'] = []; // empty array should not produce errors
        $dto->club_players['away']['m'] = [];
        $dto->club_players['away']['f'] = [];

        $method->invoke( $this->service, $dto, [ 'home', 'away' ] );

        $sorted_names = array_map( fn( $p ) => $p->get_fullname(), $dto->club_players['home']['m'] );
        $this->assertSame( [ 'Adam Brown', 'Charlie Cox', 'Zara Young' ], $sorted_names );
    }

    public function test_enrich_does_not_duplicate_rubber_player_already_in_club_players_list(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 100 );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_home_team' )->willReturn( '1' );
        $fixture->method( 'get_away_team' )->willReturn( '2' );
        $fixture->method( 'get_season' )->willReturn( '2025' );

        $league = $this->createStub( League::class );
        $league->method( 'get_event_id' )->willReturn( 20 );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );

        $event = $this->createStub( Event::class );
        $event->method( 'get_type' )->willReturn( 'MD' ); // Men's Doubles ('m' only)
        $this->event_repository->method( 'find_by_id' )->willReturn( $event );

        $home_team = $this->createStub( Team::class );
        $home_team->method( 'get_club_id' )->willReturn( 10 );
        $away_team = $this->createStub( Team::class );
        $away_team->method( 'get_club_id' )->willReturn( 20 );
        $this->team_repository->method( 'find_by_id' )->willReturnCallback(
            function ( $id ) use ( $home_team, $away_team ) {
                if ( 1 === $id ) {
                    return $home_team;
                }
                if ( 2 === $id ) {
                    return $away_team;
                }
                return null;
            }
        );

        // Pre-populate club players from repository:
        // Home club 10: User 31 with Registration ID 310 ("Home Club Player")
        // Away club 20: User 51 with Registration ID 510 ("Away Club Player")
        $this->player_repository->method( 'find_club_players_with_details' )->willReturnCallback(
            function ( $club_id, $status, $gender ) {
                if ( 10 === $club_id && 'm' === $gender ) {
                    return [ (object) [ 'user_id' => 31, 'registration_id' => 310 ] ];
                }
                if ( 20 === $club_id && 'm' === $gender ) {
                    return [ (object) [ 'user_id' => 51, 'registration_id' => 510 ] ];
                }
                return [];
            }
        );

        $find_call_counts = [];
        $this->player_repository->method( 'find' )->willReturnCallback(
            function ( $id ) use ( &$find_call_counts ) {
                $find_call_counts[ $id ] = ( $find_call_counts[ $id ] ?? 0 ) + 1;
                $names = [
                    31 => 'Home Club Player',
                    51 => 'Away Club Player',
                    41 => 'Away Assigned Player',
                ];
                if ( isset( $names[ $id ] ) ) {
                    return Player_Factory::from_object(
                        (object) [
                            'ID'           => $id,
                            'display_name' => $names[ $id ],
                            'gender'       => 'm',
                        ]
                    );
                }
                return null;
            }
        );

        // Case A: Home side assigned player in Rubber 1 matches existing active club player (reg 310, user 31).
        // Case B: Away side assigned player (reg 410, user 41) is assigned in BOTH Rubber 1 and Rubber 2.
        $rubber1 = new Rubber();
        $rubber1->set_players(
            [
                'home' => [
                    1 => $this->create_club_player_dto( 310, 31, 'Home Club Player', 'm' ),
                ],
                'away' => [
                    1 => $this->create_club_player_dto( 410, 41, 'Away Assigned Player', 'm' ),
                ],
            ]
        );

        $rubber2 = new Rubber();
        $rubber2->set_players(
            [
                'home' => [],
                'away' => [
                    1 => $this->create_club_player_dto( 410, 41, 'Away Assigned Player', 'm' ),
                ],
            ]
        );

        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [ $rubber1, $rubber2 ] );

        $dto = new Fixture_Details_DTO( $fixture );
        $this->service->enrich( $dto );

        // 1. Assert Home side counts and IDs: reg 310 was not duplicated
        $this->assertCount( 1, $dto->club_players['home']['m'] );
        $this->assertSame( [ 310 ], array_map( fn( $p ) => $p->get_id(), $dto->club_players['home']['m'] ) );
        $this->assertSame( [ 'Home Club Player' ], array_map( fn( $p ) => $p->get_fullname(), $dto->club_players['home']['m'] ) );

        // 2. Assert Away side counts and IDs: reg 410 was appended once (not duplicated across rubber 1 and rubber 2)
        $this->assertCount( 2, $dto->club_players['away']['m'] );
        $this->assertSame( [ 'Away Assigned Player', 'Away Club Player' ], array_map( fn( $p ) => $p->get_fullname(), $dto->club_players['away']['m'] ) );
        $this->assertSame( [ 410, 510 ], array_map( fn( $p ) => $p->get_id(), $dto->club_players['away']['m'] ) );

        // 3. Assert find() was not called an extra time for duplicate registrations:
        // - User 31 was found once during initial club players loading; during rubber enrichment, reg 310 was already present, so find(31) was NOT called again.
        // - User 41 was not in initial club list; during rubber 1 it was found once; during rubber 2, reg 410 was already present, so find(41) was NOT called again.
        // - User 51 was found once during initial club players loading.
        $this->assertSame( 1, $find_call_counts[31] ?? 0, 'player_repository->find(31) must only be called once' );
        $this->assertSame( 1, $find_call_counts[41] ?? 0, 'player_repository->find(41) must only be called once despite being in two rubbers' );
        $this->assertSame( 1, $find_call_counts[51] ?? 0, 'player_repository->find(51) must only be called once' );
    }
}
