<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Validators;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface;
use Racketmanager\Application\Tournament\Validators\Tournament_Entry_Input_Validator;
use Racketmanager\Domain\DTO\Player\Player_Hydration_DTO;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Tournament_Entry_Input_Validator_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Tournament_Entry_Input_Validator $validator;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $this->validator = new Tournament_Entry_Input_Validator();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function tournament( string $closing, bool $open, bool $closed, bool $started, bool $withdrawal = false ): stdClass {
        $tournament                = new stdClass();
        $tournament->date_closing  = $closing;
        $tournament->is_open       = $open;
        $tournament->is_closed     = $closed;
        $tournament->is_started    = $started;
        $tournament->is_withdrawal = $withdrawal;
        return $tournament;
    }

    public function test_logged_in_entry_fails_when_user_logged_out(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = false;

        $result = $this->validator->logged_in_entry();

        $this->assertTrue( $result->has_errors() );
        $this->assertContains( 'clubId', $result->get_error_fields() );
        $this->assertContains( 'You must be logged in to submit an entry', $result->get_error_messages() );
    }

    public function test_logged_in_entry_passes_when_user_logged_in(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;

        $result = $this->validator->logged_in_entry();

        $this->assertFalse( $result->has_errors() );
        $this->assertSame( [], $result->get_error_fields() );
    }

    public function test_club_membership_validation(): void {
        $this->validator->club_membership( null );
        $this->assertTrue( $this->validator->has_errors() );
        $this->assertContains( 'clubId', $this->validator->get_error_fields() );
        $this->assertContains( 'Select the club you are a member of', $this->validator->get_error_messages() );

        $empty_validator = new Tournament_Entry_Input_Validator();
        $empty_validator->club_membership( '' );
        $this->assertTrue( $empty_validator->has_errors() );
        $this->assertContains( 'clubId', $empty_validator->get_error_fields() );

        $fresh_validator = new Tournament_Entry_Input_Validator();
        $fresh_validator->club_membership( '10' );
        $this->assertFalse( $fresh_validator->has_errors() );
        $this->assertSame( [], $fresh_validator->get_error_fields() );
    }

    public function test_events_entry_empty_fails(): void {
        $result = $this->validator->events_entry( [] );

        $this->assertTrue( $result->has_errors() );
        $this->assertContains( 'event', $result->get_error_fields() );
        $this->assertContains( 'You must select a event to enter', $result->get_error_messages() );
    }

    public function test_events_entry_passes_with_valid_events(): void {
        $result = $this->validator->events_entry( [ 1, 2, 3 ] );

        $this->assertFalse( $result->has_errors() );
        $this->assertSame( [], $result->get_error_fields() );
    }

    public function test_events_entry_exceeds_max_entries(): void {
        $result = $this->validator->events_entry( [ 1, 2, 3 ], 2 );

        $this->assertTrue( $result->has_errors() );
        $this->assertContains( 'event', $result->get_error_fields() );
        $this->assertContains( 'You have entered too many events', $result->get_error_messages() );
    }

    public function test_events_entry_with_allowed_event_ids(): void {
        $allowed = [ 1, 2, 3 ];
        $e1      = (object) [ 'id' => 1 ];
        $e2      = (object) [ 'id' => 2 ];
        $result  = $this->validator->events_entry( [ 1 => $e1, 2 => $e2 ], null, $allowed );
        $this->assertFalse( $result->has_errors() );
        $this->assertSame( [ 1 => $e1, 2 => $e2 ], $this->validator->validated_events );

        $fresh          = new Tournament_Entry_Input_Validator();
        $result_invalid = $fresh->events_entry( [ 1 => $e1, 99 => (object) [] ], null, $allowed );
        $this->assertTrue( $result_invalid->has_errors() );
        $this->assertContains( 'event', $result_invalid->get_error_fields() );
        $this->assertContains( 'One or more selected events are not available for this season', $result_invalid->get_error_messages() );
        $this->assertSame( [ 1 => $e1 ], $fresh->validated_events );
    }

    public function test_events_entry_with_allowlist_ignores_forged_entry_id(): void {
        $forged = (object) [ 'id' => 1 ];
        $fresh  = new Tournament_Entry_Input_Validator();
        $result = $fresh->events_entry( [ 99 => $forged ], null, [ 1, 2, 3 ] );
        $this->assertTrue( $result->has_errors() );
        $this->assertSame( [], $fresh->validated_events );
    }

    public function test_entry_acceptance(): void {
        $result = $this->validator->entry_acceptance( false );
        $this->assertTrue( $result->has_errors() );
        $this->assertContains( 'acceptance', $result->get_error_fields() );
        $this->assertContains( 'You must agree to the rules', $result->get_error_messages() );

        $fresh = new Tournament_Entry_Input_Validator();
        $fresh->entry_acceptance( true );
        $this->assertFalse( $fresh->has_errors() );
        $this->assertSame( [], $fresh->get_error_messages() );
    }

    public function test_season_set_fails_when_season_is_empty(): void {
        $seasons = [ '2026' => (object) [ 'name' => '2026' ] ];

        $result_null = $this->validator->season_set( null, $seasons );
        $this->assertTrue( $result_null->has_errors() );
        $this->assertContains( 'season', $result_null->get_error_fields() );
        $this->assertContains( 'Season is required', $result_null->get_error_messages() );

        $fresh        = new Tournament_Entry_Input_Validator();
        $result_empty = $fresh->season_set( '', $seasons );
        $this->assertContains( 'season', $result_empty->get_error_fields() );
        $this->assertContains( 'Season is required', $result_empty->get_error_messages() );
    }

    public function test_season_set_fails_when_seasons_list_is_empty(): void {
        $result_empty_array = $this->validator->season_set( '2026', [] );
        $this->assertContains( 'No seasons found', $result_empty_array->get_error_messages() );

        $fresh       = new Tournament_Entry_Input_Validator();
        $result_null = $fresh->season_set( '2026', null );
        $this->assertContains( 'season', $result_null->get_error_fields() );
        $this->assertContains( 'No seasons found', $result_null->get_error_messages() );
    }

    public function test_season_set_fails_when_season_not_found_in_list(): void {
        $seasons = [ '2026' => (object) [ 'name' => '2026' ] ];

        $result = $this->validator->season_set( '2025', $seasons );

        $this->assertContains( 'season', $result->get_error_fields() );
        $this->assertContains( 'Season not found', $result->get_error_messages() );
    }

    public function test_season_set_passes_when_season_exists_in_list(): void {
        $seasons = [
            '2025' => (object) [ 'name' => '2025' ],
            '2026' => (object) [ 'name' => '2026' ],
        ];

        $result = $this->validator->season_set( '2026', $seasons );

        $this->assertFalse( $result->has_errors() );
        $this->assertSame( [], $result->get_error_fields() );
        $this->assertSame( [], $result->get_error_messages() );
    }

    public function test_tournament_open_fails_when_closing_date_empty(): void {
        $result = $this->validator->tournament_open( $this->tournament( '', true, false, false ) );

        $this->assertTrue( $result->has_errors() );
        $this->assertContains( 'tournament', $result->get_error_fields() );
        $this->assertContains( 'Tournament close date not set', $result->get_error_messages() );
    }

    public function test_tournament_open_fails_for_non_admin_when_not_open_and_not_started(): void {
        $GLOBALS['wp_stubs_current_user_can'] = false;

        $result = $this->validator->tournament_open( $this->tournament( '2026-10-31', false, false, false ) );

        $this->assertContains( 'tournament', $result->get_error_fields() );
        $this->assertContains( 'Tournament not open for entries', $result->get_error_messages() );
    }

    public function test_tournament_open_fails_for_non_admin_when_started_but_not_open(): void {
        $GLOBALS['wp_stubs_current_user_can'] = false;

        $result = $this->validator->tournament_open( $this->tournament( '2026-10-31', false, false, true ) );

        $this->assertContains( 'tournament', $result->get_error_fields() );
        $this->assertContains( 'Tournament not open for entries', $result->get_error_messages() );
    }

    public function test_tournament_open_passes_for_admin_when_started_and_not_open(): void {
        $GLOBALS['wp_stubs_current_user_can'] = true;

        $result = $this->validator->tournament_open( $this->tournament( '2026-10-31', false, false, true ) );

        $this->assertFalse( $result->has_errors() );
        $this->assertSame( [], $result->get_error_fields() );
        $this->assertSame( [], $result->get_error_messages() );
    }

    public function test_tournament_open_fails_for_admin_when_not_started_and_not_open(): void {
        $GLOBALS['wp_stubs_current_user_can'] = true;

        $result = $this->validator->tournament_open( $this->tournament( '2026-10-31', false, false, false ) );

        $this->assertContains( 'tournament', $result->get_error_fields() );
        $this->assertContains( 'Tournament not open for entries', $result->get_error_messages() );
    }

    public function test_tournament_open_passes_when_tournament_is_open(): void {
        $GLOBALS['wp_stubs_current_user_can'] = false;

        $result = $this->validator->tournament_open( $this->tournament( '2026-10-31', true, false, false ) );

        $this->assertFalse( $result->has_errors() );
        $this->assertSame( [], $result->get_error_messages() );
    }

    public function test_tournament_open_passes_when_tournament_is_closed(): void {
        $GLOBALS['wp_stubs_current_user_can'] = false;

        $result = $this->validator->tournament_open( $this->tournament( '2026-10-31', false, true, false ) );

        $this->assertFalse( $result->has_errors() );
        $this->assertSame( [], $result->get_error_messages() );
    }

    public function test_tournament_open_passes_when_tournament_is_in_withdrawal_period(): void {
        $GLOBALS['wp_stubs_current_user_can'] = false;

        $result = $this->validator->tournament_open( $this->tournament( '2026-10-31', false, false, false, true ) );

        $this->assertFalse( $result->has_errors() );
        $this->assertSame( [], $result->get_error_messages() );
    }

    public function test_partner_eligibility_rules(): void {
        $senior_event = (object) [
            'type'       => 'SD',
            'age_limit'  => 45,
            'age_offset' => 5,
        ];

        $partner_m_young = (object) [ 'gender' => 'M', 'year_of_birth' => 1985 ];
        $v1              = new Tournament_Entry_Input_Validator();
        $v1->partner_eligibility( $partner_m_young, $senior_event, 2026, 'partner-1' );
        $this->assertTrue( $v1->has_errors() );
        $this->assertContains( 'partner-1', $v1->get_error_fields() );
        $this->assertContains( 'Partner is too young', $v1->get_error_messages() );

        $partner_f_offset = (object) [ 'gender' => 'F', 'year_of_birth' => 1985 ];
        $v2               = new Tournament_Entry_Input_Validator();
        $v2->partner_eligibility( $partner_f_offset, $senior_event, 2026, 'partner-1' );
        $this->assertFalse( $v2->has_errors() );

        $women_event = (object) [ 'type' => 'WD', 'age_limit' => null, 'age_offset' => 0 ];
        $v3          = new Tournament_Entry_Input_Validator();
        $v3->partner_eligibility( $partner_m_young, $women_event, 2026, 'partner-1' );
        $this->assertContains( 'Partner is not eligible for this event', $v3->get_error_messages() );

        $partner_unknown_gender = (object) [ 'gender' => '', 'year_of_birth' => 1985 ];
        $v_unknown              = new Tournament_Entry_Input_Validator();
        $v_unknown->partner_eligibility( $partner_unknown_gender, $senior_event, 2026, 'partner-1' );
        $this->assertContains( 'Partner is not eligible for this event', $v_unknown->get_error_messages() );

        $partner_no_age = (object) [ 'gender' => 'M', 'year_of_birth' => 0 ];
        $v4             = new Tournament_Entry_Input_Validator();
        $v4->partner_eligibility( $partner_no_age, $senior_event, 2026, 'partner-1' );
        $this->assertContains( 'Partner has no age specified', $v4->get_error_messages() );

        $junior_event = (object) [ 'type' => 'BD', 'age_limit' => 18, 'age_offset' => 0 ];
        $partner_old  = (object) [ 'gender' => 'M', 'year_of_birth' => 2000 ];
        $v5           = new Tournament_Entry_Input_Validator();
        $v5->partner_eligibility( $partner_old, $junior_event, 2026, 'partner-1' );
        $this->assertContains( 'Partner is too old', $v5->get_error_messages() );

        $res_no_year = Tournament_Entry_Input_Validator::check_player_event_eligibility( $partner_f_offset, $senior_event, 0 );
        $this->assertFalse( $res_no_year['eligible'] );
        $this->assertSame( 'missing_tournament_year', $res_no_year['reason'] );
    }

    #[DataProvider( 'junior_age_boundary_provider' )]
    public function test_junior_age_boundary( int $birth_year, int $tournament_end_year, int $age_limit, bool $expected_eligible, string $expected_reason ): void {
        $event  = (object) [ 'type' => 'BS', 'age_limit' => $age_limit, 'age_offset' => 0 ];
        $player = (object) [ 'gender' => 'M', 'year_of_birth' => $birth_year ];

        $result = Tournament_Entry_Input_Validator::check_player_event_eligibility( $player, $event, $tournament_end_year );
        $this->assertSame( $expected_eligible, $result['eligible'] );
        $this->assertSame( $expected_reason, $result['reason'] );

        $validator = new Tournament_Entry_Input_Validator();
        $validator->partner_eligibility( $player, $event, $tournament_end_year, 'partner-test' );
        if ( $expected_eligible ) {
            $this->assertFalse( $validator->has_errors() );
        } else {
            $this->assertContains( 'Partner is too old', $validator->get_error_messages() );
        }
    }

    public static function junior_age_boundary_provider(): array {
        return [
            'U18 age 17 eligible'  => [ 2009, 2026, 18, true, '' ],
            'U18 age 18 eligible'  => [ 2008, 2026, 18, true, '' ],
            'U18 age 19 too old'   => [ 2007, 2026, 18, false, 'too_old' ],
        ];
    }

    #[DataProvider( 'senior_age_boundary_provider' )]
    public function test_senior_age_boundary( string $gender, int $birth_year, int $age_limit, int $age_offset, bool $expected_eligible, string $expected_reason ): void {
        $event  = (object) [ 'type' => 'SD', 'age_limit' => $age_limit, 'age_offset' => $age_offset ];
        $player = (object) [ 'gender' => $gender, 'year_of_birth' => $birth_year ];

        $result = Tournament_Entry_Input_Validator::check_player_event_eligibility( $player, $event, 2026 );
        $this->assertSame( $expected_eligible, $result['eligible'] );
        $this->assertSame( $expected_reason, $result['reason'] );

        $validator = new Tournament_Entry_Input_Validator();
        $validator->partner_eligibility( $player, $event, 2026, 'partner-test' );
        if ( $expected_eligible ) {
            $this->assertFalse( $validator->has_errors() );
        } else {
            $this->assertContains( 'Partner is too young', $validator->get_error_messages() );
        }
    }

    public static function senior_age_boundary_provider(): array {
        return [
            'Male 45+ age 44 too young'              => [ 'M', 1982, 45, 0, false, 'too_young' ],
            'Male 45+ age 45 eligible'               => [ 'M', 1981, 45, 0, true, '' ],
            'Male 45+ age 46 eligible'               => [ 'M', 1980, 45, 0, true, '' ],
            'Female 45+ offset 5 age 39 too young'   => [ 'F', 1987, 45, 5, false, 'too_young' ],
            'Female 45+ offset 5 age 40 eligible'    => [ 'F', 1986, 45, 5, true, '' ],
            'Female 45+ offset 5 age 41 eligible'    => [ 'F', 1985, 45, 5, true, '' ],
            'Male 45+ offset 5 age 44 too young'     => [ 'M', 1982, 45, 5, false, 'too_young' ],
            'Male 45+ offset 5 age 45 eligible'      => [ 'M', 1981, 45, 5, true, '' ],
        ];
    }

    #[DataProvider( 'missing_birth_year_or_end_year_provider' )]
    public function test_missing_birth_year_and_tournament_year( ?int $birth_year, int $tournament_end_year, mixed $age_limit, bool $expected_eligible, string $expected_reason ): void {
        $event  = (object) [ 'type' => 'MS', 'age_limit' => $age_limit, 'age_offset' => 0 ];
        $player = (object) [ 'gender' => 'M', 'year_of_birth' => $birth_year ];

        $result = Tournament_Entry_Input_Validator::check_player_event_eligibility( $player, $event, $tournament_end_year );

        $this->assertSame( $expected_eligible, $result['eligible'] );
        $this->assertSame( $expected_reason, $result['reason'] );
    }

    public static function missing_birth_year_or_end_year_provider(): array {
        return [
            'birth year 0 restricted'         => [ 0, 2026, 45, false, 'no_age_specified' ],
            'birth year null restricted'      => [ null, 2026, 18, false, 'no_age_specified' ],
            'birth year 0 open null limit'    => [ 0, 2026, null, true, '' ],
            'birth year 0 open string limit'  => [ 0, 2026, 'open', true, '' ],
            'zero end year restricted'        => [ 1980, 0, 45, false, 'missing_tournament_year' ],
            'negative end year restricted'    => [ 1980, -1, 45, false, 'missing_tournament_year' ],
            'zero end year open'              => [ 1980, 0, 'open', true, '' ],
        ];
    }

    public function test_event_missing_id_is_404(): void {
        $this->validator->event();

        $this->assertTrue( $this->validator->has_errors() );
        $this->assertSame( [ 'event' ], $this->validator->get_error_fields() );
        $this->assertSame( 404, $this->validator->get_status() );
    }

    public function test_get_details_defaults_status_to_400(): void {
        $this->validator->club_membership( null );

        $details = $this->validator->get_details();

        $this->assertTrue( $details->error );
        $this->assertSame( 400, $details->status );
        $this->assertSame( [ 'clubId' ], $details->err_flds );
        $this->assertSame( [ 'Select the club you are a member of' ], $details->err_msgs );
    }

    public function test_missing_player_repository_throws_logic_exception_for_player_lookup(): void {
        $validator = new Tournament_Entry_Input_Validator();

        $this->expectException( LogicException::class );
        $validator->player( 10 );
    }

    public function test_missing_player_repository_throws_logic_exception_for_email_lookup(): void {
        $validator = new Tournament_Entry_Input_Validator();

        $this->expectException( LogicException::class );
        $validator->email( 'test@example.com' );
    }

    public function test_missing_player_repository_throws_logic_exception_for_btm_lookup(): void {
        $validator = new Tournament_Entry_Input_Validator();

        $this->expectException( LogicException::class );
        $validator->btm( 12345 );
    }

    public function test_last_status_wins_consistently_and_message_mutator(): void {
        $validator = new Tournament_Entry_Input_Validator();
        $validator->add_error( 'first', 'First error', 404 );
        $this->assertSame( 404, $validator->get_status() );

        $validator->add_error( 'second', 'Second error', 422 );
        $this->assertSame( 422, $validator->get_status() );

        $validator->mark_error( 'Marked error', 400 );
        $this->assertSame( 400, $validator->get_status() );
        $this->assertSame( 'Marked error', $validator->get_message() );

        $validator->set_message( 'Custom message' );
        $this->assertSame( 'Custom message', $validator->get_message() );
    }

    public function test_get_validated_events_returns_validated_events(): void {
        $validator = new Tournament_Entry_Input_Validator();
        $events = [ 1 => [ 'event_id' => 1 ], 2 => [ 'event_id' => 2 ] ];
        $validator->events_entry( $events, null, [ 1, 2 ] );

        $this->assertSame( $events, $validator->get_validated_events() );
    }

    public function test_telephone_validation(): void {
        $validator = new Tournament_Entry_Input_Validator();

        // Valid phone passes without error and returns fluent self
        $result = $validator->telephone( '01234567890' );
        $this->assertSame( $validator, $result );
        $this->assertFalse( $validator->has_errors() );
        $this->assertSame( [], $validator->get_error_fields() );

        // Empty phone adds error to default field 'contactno'
        $v1 = new Tournament_Entry_Input_Validator();
        $v1->telephone( '' );
        $this->assertTrue( $v1->has_errors() );
        $this->assertSame( [ 'contactno' ], $v1->get_error_fields() );
        $this->assertSame( [ 'Telephone number required' ], $v1->get_error_messages() );

        // Null phone adds error to default field 'contactno'
        $v_null = new Tournament_Entry_Input_Validator();
        $v_null->telephone( null );
        $this->assertTrue( $v_null->has_errors() );
        $this->assertSame( [ 'contactno' ], $v_null->get_error_fields() );

        // Empty phone with $field_ref adds error to 'contactno-{$field_ref}'
        $v2 = new Tournament_Entry_Input_Validator();
        $v2->telephone( '', 'partner' );
        $this->assertTrue( $v2->has_errors() );
        $this->assertSame( [ 'contactno-partner' ], $v2->get_error_fields() );
        $this->assertSame( [ 'Telephone number required' ], $v2->get_error_messages() );

        // Empty phone with $field_ref and $field_ref_override = true overrides error field directly
        $v3 = new Tournament_Entry_Input_Validator();
        $v3->telephone( '', 'emergency', true );
        $this->assertTrue( $v3->has_errors() );
        $this->assertSame( [ 'emergency' ], $v3->get_error_fields() );
        $this->assertSame( [ 'Telephone number required' ], $v3->get_error_messages() );
    }

    public function test_set_errors_and_error_statuses(): void {
        $validator = new Tournament_Entry_Input_Validator();

        $this->assertFalse( $validator->has_errors() );
        $this->assertSame( [], $validator->get_error_statuses() );

        $validator->set_errors( 'field1', 'First error message', 400 );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'field1' ], $validator->get_error_fields() );
        $this->assertSame( [ 'First error message' ], $validator->get_error_messages() );
        $this->assertSame( [ 0 => 400 ], $validator->get_error_statuses() );
        $this->assertSame( 400, $validator->get_status() );

        $validator->set_errors( 'field2', 'Second error message', 422 );
        $this->assertSame( [ 'field1', 'field2' ], $validator->get_error_fields() );
        $this->assertSame( [ 'First error message', 'Second error message' ], $validator->get_error_messages() );
        $this->assertSame( [ 0 => 400, 1 => 422 ], $validator->get_error_statuses() );
        $this->assertSame( 422, $validator->get_status() );

        $validator_with_statusless_error = new Tournament_Entry_Input_Validator();
        $validator_with_statusless_error->add_error( 'existing', 'Existing error' );
        $validator_with_statusless_error->set_errors( 'field', 'Indexed error', 422 );
        $this->assertSame( [ 'existing', 'field' ], $validator_with_statusless_error->get_error_fields() );
        $this->assertSame( [ 'Existing error', 'Indexed error' ], $validator_with_statusless_error->get_error_messages() );
        $this->assertSame( [ 1 => 422 ], $validator_with_statusless_error->get_error_statuses() );
    }

    public function test_import_errors_with_non_empty_arrays(): void {
        $validator = new Tournament_Entry_Input_Validator();

        $fields   = [ 'name', 'email' ];
        $messages = [ 'Name is required', 'Email is invalid' ];

        $result = $validator->import_errors( $fields, $messages, 422 );
        $this->assertSame( $validator, $result );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( $fields, $validator->get_error_fields() );
        $this->assertSame( $messages, $validator->get_error_messages() );
        $this->assertSame( [ 0 => 422, 1 => 422 ], $validator->get_error_statuses() );
        $this->assertSame( 422, $validator->get_status() );

        $validator_with_statusless_error = new Tournament_Entry_Input_Validator();
        $validator_with_statusless_error->add_error( 'existing', 'Existing error' );
        $result = $validator_with_statusless_error->import_errors( [ 'x', 'y' ], [ 'm1', 'm2' ], 409 );
        $this->assertSame( $validator_with_statusless_error, $result );
        $this->assertSame( [ 'existing', 'x', 'y' ], $validator_with_statusless_error->get_error_fields() );
        $this->assertSame( [ 'Existing error', 'm1', 'm2' ], $validator_with_statusless_error->get_error_messages() );
        $this->assertSame( [ 1 => 409, 2 => 409 ], $validator_with_statusless_error->get_error_statuses() );
        $this->assertSame( 409, $validator_with_statusless_error->get_status() );
    }

    public function test_import_errors_with_empty_arrays_falls_back_to_mark_error(): void {
        $validator = new Tournament_Entry_Input_Validator();

        $result = $validator->import_errors( [], [], 500 );
        $this->assertSame( $validator, $result );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [], $validator->get_error_fields() );
        $this->assertSame( [], $validator->get_error_messages() );
        $this->assertSame( [], $validator->get_error_statuses() );
        $this->assertSame( 500, $validator->get_status() );
        $this->assertNull( $validator->get_message() );
    }

    public function test_get_first_error_message(): void {
        $validator = new Tournament_Entry_Input_Validator();
        $this->assertNull( $validator->get_first_error_message() );

        $validator->add_error( 'first', 'First error' );
        $this->assertSame( 'First error', $validator->get_first_error_message() );

        $validator->add_error( 'second', 'Second error' );
        $this->assertSame( 'First error', $validator->get_first_error_message() );
    }

    public function test_email_validation_with_repository(): void {
        // Empty email when required adds error to default field 'contactemail' and short-circuits repo
        $repo_mock = $this->createMock( Player_Repository_Interface::class );
        $repo_mock->expects( $this->never() )->method( 'find' );
        $v_empty_req = new Tournament_Entry_Input_Validator( player_repository: $repo_mock );
        $res = $v_empty_req->email( '', null, true );
        $this->assertSame( $v_empty_req, $res );
        $this->assertTrue( $v_empty_req->has_errors() );
        $this->assertSame( [ 'contactemail' ], $v_empty_req->get_error_fields() );
        $this->assertSame( [ 'Email address is required' ], $v_empty_req->get_error_messages() );

        // Null email when required adds error
        $v_null_req = new Tournament_Entry_Input_Validator( player_repository: $repo_mock );
        $v_null_req->email( null, null, true );
        $this->assertTrue( $v_null_req->has_errors() );
        $this->assertSame( [ 'contactemail' ], $v_null_req->get_error_fields() );
        $this->assertSame( [ 'Email address is required' ], $v_null_req->get_error_messages() );

        // Empty/null email with suffix when required
        $v_empty_suffix = new Tournament_Entry_Input_Validator( player_repository: $repo_mock );
        $v_empty_suffix->email( '', null, true, 'partner' );
        $this->assertSame( [ 'contactemail-partner' ], $v_empty_suffix->get_error_fields() );

        // Empty/null email with field override when required
        $v_empty_override = new Tournament_Entry_Input_Validator( player_repository: $repo_mock );
        $v_empty_override->email( '', null, true, 'custom_email_field', true );
        $this->assertSame( [ 'custom_email_field' ], $v_empty_override->get_error_fields() );

        // Empty email when optional ($email_required = false) does not add error
        $v_empty_opt = new Tournament_Entry_Input_Validator( player_repository: $repo_mock );
        $res_opt = $v_empty_opt->email( '', null, false );
        $this->assertSame( $v_empty_opt, $res_opt );
        $this->assertFalse( $v_empty_opt->has_errors() );
        $this->assertSame( [], $v_empty_opt->get_error_fields() );

        // Repository lookup returns null (email not used by anyone)
        $repo = $this->createMock( Player_Repository_Interface::class );
        $repo->expects( $this->once() )
            ->method( 'find' )
            ->with( 'available@example.com', 'email' )
            ->willReturn( null );

        $v_avail = new Tournament_Entry_Input_Validator( player_repository: $repo );
        $res_avail = $v_avail->email( 'available@example.com', 10 );
        $this->assertSame( $v_avail, $res_avail );
        $this->assertFalse( $v_avail->has_errors() );

        // Repository lookup returns existing player with same player ID -> valid
        $repo_same = $this->createMock( Player_Repository_Interface::class );
        $existing_player = new Player( new Player_Hydration_DTO( id: 10, display_name: 'John Doe' ) );
        $repo_same->expects( $this->once() )
            ->method( 'find' )
            ->with( 'taken@example.com', 'email' )
            ->willReturn( $existing_player );

        $v_same = new Tournament_Entry_Input_Validator( player_repository: $repo_same );
        $v_same->email( 'taken@example.com', 10 );
        $this->assertFalse( $v_same->has_errors() );

        // Repository lookup returns existing player with different player ID -> error with display name
        $repo_diff = $this->createMock( Player_Repository_Interface::class );
        $repo_diff->expects( $this->once() )
            ->method( 'find' )
            ->with( 'taken@example.com', 'email' )
            ->willReturn( $existing_player );

        $v_diff = new Tournament_Entry_Input_Validator( player_repository: $repo_diff );
        $v_diff->email( 'taken@example.com', 20 );
        $this->assertTrue( $v_diff->has_errors() );
        $this->assertSame( [ 'contactemail' ], $v_diff->get_error_fields() );
        $this->assertSame( [ 'Email address already used by John Doe' ], $v_diff->get_error_messages() );

        // Repository lookup returns existing player with different player ID with suffix and field override
        $repo_diff_suffix = $this->createMock( Player_Repository_Interface::class );
        $repo_diff_suffix->expects( $this->once() )
            ->method( 'find' )
            ->with( 'partner@example.com', 'email' )
            ->willReturn( $existing_player );

        $v_diff_suffix = new Tournament_Entry_Input_Validator( player_repository: $repo_diff_suffix );
        $v_diff_suffix->email( 'partner@example.com', null, true, 'partner' );
        $this->assertSame( [ 'contactemail-partner' ], $v_diff_suffix->get_error_fields() );
        $this->assertSame( [ 'Email address already used by John Doe' ], $v_diff_suffix->get_error_messages() );

        // Repository lookup with fallback to get_fullname() if display_name is null
        $repo_diff_fullname = $this->createMock( Player_Repository_Interface::class );
        $player_stub = new class() extends Player {
            public function __construct() {
                parent::__construct( new Player_Hydration_DTO( id: 30 ) );
            }
            public function get_fullname(): string {
                return 'Alice Smith';
            }
        };
        $repo_diff_fullname->expects( $this->once() )
            ->method( 'find' )
            ->with( 'alice@example.com', 'email' )
            ->willReturn( $player_stub );

        $v_diff_fullname = new Tournament_Entry_Input_Validator( player_repository: $repo_diff_fullname );
        $v_diff_fullname->email( 'alice@example.com', 40 );
        $this->assertTrue( $v_diff_fullname->has_errors() );
        $this->assertSame( [ 'Email address already used by Alice Smith' ], $v_diff_fullname->get_error_messages() );
    }

    public function test_btm_validation_with_roster_policy_and_repository(): void {
        // Policy requiring LTA number: null/empty btm adds error and short-circuits repository
        $policy_required = $this->createStub( Player_Roster_Policy_Interface::class );
        $policy_required->method( 'is_lta_number_required' )->willReturn( true );

        $repo_mock = $this->createMock( Player_Repository_Interface::class );
        $repo_mock->expects( $this->never() )->method( 'find' );

        $v_req = new Tournament_Entry_Input_Validator( player_repository: $repo_mock, roster_policy: $policy_required );
        $res = $v_req->btm( null );
        $this->assertSame( $v_req, $res );
        $this->assertTrue( $v_req->has_errors() );
        $this->assertSame( [ 'btm' ], $v_req->get_error_fields() );
        $this->assertSame( [ 'LTA Tennis Number is required' ], $v_req->get_error_messages() );

        $v_req_zero = new Tournament_Entry_Input_Validator( player_repository: $repo_mock, roster_policy: $policy_required );
        $v_req_zero->btm( 0 );
        $this->assertTrue( $v_req_zero->has_errors() );
        $this->assertSame( [ 'btm' ], $v_req_zero->get_error_fields() );
        $this->assertSame( [ 'LTA Tennis Number is required' ], $v_req_zero->get_error_messages() );

        // Policy NOT requiring LTA number: null/empty btm passes without error and short-circuits repository
        $policy_optional = $this->createStub( Player_Roster_Policy_Interface::class );
        $policy_optional->method( 'is_lta_number_required' )->willReturn( false );

        $v_opt = new Tournament_Entry_Input_Validator( player_repository: $repo_mock, roster_policy: $policy_optional );
        $res_opt = $v_opt->btm( null );
        $this->assertSame( $v_opt, $res_opt );
        $this->assertFalse( $v_opt->has_errors() );
        $this->assertSame( [], $v_opt->get_error_fields() );

        // Null roster policy defaults to not required: empty btm passes
        $v_no_policy = new Tournament_Entry_Input_Validator( player_repository: $repo_mock, roster_policy: null );
        $v_no_policy->btm( null );
        $this->assertFalse( $v_no_policy->has_errors() );

        // Repository lookup returns null (BTM not taken by anyone) -> passes
        $repo = $this->createMock( Player_Repository_Interface::class );
        $repo->expects( $this->once() )
            ->method( 'find' )
            ->with( 12345678, 'btm' )
            ->willReturn( null );

        $v_avail = new Tournament_Entry_Input_Validator( player_repository: $repo );
        $res_avail = $v_avail->btm( 12345678, 10 );
        $this->assertSame( $v_avail, $res_avail );
        $this->assertFalse( $v_avail->has_errors() );

        // Repository lookup returns player with same player ID -> valid
        $repo_same = $this->createMock( Player_Repository_Interface::class );
        $existing_player = new Player( new Player_Hydration_DTO( id: 10, display_name: 'Jane Doe' ) );
        $repo_same->expects( $this->once() )
            ->method( 'find' )
            ->with( 12345678, 'btm' )
            ->willReturn( $existing_player );

        $v_same = new Tournament_Entry_Input_Validator( player_repository: $repo_same );
        $v_same->btm( 12345678, 10 );
        $this->assertFalse( $v_same->has_errors() );

        // Repository lookup returns player with different player ID -> error with display name
        $repo_diff = $this->createMock( Player_Repository_Interface::class );
        $repo_diff->expects( $this->once() )
            ->method( 'find' )
            ->with( 12345678, 'btm' )
            ->willReturn( $existing_player );

        $v_diff = new Tournament_Entry_Input_Validator( player_repository: $repo_diff );
        $v_diff->btm( 12345678, 20 );
        $this->assertTrue( $v_diff->has_errors() );
        $this->assertSame( [ 'btm' ], $v_diff->get_error_fields() );
        $this->assertSame( [ 'LTA Tennis Number already used by Jane Doe' ], $v_diff->get_error_messages() );

        // Repository lookup with fallback to get_fullname() if display_name is null
        $repo_diff_fullname = $this->createMock( Player_Repository_Interface::class );
        $player_stub_btm = new class() extends Player {
            public function __construct() {
                parent::__construct( new Player_Hydration_DTO( id: 30 ) );
            }
            public function get_fullname(): string {
                return 'Bob Brown';
            }
        };
        $repo_diff_fullname->expects( $this->once() )
            ->method( 'find' )
            ->with( 87654321, 'btm' )
            ->willReturn( $player_stub_btm );

        $v_diff_fullname = new Tournament_Entry_Input_Validator( player_repository: $repo_diff_fullname );
        $v_diff_fullname->btm( 87654321, 50 );
        $this->assertTrue( $v_diff_fullname->has_errors() );
        $this->assertSame( [ 'LTA Tennis Number already used by Bob Brown' ], $v_diff_fullname->get_error_messages() );
    }

    public function test_player_validation_with_repository(): void {
        // Null or empty (0) player ID adds 404 error and short-circuits repository
        $repo_mock = $this->createMock( Player_Repository_Interface::class );
        $repo_mock->expects( $this->never() )->method( 'find' );

        $v_null = new Tournament_Entry_Input_Validator( player_repository: $repo_mock );
        $res = $v_null->player( null );
        $this->assertSame( $v_null, $res );
        $this->assertTrue( $v_null->has_errors() );
        $this->assertSame( [ 'contactno' ], $v_null->get_error_fields() );
        $this->assertSame( [ 'Player id required' ], $v_null->get_error_messages() );
        $this->assertSame( 404, $v_null->get_status() );

        $v_zero = new Tournament_Entry_Input_Validator( player_repository: $repo_mock );
        $v_zero->player( 0 );
        $this->assertTrue( $v_zero->has_errors() );
        $this->assertSame( [ 'contactno' ], $v_zero->get_error_fields() );
        $this->assertSame( [ 'Player id required' ], $v_zero->get_error_messages() );
        $this->assertSame( 404, $v_zero->get_status() );

        // Non-existent player ID in repository adds 404 error
        $repo_not_found = $this->createMock( Player_Repository_Interface::class );
        $repo_not_found->expects( $this->once() )
            ->method( 'find' )
            ->with( 999 )
            ->willReturn( null );

        $v_not_found = new Tournament_Entry_Input_Validator( player_repository: $repo_not_found );
        $res_nf = $v_not_found->player( 999 );
        $this->assertSame( $v_not_found, $res_nf );
        $this->assertTrue( $v_not_found->has_errors() );
        $this->assertSame( [ 'contactno' ], $v_not_found->get_error_fields() );
        $this->assertSame( [ 'Player not found' ], $v_not_found->get_error_messages() );
        $this->assertSame( 404, $v_not_found->get_status() );

        // Existing player ID resolved via repository passes without error
        $existing_player = new Player( new Player_Hydration_DTO( id: 123, display_name: 'Existing Player' ) );
        $repo_found = $this->createMock( Player_Repository_Interface::class );
        $repo_found->expects( $this->once() )
            ->method( 'find' )
            ->with( 123 )
            ->willReturn( $existing_player );

        $v_found = new Tournament_Entry_Input_Validator( player_repository: $repo_found );
        $res_found = $v_found->player( 123 );
        $this->assertSame( $v_found, $res_found );
        $this->assertFalse( $v_found->has_errors() );
        $this->assertSame( [], $v_found->get_error_fields() );
        $this->assertNull( $v_found->status );
        $this->assertSame( 400, $v_found->get_status() );
    }
}
