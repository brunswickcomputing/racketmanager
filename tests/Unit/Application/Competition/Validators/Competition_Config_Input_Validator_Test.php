<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Validators;

use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Validators\Competition_Config_Input_Validator;
use Racketmanager\Domain\Competition\Competition;

#[AllowMockObjectsWithoutExpectations]
final class Competition_Config_Input_Validator_Test extends TestCase {

    private Competition_Config_Input_Validator $validator;

    protected function setUp(): void {
        parent::setUp();
        $this->validator = new Competition_Config_Input_Validator();
    }

    public function test_name_validation(): void {
        $this->validator->name( 'Premier Division' );
        $this->assertFalse( $this->validator->has_errors() );

        $this->validator->name( '' );
        $this->assertTrue( $this->validator->has_errors() );
        $this->assertContains( 'name', $this->validator->get_error_fields() );
        $this->assertContains( 'name_must_be_specified', $this->validator->get_error_messages() );
    }

    public function test_sport_validation(): void {
        $this->validator->sport( 'tennis' );
        $this->assertFalse( $this->validator->has_errors() );

        $this->validator->sport( null );
        $this->assertTrue( $this->validator->has_errors() );
        $this->assertContains( 'sport', $this->validator->get_error_fields() );
        $this->assertContains( 'sport_must_be_specified', $this->validator->get_error_messages() );
    }

    public function test_competition_type_validation(): void {
        $this->validator->competition_type( 'league' );
        $this->assertFalse( $this->validator->has_errors() );

        $v1 = new Competition_Config_Input_Validator();
        $v1->competition_type( '' );
        $this->assertTrue( $v1->has_errors() );
        $this->assertContains( 'type', $v1->get_error_fields() );
        $this->assertContains( 'competition_type_not_specified', $v1->get_error_messages() );

        $v2 = new Competition_Config_Input_Validator();
        $v2->competition_type( 'invalid_type' );
        $this->assertTrue( $v2->has_errors() );
        $this->assertContains( 'type', $v2->get_error_fields() );
        $this->assertContains( 'competition_type_not_valid', $v2->get_error_messages() );
    }

    public function test_entry_type_and_grade_validation(): void {
        $this->validator->entry_type( null );
        $this->validator->grade( '' );
        $this->assertTrue( $this->validator->has_errors() );
        $this->assertContains( 'entry_type', $this->validator->get_error_fields() );
        $this->assertContains( 'grade', $this->validator->get_error_fields() );
    }

    public function test_age_group_validation(): void {
        $this->validator->age_group( 'open' );
        $this->assertFalse( $this->validator->has_errors() );

        $v1 = new Competition_Config_Input_Validator();
        $v1->age_group( '' );
        $this->assertTrue( $v1->has_errors() );
        $this->assertContains( 'age_group_not_specified', $v1->get_error_messages() );

        $v2 = new Competition_Config_Input_Validator();
        $v2->age_group( 'unknown_group' );
        $this->assertTrue( $v2->has_errors() );
        $this->assertContains( 'age_group_not_valid', $v2->get_error_messages() );
    }

    public function test_league_team_and_promotion_validation(): void {
        $this->validator->max_teams( 8 );
        $this->validator->teams_per_club( 2 );
        $this->validator->teams_prom_relg( 2, 2 );
        $this->validator->lowest_promotion( 1 );
        $this->assertFalse( $this->validator->has_errors() );

        $v = new Competition_Config_Input_Validator();
        $v->max_teams( 0 );
        $v->teams_per_club( null );
        $v->teams_prom_relg( 3, 2 );
        $v->lowest_promotion( null );
        $this->assertTrue( $v->has_errors() );
        $this->assertContains( 'number_of_promoted_relegated_teams_must_be_at_most_number_of', $v->get_error_messages() );
    }

    public function test_scoring_sets_and_rubbers_validation(): void {
        $this->validator->scoring( 'standard' );
        $this->validator->num_sets( 3 );
        $this->validator->num_rubbers( 4 );
        $this->assertFalse( $this->validator->has_errors() );

        $v = new Competition_Config_Input_Validator();
        $v->scoring( null );
        $v->num_sets( null );
        $v->num_rubbers( null );
        $this->assertTrue( $v->has_errors() );
        $this->assertContains( 'scoring', $v->get_error_fields() );
        $this->assertContains( 'num_sets', $v->get_error_fields() );
        $this->assertContains( 'num_rubbers', $v->get_error_fields() );
    }

    public function test_match_tie_break_scoring_is_accepted_by_competition_settings_validator(): void {
        $this->validator->scoring( 'MTB' );

        $this->assertFalse( $this->validator->has_errors() );
    }

