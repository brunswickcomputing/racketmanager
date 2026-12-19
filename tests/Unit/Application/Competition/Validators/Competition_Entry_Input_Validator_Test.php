<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Validators;

use LogicException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Validators\Competition_Entry_Input_Validator;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\DTO\Club\Club_Hydration_DTO;
use Racketmanager\Domain\DTO\Competition\Event_Hydration_DTO;
use Racketmanager\Domain\DTO\Competition\League_Hydration_DTO;
use Racketmanager\Domain\DTO\Team\Team_Hydration_DTO;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Competition_Entry_Input_Validator_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_team_repository_lookup(): void {
        $team_repo = $this->createMock( Team_Repository_Interface::class );
        $team_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 5 )
            ->willReturn( null );

        $validator = new Competition_Entry_Input_Validator( team_repository: $team_repo );

        $validator->team( null );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'team_id_not_found' ], $validator->get_error_messages() );
        $this->assertSame( 404, $validator->get_status() );

        $validator2 = new Competition_Entry_Input_Validator( team_repository: $team_repo );
        $validator2->team( 5 );
        $this->assertTrue( $validator2->has_errors() );
        $this->assertSame( [ 'team_not_found' ], $validator2->get_error_messages() );
        $this->assertSame( 404, $validator2->get_status() );

        $team_repo_found = $this->createMock( Team_Repository_Interface::class );
        $team_repo_found->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( new Team( new Team_Hydration_DTO( id: 10, title: 'Team A' ) ) );

        $validator3 = new Competition_Entry_Input_Validator( team_repository: $team_repo_found );
        $validator3->team( 10 );
        $this->assertFalse( $validator3->has_errors() );
    }

    public function test_club_repository_lookup(): void {
        $club_repo = $this->createMock( Club_Repository_Interface::class );
        $club_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 3 )
            ->willReturn( null );

        $validator = new Competition_Entry_Input_Validator( club_repository: $club_repo );
        $validator->club( null, 'clubId' );
        $this->assertSame( [ 'clubId' ], $validator->get_error_fields() );
        $this->assertSame( 404, $validator->get_status() );

        $validator2 = new Competition_Entry_Input_Validator( club_repository: $club_repo );
        $validator2->club( '3' );
        $this->assertSame( [ 'club' ], $validator2->get_error_fields() );
        $this->assertSame( 404, $validator2->get_status() );

        $club_repo_found = $this->createMock( Club_Repository_Interface::class );
        $club_repo_found->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 3 )
            ->willReturn( new Club( new Club_Hydration_DTO( id: 3, name: 'Club A' ) ) );

        $validator3 = new Competition_Entry_Input_Validator( club_repository: $club_repo_found );
        $validator3->club( '3' );
        $this->assertFalse( $validator3->has_errors() );
    }

    public function test_league_repository_lookup(): void {
        $league_repo = $this->createMock( League_Repository_Interface::class );
        $league_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 4 )
            ->willReturn( null );

        $validator = new Competition_Entry_Input_Validator( league_repository: $league_repo );
        $validator->league( null );
        $this->assertSame( [ 'league_id' ], $validator->get_error_fields() );
        $this->assertSame( 404, $validator->get_status() );

        $validator2 = new Competition_Entry_Input_Validator( league_repository: $league_repo );
        $validator2->league( 4 );
        $this->assertSame( [ 'league_not_found' ], $validator2->get_error_messages() );
        $this->assertSame( 404, $validator2->get_status() );

        $league_repo_found = $this->createMock( League_Repository_Interface::class );
        $league_repo_found->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 4 )
            ->willReturn( new League( new League_Hydration_DTO( id: 4, name: 'Div 1' ) ) );

        $validator3 = new Competition_Entry_Input_Validator( league_repository: $league_repo_found );
        $validator3->league( 4 );
        $this->assertFalse( $validator3->has_errors() );
    }

    public function test_event_repository_lookup(): void {
        $event_repo = $this->createMock( Event_Repository_Interface::class );
        $event_repo->expects( $this->once() )
            ->method( 'find_by_name' )
            ->with( 'Mens Doubles' )
            ->willReturn( new Event( new Event_Hydration_DTO( id: 1, name: 'Mens Doubles' ) ) );

        $validator = new Competition_Entry_Input_Validator( event_repository: $event_repo );
        $validator->event( 'Mens Doubles' );
        $this->assertFalse( $validator->has_errors() );

        $validator_missing_repo = new Competition_Entry_Input_Validator();
        $this->expectException( LogicException::class );
        $validator_missing_repo->event( 'Mens Doubles' );
    }

    public function test_competition_open_and_season_set(): void {
        $validator = new Competition_Entry_Input_Validator();
        $closed_comp = (object) [ 'is_open' => false ];
        $validator->competition_open( $closed_comp );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'acceptance' ], $validator->get_error_fields() );

        $validator_season = new Competition_Entry_Input_Validator();
        $validator_season->season_set( '', [] );
        $this->assertSame( [ 'season_is_required' ], $validator_season->get_error_messages() );

        $validator_season2 = new Competition_Entry_Input_Validator();
        $validator_season2->season_set( '2026', [] );
        $this->assertSame( [ 'no_seasons_found' ], $validator_season2->get_error_messages() );

        $validator_season3 = new Competition_Entry_Input_Validator();
        $validator_season3->season_set( '2026', [ '2025' => '2025' ] );
        $this->assertSame( [ 'season_not_found' ], $validator_season3->get_error_messages() );
    }

    public function test_entry_form_scheduling_and_courts(): void {
        $validator = new Competition_Entry_Input_Validator();

        // Events missing teams
        $validator->events_missing_teams( [ 1, 2 ] );
        $this->assertSame( [ 'event-1', 'event-2' ], $validator->get_error_fields() );

        // Match time validation
        $start_times = [
            'weekday' => [ 'min' => '18:00', 'max' => '20:00' ],
            'weekend' => [ 'min' => '10:00', 'max' => '16:00' ],
        ];
        $validator_time = new Competition_Entry_Input_Validator();
        $validator_time->match_time( '17:00', 'team1', 2, $start_times );
        $this->assertSame( [ 'match_time_less_than_earliest_start' ], $validator_time->get_error_messages() );

        $validator_time2 = new Competition_Entry_Input_Validator();
        $validator_time2->match_time( '21:00', 'team1', 2, $start_times );
        $this->assertSame( [ 'match_time_greater_than_latest_start' ], $validator_time2->get_error_messages() );

        // Court needs
        $validator_courts = new Competition_Entry_Input_Validator();
        $court_data = [ 'courts' => 4, 'teams' => 2 ];
        $validator_courts->court_needs( 1, $court_data, 'Monday', '19:00' );
        $this->assertTrue( $validator_courts->has_errors() );
        $this->assertSame( [ 'numCourtsAvailable' ], $validator_courts->get_error_fields() );

        // Match overlap
        $validator_overlap = new Competition_Entry_Input_Validator();
        $validator_overlap->match_overlap( '19:00:00', '19:30:00', 'overlap_ref' );
        $this->assertSame( [ 'match_overlap' ], $validator_overlap->get_error_messages() );

        // Weekend match and free slots
        $validator_weekend = new Competition_Entry_Input_Validator();
        $validator_weekend->weekend_match( 'team2' );
        $validator_weekend->free_slots( '0' );
        $this->assertCount( 2, $validator_weekend->get_error_fields() );
    }

    public function test_match_time_weekday_boundary_uses_weekend_bounds_for_saturday_and_weekday_bounds_for_friday(): void {
        $start_times = [
            'weekday' => [ 'min' => '18:00', 'max' => '20:00' ],
            'weekend' => [ 'min' => '09:00', 'max' => '16:00' ],
        ];

        $saturday = new Competition_Entry_Input_Validator();
        $saturday->match_time( '10:00', 'team1', 5, $start_times );
        $this->assertFalse( $saturday->has_errors() );
        $this->assertSame( [], $saturday->get_error_messages() );

        $friday = new Competition_Entry_Input_Validator();
        $friday->match_time( '10:00', 'team1', 4, $start_times );
        $this->assertSame( [ 'matchtime-team1' ], $friday->get_error_fields() );
        $this->assertSame( [ 'match_time_less_than_earliest_start' ], $friday->get_error_messages() );
    }

    public function test_set_errors_and_get_details(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->set_errors( 'clubId', 'club_not_found', 404 );
        $validator->set_errors( 'event', 'Invalid event', 400 );

        $details = $validator->get_details();
        $this->assertTrue( $details->error );
        $this->assertSame( 400, $details->status );
        $this->assertSame( [ 'clubId', 'event' ], $details->err_flds );
        $this->assertSame( [ 'club_not_found', 'Invalid event' ], $details->err_msgs );
    }

    public function test_logged_in_entry(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->logged_in_entry( new \Racketmanager\Tests\Support\Fixed_Current_User( 0 ) );
        $this->assertTrue( $validator->has_errors() );
        $this->assertContains( 'clubId', $validator->get_error_fields() );
        $this->assertContains( 'you_must_be_logged_in_to_submit_an_entry', $validator->get_error_messages() );

        $validator_in = new Competition_Entry_Input_Validator();
        $validator_in->logged_in_entry( new \Racketmanager\Tests\Support\Fixed_Current_User( 5 ) );
        $this->assertFalse( $validator_in->has_errors() );
        $this->assertSame( [], $validator_in->get_error_fields() );
    }

    public function test_events_entry_validation(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->events_entry( [] );
        $this->assertContains( 'event', $validator->get_error_fields() );
        $this->assertContains( 'you_must_select_a_event_to_enter', $validator->get_error_messages() );

        $valid = new Competition_Entry_Input_Validator();
        $valid->events_entry( [ 1, 2, 3 ] );
        $this->assertFalse( $valid->has_errors() );
    }

    public function test_team_entry_rules(): void {
        $withdrawn = new Competition_Entry_Input_Validator();
        $withdrawn->withdrawn_team( 'event1-team2' );
        $this->assertContains( 'teamEvent-event1-team2', $withdrawn->get_error_fields() );
        $this->assertContains( 'higher_team_withdrawn', $withdrawn->get_error_messages() );

        $withdrawn_alias = new Competition_Entry_Input_Validator();
        $withdrawn_alias->team_withdrawn( 'event1-team3' );
        $this->assertContains( 'teamEvent-event1-team3', $withdrawn_alias->get_error_fields() );

        $missing = new Competition_Entry_Input_Validator();
        $missing->team_exists( null, 'event1-team99' );
        $this->assertContains( 'teamEvent-event1-team99', $missing->get_error_fields() );
        $this->assertContains( 'team_not_found', $missing->get_error_messages() );

        $found       = new Competition_Entry_Input_Validator();
        $team        = new stdClass();
        $team->id    = 10;
        $found->team_exists( $team, 'event1-team10' );
        $this->assertFalse( $found->has_errors() );

        $duplicate = new Competition_Entry_Input_Validator();
        $duplicate->team_duplicate( 'event1-team2' );
        $this->assertContains( 'teamEvent-event1-team2', $duplicate->get_error_fields() );
        $this->assertContains( 'team_is_already_registered_in_conflicting_divisions', $duplicate->get_error_messages() );
    }

    public function test_events_has_teams(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->events_has_teams( null, '9' );
        $this->assertContains( 'event-9', $validator->get_error_fields() );
        $this->assertContains( 'no_teams_selected_for_this_event', $validator->get_error_messages() );

        $valid = new Competition_Entry_Input_Validator();
        $valid->events_has_teams( 4, '9' );
        $this->assertFalse( $valid->has_errors() );
    }

    public function test_court_needs_pass_and_fail(): void {
        $court_data = [ 'courts' => 4, 'teams' => 2 ];

        $failing = new Competition_Entry_Input_Validator();
        $failing->court_needs( 1, $court_data, '0', '19:00:00' );
        $this->assertContains( 'numCourtsAvailable', $failing->get_error_fields() );

        $passing = new Competition_Entry_Input_Validator();
        $passing->court_needs( 2, $court_data, '0', '19:00:00' );
        $this->assertFalse( $passing->has_errors() );
    }

    public function test_court_needs_multi_division_and_multi_event_capacity_calculation(): void {
        // 3 teams on same day/time requiring 2 rubbers each (courts = 6, teams = 3)
        // court_needs = 6 / 3 = 2 courts per match.
        // ceil(3 / 2) = 2 concurrent home matches -> requires 2 * 2 = 4 courts.
        $court_data = [ 'courts' => 6, 'teams' => 3 ];

        $insufficient = new Competition_Entry_Input_Validator();
        $insufficient->court_needs( 3, $court_data, '2', '19:00:00' );
        $this->assertTrue( $insufficient->has_errors() );
        $this->assertContains( 'numCourtsAvailable', $insufficient->get_error_fields() );
        $this->assertSame( 'not_enough_courts', $insufficient->get_error_messages()[0] );
        $this->assertSame( '4', (string) $insufficient->get_error_context()[0]['courts_needed'] );
        $this->assertStringContainsString( 'You need 4 courts', \Racketmanager\Presentation\Presenters\Competition_Error_Presenter::message( 'not_enough_courts', $insufficient->get_error_context()[0] ) );

        $exact = new Competition_Entry_Input_Validator();
        $exact->court_needs( 4, $court_data, '2', '19:00:00' );
        $this->assertFalse( $exact->has_errors() );

        // 4 teams on same day/time requiring 2 rubbers each (courts = 8, teams = 4)
        // ceil(4 / 2) = 2 concurrent matches -> requires 2 * 2 = 4 courts.
        $court_data_4 = [ 'courts' => 8, 'teams' => 4 ];
        $sufficient_4 = new Competition_Entry_Input_Validator();
        $sufficient_4->court_needs( 4, $court_data_4, '3', '19:00:00' );
        $this->assertFalse( $sufficient_4->has_errors() );
    }

    public function test_num_courts_available(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->num_courts_available( null );
        $this->assertContains( 'you_must_specify_the_number_of_courts_available', $validator->get_error_messages() );

        $valid = new Competition_Entry_Input_Validator();
        $valid->num_courts_available( 3 );
        $this->assertFalse( $valid->has_errors() );
    }

    public function test_entry_acceptance(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->entry_acceptance( false );
        $this->assertContains( 'acceptance', $validator->get_error_fields() );
        $this->assertContains( 'you_must_agree_to_the_rules', $validator->get_error_messages() );

        $valid = new Competition_Entry_Input_Validator();
        $valid->entry_acceptance( true );
        $this->assertFalse( $valid->has_errors() );
        $this->assertSame( [], $valid->get_error_messages() );
    }

    public function test_match_overlap_boundaries(): void {
        $overlap = new Competition_Entry_Input_Validator();
        $overlap->match_overlap( '19:00:00', '20:00:00', '1-10' );
        $this->assertContains( 'matchtime-1-10', $overlap->get_error_fields() );
        $this->assertContains( 'match_overlap', $overlap->get_error_messages() );

        $clear = new Competition_Entry_Input_Validator();
        $clear->match_overlap( '14:00:00', '19:00:00', '1-10' );
        $this->assertFalse( $clear->has_errors() );

        $invalid = new Competition_Entry_Input_Validator();
        $invalid->match_overlap( 'not-a-time', '19:00:00', '1-10' );
        $this->assertContains( 'invalid_time', $invalid->get_error_messages() );
    }

    public function test_weekend_match_and_free_slots(): void {
        $weekend = new Competition_Entry_Input_Validator();
        $weekend->weekend_match( 'event1-team1' );
        $this->assertContains( 'matchday-event1-team1', $weekend->get_error_fields() );
        $this->assertContains( 'only_the_highest_numbered_team_s_can_play_at_the_weekend', $weekend->get_error_messages() );

        $no_slots = new Competition_Entry_Input_Validator();
        $no_slots->free_slots( '0' );
        $this->assertContains( 'event', $no_slots->get_error_fields() );
        $this->assertContains( 'weekend_games_not_allowed_when_free_weekday_slots', $no_slots->get_error_messages() );

        $slots = new Competition_Entry_Input_Validator();
        $slots->free_slots( '1.5' );
        $this->assertFalse( $slots->has_errors() );
    }

    public function test_match_day_and_time_selection(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->match_day( null, 'e1-t1' );
        $this->assertContains( 'matchday-e1-t1', $validator->get_error_fields() );
        $this->assertContains( 'match_day_not_selected', $validator->get_error_messages() );

        $monday = new Competition_Entry_Input_Validator();
        $monday->match_day( 0, 'e1-t1' );
        $this->assertFalse( $monday->has_errors() );

        $restricted = new Competition_Entry_Input_Validator();
        $restricted->match_day( 3, 'e1-t1', true, [ 1 => 'Tuesday' ] );
        $this->assertContains( 'match_day_not_valid_for_event', $restricted->get_error_messages() );

        $no_time = new Competition_Entry_Input_Validator();
        $no_time->match_time( null, 'e1-t1' );
        $this->assertContains( 'matchtime-e1-t1', $no_time->get_error_fields() );
        $this->assertContains( 'match_time_not_selected', $no_time->get_error_messages() );
    }

    public function test_season_set_null_and_valid(): void {
        $seasons = [ '2026' => (object) [ 'name' => '2026' ] ];

        $null_season = new Competition_Entry_Input_Validator();
        $null_season->season_set( null, $seasons );
        $this->assertSame( [ 'season' ], $null_season->get_error_fields() );
        $this->assertSame( [ 'season_is_required' ], $null_season->get_error_messages() );

        $null_list = new Competition_Entry_Input_Validator();
        $null_list->season_set( '2026', null );
        $this->assertSame( [ 'no_seasons_found' ], $null_list->get_error_messages() );

        $valid = new Competition_Entry_Input_Validator();
        $valid->season_set( '2026', $seasons );
        $this->assertFalse( $valid->has_errors() );
    }

    public function test_event_with_int_uses_find_by_id(): void {
        $event_repo = $this->createMock( Event_Repository_Interface::class );
        $event_repo->expects( $this->once() )->method( 'find_by_id' )->with( 10 )->willReturn( null );
        $event_repo->expects( $this->never() )->method( 'find_by_name' );

        $validator = new Competition_Entry_Input_Validator( event_repository: $event_repo );
        $validator->event( 10 );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'event' ], $validator->get_error_fields() );
        $this->assertSame( [ 'event_not_found' ], $validator->get_error_messages() );
        $this->assertSame( 404, $validator->get_status() );
    }

    public function test_event_with_object_does_not_consult_repository(): void {
        $event_repo = $this->createMock( Event_Repository_Interface::class );
        $event_repo->expects( $this->never() )->method( 'find_by_id' );
        $event_repo->expects( $this->never() )->method( 'find_by_name' );

        $validator = new Competition_Entry_Input_Validator( event_repository: $event_repo );
        $validator->event( (object) [ 'id' => 1 ] );

        $this->assertFalse( $validator->has_errors() );
    }

    public function test_team_with_empty_id_does_not_consult_repository(): void {
        $team_repo = $this->createMock( Team_Repository_Interface::class );
        $team_repo->expects( $this->never() )->method( 'find_by_id' );

        $validator = new Competition_Entry_Input_Validator( team_repository: $team_repo );
        $validator->team( null );

        $this->assertSame( [ 'team_id_not_found' ], $validator->get_error_messages() );
        $this->assertSame( 404, $validator->get_status() );
    }

    public function test_set_errors_keys_err_statuses_by_err_flds_index(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->telephone( '' );
        $validator->set_errors( 'clubId', 'club_not_found', 404 );
        $validator->set_errors( 'event', 'Invalid event', 400 );

        $this->assertSame( [ 'contactno', 'clubId', 'event' ], $validator->get_error_fields() );
        $this->assertSame( [ 'telephone_number_required', 'club_not_found', 'Invalid event' ], $validator->get_error_messages() );
        $this->assertSame( [ 1 => 404, 2 => 400 ], $validator->get_error_statuses() );
        $this->assertSame( 400, $validator->get_status() );
    }

    public function test_set_errors_initial_call_sets_status_at_index_zero(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->set_errors( 'contactno', 'player_not_found', 404 );

        $this->assertSame( [ 0 => 404 ], $validator->get_error_statuses() );
        $this->assertSame( 404, $validator->get_status() );
    }

    public function test_constructs_cleanly_without_dependencies(): void {
        $validator = new Competition_Entry_Input_Validator();

        $this->assertFalse( $validator->has_errors() );
        $this->assertSame( [], $validator->get_error_fields() );
        $this->assertSame( 400, $validator->get_status() );
        $this->assertNull( $validator->status );
    }

    public function test_competition_open_passes_when_open(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->competition_open( (object) [ 'is_open' => false ] );
        $this->assertContains( 'competition_not_open_for_entries', $validator->get_error_messages() );

        $open = new Competition_Entry_Input_Validator();
        $open->competition_open( (object) [ 'is_open' => true ] );
        $this->assertFalse( $open->has_errors() );
        $this->assertSame( [], $open->get_error_fields() );
    }

    public function test_missing_repositories_throw_logic_exception_when_lookup_needed(): void {
        $validator = new Competition_Entry_Input_Validator();

        $this->expectException( \LogicException::class );
        $validator->club( '10' );
    }

    public function test_missing_team_repository_throws_logic_exception(): void {
        $validator = new Competition_Entry_Input_Validator();

        $this->expectException( \LogicException::class );
        $validator->team( 10 );
    }

    public function test_missing_league_repository_throws_logic_exception(): void {
        $validator = new Competition_Entry_Input_Validator();

        $this->expectException( \LogicException::class );
        $validator->league( 10 );
    }

    public function test_missing_player_repository_throws_logic_exception_for_player_and_email(): void {
        $validator = new Competition_Entry_Input_Validator();

        $this->expectException( \LogicException::class );
        $validator->player( 10 );
    }

    public function test_missing_player_repository_throws_logic_exception_for_email(): void {
        $validator = new Competition_Entry_Input_Validator();

        $this->expectException( \LogicException::class );
        $validator->email( 'test@example.com' );
    }

    public function test_captain_validation_accepts_valid_numeric_captain_id_and_rejects_malformed(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->captain( 'John Doe', '0123456789', 'john@example.com', '10-101', 42 );
        $this->assertFalse( $validator->has_errors() );

        $validator_str_digit = new Competition_Entry_Input_Validator();
        $validator_str_digit->captain( 'John Doe', '0123456789', 'john@example.com', '10-101', '42' );
        $this->assertFalse( $validator_str_digit->has_errors() );

        $validator_empty_id = new Competition_Entry_Input_Validator();
        $validator_empty_id->captain( 'John Doe', '0123456789', 'john@example.com', '10-101', null );
        $this->assertTrue( $validator_empty_id->has_errors() );
        $this->assertContains( 'captainId-10-101', $validator_empty_id->get_error_fields() );

        $validator_malformed = new Competition_Entry_Input_Validator();
        $validator_malformed->captain( 'John Doe', '0123456789', 'john@example.com', '10-101', 'abc' );
        $this->assertTrue( $validator_malformed->has_errors() );
        $this->assertContains( 'captainId-10-101', $validator_malformed->get_error_fields() );
        $this->assertContains( 'captain_id_must_be_numeric', $validator_malformed->get_error_messages() );

        $validator_negative = new Competition_Entry_Input_Validator();
        $validator_negative->captain( 'John Doe', '0123456789', 'john@example.com', '10-101', -5 );
        $this->assertTrue( $validator_negative->has_errors() );
        $this->assertContains( 'captainId-10-101', $validator_negative->get_error_fields() );
        $this->assertContains( 'captain_id_must_be_numeric', $validator_negative->get_error_messages() );
    }

    public function test_last_status_wins_consistently_across_error_methods(): void {
        $validator = new Competition_Entry_Input_Validator();
        $validator->add_error( 'first', \Racketmanager\Application\Competition\Competition_Error::CLUB_NOT_FOUND, 404 );
        $this->assertSame( 404, $validator->get_status() );

        $validator->add_error( 'second', \Racketmanager\Application\Competition\Competition_Error::TEAM_NOT_FOUND, 422 );
        $this->assertSame( 422, $validator->get_status() );

        $validator->mark_error( 'General error', 400 );
        $this->assertSame( 400, $validator->get_status() );
        $this->assertSame( 'General error', $validator->get_message() );

        $validator->set_message( 'Custom message' );
        $this->assertSame( 'Custom message', $validator->get_message() );
    }

    public function test_import_exception_keeps_codes_and_context_and_passes_legacy_text_through(): void {
        $e = new \Racketmanager\Domain\Shared\Validation_Failed_Exception(
            [ 'a' => 'email_used_by', 'b' => 'Legacy text' ],
            null,
            400,
            null,
            [ 'a' => 'email_used_by' ],
            [],
            [ 'a' => [ 'name' => 'Sam' ] ]
        );
        $validator = new Competition_Entry_Input_Validator();
        $details   = $validator->import_exception( $e )->get_details();
        $this->assertSame( [ 'email_used_by', null ], $details->err_codes );
        $this->assertSame( [ 'name' => 'Sam' ], $details->err_context[0] );
        $this->assertSame( 'Legacy text', $details->err_msgs[1] );
        $this->assertSame(
            'Email address already used by Sam',
            \Racketmanager\Presentation\Presenters\Competition_Error_Presenter::message( 'email_used_by', $details->err_context[0] )
        );
    }
}