    public function test_match_date_and_fixture_options_validation(): void {
        $this->validator->match_date_option( true );
        $this->validator->fixture_type( false );
        $this->validator->round_length( 7 );
        $this->validator->fixture_gap( 2 );
        $this->validator->filler_weeks( 1 );
        $this->assertFalse( $this->validator->has_errors() );

        $v = new Competition_Config_Input_Validator();
        $v->match_date_option( null );
        $v->fixture_type( null );
        $v->round_length( null );
        $v->fixture_gap( null );
        $v->filler_weeks( null );
        $this->assertTrue( $v->has_errors() );
        $this->assertContains( 'fixed_match_dates', $v->get_error_fields() );
        $this->assertContains( 'home_away', $v->get_error_fields() );
        $this->assertContains( 'round_length', $v->get_error_fields() );
        $this->assertContains( 'home_away_diff', $v->get_error_fields() );
        $this->assertContains( 'filler_weeks', $v->get_error_fields() );
    }

    public function test_default_match_start_time_validation(): void {
        $this->validator->default_match_start_time( [ 'hour' => '18', 'minutes' => '30' ] );
        $this->assertFalse( $this->validator->has_errors() );

        $v1 = new Competition_Config_Input_Validator();
        $v1->default_match_start_time( null );
        $this->assertContains( 'default_match_start_time_must_be_set', $v1->get_error_messages() );

        $v2 = new Competition_Config_Input_Validator();
        $v2->default_match_start_time( [ 'minutes' => '30' ] );
        $this->assertContains( 'default_match_start_time_hour_not_set', $v2->get_error_messages() );

        $v3 = new Competition_Config_Input_Validator();
        $v3->default_match_start_time( [ 'hour' => '18' ] );
        $this->assertContains( 'default_match_start_time_minutes_not_set', $v3->get_error_messages() );
    }

    public function test_match_day_restriction_validation(): void {
        $v1 = new Competition_Config_Input_Validator();
        $v1->match_day_restriction( true, [], null );
        $this->assertContains( 'match_day_restriction', $v1->get_error_fields() );
        $this->assertContains( 'fixture_types_must_be_set', $v1->get_error_messages() );

        $v2 = new Competition_Config_Input_Validator();
        $v2->match_day_restriction(
            false,
            null,
            [
                'weekday' => [ 'min' => '20:00', 'max' => '18:00' ],
                'weekend' => [ 'min' => '10:00', 'max' => '16:00' ],
            ]
        );
        $this->assertContains( 'max_start_time_weekday', $v2->get_error_fields() );
        $this->assertContains( 'maximum_weekday_start_time_must_be_greater_than_minimum', $v2->get_error_messages() );

        $v3 = new Competition_Config_Input_Validator();
        $v3->match_day_restriction(
            false,
            null,
            [
                'weekday' => [ 'min' => '18:00', 'max' => '21:00' ],
                'weekend' => [ 'min' => '16:00', 'max' => '10:00' ],
            ]
        );
        $this->assertContains( 'max_start_time_weekend', $v3->get_error_fields() );
        $this->assertContains( 'maximum_weekend_start_time_must_be_greater_than_minimum', $v3->get_error_messages() );

        $v4 = new Competition_Config_Input_Validator();
        $v4->match_day_restriction( false, null, [] );
        $this->assertContains( 'min_start_time_weekday', $v4->get_error_fields() );
        $this->assertContains( 'minimum_weekday_start_time_must_be_set', $v4->get_error_messages() );
        $this->assertContains( 'max_start_time_weekday', $v4->get_error_fields() );
        $this->assertContains( 'maximum_weekday_start_time_must_be_set', $v4->get_error_messages() );
        $this->assertContains( 'min_start_time_weekend', $v4->get_error_fields() );
        $this->assertContains( 'minimum_weekend_start_time_must_be_set', $v4->get_error_messages() );
        $this->assertContains( 'max_start_time_weekend', $v4->get_error_fields() );
        $this->assertContains( 'maximum_weekend_start_time_must_be_set', $v4->get_error_messages() );

        $v5 = new Competition_Config_Input_Validator();
        $v5->match_day_restriction(
            false,
            null,
            [
                'weekday' => [ 'min' => '18:00', 'max' => '21:00' ],
                'weekend' => [ 'min' => '10:00', 'max' => '16:00' ],
            ]
        );
        $this->assertFalse( $v5->has_errors() );
    }

    public function test_match_day_restriction_restricted_to_weekdays_only(): void {
        $allowed_weekdays = [ 1 => true, 3 => true, 4 => true ];

        $v_valid = new Competition_Config_Input_Validator();
        $v_valid->match_day_restriction(
            true,
            $allowed_weekdays,
            [
                'weekday' => [ 'min' => '18:00', 'max' => '21:00' ],
                'weekend' => null,
            ]
        );
        $this->assertFalse( $v_valid->has_errors() );

        $v_invalid = new Competition_Config_Input_Validator();
        $v_invalid->match_day_restriction(
            true,
            $allowed_weekdays,
            [
                'weekday' => [ 'min' => '21:00', 'max' => '18:00' ],
                'weekend' => [ 'min' => '22:00', 'max' => '10:00' ],
            ]
        );
        $this->assertTrue( $v_invalid->has_errors() );
        $this->assertContains( 'max_start_time_weekday', $v_invalid->get_error_fields() );
        $this->assertNotContains( 'max_start_time_weekend', $v_invalid->get_error_fields() );
        $this->assertNotContains( 'min_start_time_weekend', $v_invalid->get_error_fields() );
    }

    public function test_match_day_restriction_restricted_to_weekends_only(): void {
        $allowed_weekends = [ 6 => true, 7 => true ];

        $v_valid = new Competition_Config_Input_Validator();
        $v_valid->match_day_restriction(
            true,
            $allowed_weekends,
            [
                'weekday' => null,
                'weekend' => [ 'min' => '10:00', 'max' => '16:00' ],
            ]
        );
        $this->assertFalse( $v_valid->has_errors() );

        $v_invalid = new Competition_Config_Input_Validator();
        $v_invalid->match_day_restriction(
            true,
            $allowed_weekends,
            [
                'weekday' => [ 'min' => '21:00', 'max' => '18:00' ],
                'weekend' => [ 'min' => '', 'max' => '' ],
            ]
        );
        $this->assertTrue( $v_invalid->has_errors() );
        $this->assertContains( 'min_start_time_weekend', $v_invalid->get_error_fields() );
        $this->assertContains( 'max_start_time_weekend', $v_invalid->get_error_fields() );
        $this->assertNotContains( 'max_start_time_weekday', $v_invalid->get_error_fields() );
        $this->assertNotContains( 'min_start_time_weekday', $v_invalid->get_error_fields() );
    }

    public function test_match_day_restriction_treats_day_five_as_weekend_only(): void {
        $allowed_saturday = [ 5 => true ];

        $v_invalid = new Competition_Config_Input_Validator();
        $v_invalid->match_day_restriction(
            true,
            $allowed_saturday,
            [
                'weekday' => null,
                'weekend' => null,
            ]
        );
        $this->assertContains( 'min_start_time_weekend', $v_invalid->get_error_fields() );
        $this->assertContains( 'max_start_time_weekend', $v_invalid->get_error_fields() );
        $this->assertNotContains( 'min_start_time_weekday', $v_invalid->get_error_fields() );
        $this->assertNotContains( 'max_start_time_weekday', $v_invalid->get_error_fields() );

        $v_valid = new Competition_Config_Input_Validator();
        $v_valid->match_day_restriction(
            true,
            $allowed_saturday,
            [
                'weekday' => null,
                'weekend' => [ 'min' => '10:00', 'max' => '16:00' ],
            ]
        );
        $this->assertFalse( $v_valid->has_errors() );
    }

    public function test_match_day_restriction_restricted_to_both_weekdays_and_weekends(): void {
        $allowed_both = [ 2 => true, 6 => true ];

        $v_valid = new Competition_Config_Input_Validator();
        $v_valid->match_day_restriction(
            true,
            $allowed_both,
            [
                'weekday' => [ 'min' => '18:00', 'max' => '21:00' ],
                'weekend' => [ 'min' => '10:00', 'max' => '16:00' ],
            ]
        );
        $this->assertFalse( $v_valid->has_errors() );

        $v_invalid = new Competition_Config_Input_Validator();
        $v_invalid->match_day_restriction(
            true,
            $allowed_both,
            [
                'weekday' => [ 'min' => '', 'max' => '21:00' ],
                'weekend' => [ 'min' => '16:00', 'max' => '10:00' ],
            ]
        );
        $this->assertTrue( $v_invalid->has_errors() );
        $this->assertContains( 'min_start_time_weekday', $v_invalid->get_error_fields() );
        $this->assertContains( 'max_start_time_weekend', $v_invalid->get_error_fields() );
    }

    public function test_date_validation(): void {
        $this->validator->date( '2026-05-01', 'start' );
        $this->validator->date( '2026-06-01', 'end', '2026-05-01', 'start' );
        $this->assertFalse( $this->validator->has_errors() );

        $v1 = new Competition_Config_Input_Validator();
        $v1->date( '', 'open' );
        $this->assertContains( 'date_open', $v1->get_error_fields() );
        $this->assertContains( 'date_must_be_set', $v1->get_error_messages() );

        $v2 = new Competition_Config_Input_Validator();
        $v2->date( '2026-04-01', 'end', '2026-05-01', 'start' );
        $this->assertContains( 'date_end', $v2->get_error_fields() );
        $this->assertContains( 'date_order', $v2->get_error_messages() );
    }

    public function test_fees_validation(): void {
        $this->validator->fees( '14', '10.00', '5.00' );
        $this->assertFalse( $this->validator->has_errors() );

        $v = new Competition_Config_Input_Validator();
        $v->fees( '', '10.00', null );
        $this->assertTrue( $v->has_errors() );
        $this->assertContains( 'feeLeadTime', $v->get_error_fields() );
        $this->assertContains( 'fee_lead_time_must_be_set', $v->get_error_messages() );

        $v_zero_lead = new Competition_Config_Input_Validator();
        $v_zero_lead->fees( '0', '10', '5' );
        $this->assertContains( 'feeLeadTime', $v_zero_lead->get_error_fields() );

        $v_zero_fee = new Competition_Config_Input_Validator();
        $v_zero_fee->fees( null, '0', '0' );
        $this->assertFalse( $v_zero_fee->has_errors() );
    }

    public function test_event_name_unique_validation(): void {
        $events = [ (object) [ 'name' => 'Men\'s Singles' ] ];

        $this->validator->event_name_unique( 'Men\'s Doubles', $events );
        $this->assertFalse( $this->validator->has_errors() );

        $v = new Competition_Config_Input_Validator();
        $v->event_name_unique( 'Men\'s Singles', $events );
        $this->assertTrue( $v->has_errors() );
        $this->assertContains( 'name', $v->get_error_fields() );
        $this->assertContains( 'event_already_exists', $v->get_error_messages() );
        $this->assertSame( 'event_already_exists', $v->msg_code );
    }

    public function test_competition_lookup_validation(): void {
        $service = $this->createStub( Competition_Lookup_Interface::class );
        $comp = new Competition( name: 'League', type: 'league', age_group: 'open', id: 5 );
        $service->method( 'get_by_id' )->willReturnCallback( static fn( int $id ): ?Competition => 5 === $id ? $comp : null );

        $v = new Competition_Config_Input_Validator( $service );
        $v->competition( 5, exists: true );
        $this->assertFalse( $v->has_errors() );

        $v_missing = new Competition_Config_Input_Validator( $service );
        $v_missing->competition( 99, exists: true );
        $this->assertTrue( $v_missing->has_errors() );
        $this->assertSame( 404, $v_missing->get_status() );
        $this->assertContains( 'competition_not_found', $v_missing->get_error_messages() );

        $v_dup = new Competition_Config_Input_Validator( $service );
        $v_dup->competition( 5, exists: false );
        $this->assertTrue( $v_dup->has_errors() );
        $this->assertSame( 400, $v_dup->get_status() );
        $this->assertContains( 'competition_already_found', $v_dup->get_error_messages() );
    }

    public function test_details_contain_only_codes_fields_context_and_status(): void {
        $this->validator->name( '' );
        $this->validator->sport( '' );

        $this->assertTrue( $this->validator->has_errors() );
        $this->assertSame( 'name_must_be_specified', $this->validator->get_first_error_message() );

        $details = $this->validator->get_details();
        $this->assertTrue( $details->error );
        $this->assertSame( [ 'name', 'sport' ], $details->err_flds );
        $this->assertSame( [ 'name_must_be_specified', 'sport_must_be_specified' ], $details->err_codes );
        $this->assertSame( [ [], [] ], $details->err_context );
        $this->assertFalse( property_exists( $details, 'err_msgs' ) );
        $this->assertFalse( property_exists( $details, 'msg' ) );
        $this->assertSame( 400, $details->status );
    }

    public function test_dynamic_date_messages_and_codes_are_preserved(): void {
        $v = new Competition_Config_Input_Validator();
        $v->date( '', 'start' );
        $v->date( '', null );
        $v->date( '2026-01-01', 'end', '2026-02-01', 'start' );
        $this->assertSame( [ 'date_must_be_set', 'untyped_date_required', 'date_order' ], $v->err_codes );
        $this->assertSame( [ [ 'type' => 'start' ], [], [ 'type' => 'End', 'prev_type' => 'start' ] ], $v->err_context );
    }
}
