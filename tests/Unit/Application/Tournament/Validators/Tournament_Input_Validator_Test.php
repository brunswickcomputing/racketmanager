<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Validators;

use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Tournament\Validators\Tournament_Input_Validator;
use Racketmanager\Domain\Competition\Competition;
use RuntimeException;

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Input_Validator_Test extends TestCase {

    public function test_initial_state_has_no_errors(): void {
        $validator = new Tournament_Input_Validator();

        $this->assertFalse( $validator->has_errors() );
        $this->assertFalse( $validator->error );
        $this->assertSame( [], $validator->get_error_fields() );
        $this->assertSame( [], $validator->get_error_messages() );
        $this->assertNull( $validator->get_status() );
        $this->assertNull( $validator->get_first_error_message() );

        $details = $validator->get_details();
        $this->assertFalse( $details->error );
        $this->assertSame( [], $details->err_flds );
        $this->assertSame( [], $details->err_msgs );
        $this->assertNull( $details->msg );
        $this->assertNull( $details->status );
    }

    public function test_name_validation(): void {
        $validator = new Tournament_Input_Validator();
        $validator->name( 'Annual Championship' );
        $this->assertFalse( $validator->has_errors() );

        $invalid = new Tournament_Input_Validator();
        $invalid->name( '' );
        $this->assertTrue( $invalid->has_errors() );
        $this->assertSame( [ 'tournamentName' ], $invalid->get_error_fields() );
        $this->assertSame( [ 'name_required' ], $invalid->get_error_messages() );

        $null_name = new Tournament_Input_Validator();
        $null_name->name( null );
        $this->assertTrue( $null_name->has_errors() );
    }

    public function test_competition_validation_empty(): void {
        $validator = new Tournament_Input_Validator();
        $validator->competition( null );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'competition' ], $validator->get_error_fields() );
        $this->assertSame( [ 'competition_not_specified' ], $validator->get_error_messages() );
        $this->assertSame( 404, $validator->get_status() );

        $empty_str = new Tournament_Input_Validator();
        $empty_str->competition( '' );
        $this->assertTrue( $empty_str->has_errors() );
    }

    public function test_competition_validation_with_service(): void {
        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_id' )->willReturn( 10 );

        $comp_service = $this->createMockForIntersectionOfInterfaces( array( Competition_Event_Query_Interface::class, Competition_Lookup_Interface::class ) );
        $comp_service->expects( $this->once() )
            ->method( 'get_by_id' )
            ->with( 10 )
            ->willReturn( $competition );

        $validator = new Tournament_Input_Validator( competition_lookup: $comp_service, competition_event: $comp_service );
        $validator->competition( 10 );
        $this->assertFalse( $validator->has_errors() );

        $failing_service = $this->createMockForIntersectionOfInterfaces( array( Competition_Event_Query_Interface::class, Competition_Lookup_Interface::class ) );
        $failing_service->expects( $this->once() )
            ->method( 'get_by_id' )
            ->with( 999 )
            ->willThrowException( new RuntimeException( 'Not found' ) );

        $invalid = new Tournament_Input_Validator( competition_lookup: $failing_service, competition_event: $failing_service );
        $invalid->competition( 999 );
        $this->assertTrue( $invalid->has_errors() );
        $this->assertSame( [ 'competition' ], $invalid->get_error_fields() );
        $this->assertSame( [ 'competition_not_found' ], $invalid->get_error_messages() );
        $this->assertSame( 404, $invalid->get_status() );
    }

    public function test_competition_validation_by_slug_with_service(): void {
        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_id' )->willReturn( 10 );

        $comp_service = $this->createMockForIntersectionOfInterfaces( array( Competition_Event_Query_Interface::class, Competition_Lookup_Interface::class ) );
        $comp_service->expects( $this->once() )
            ->method( 'get_competition' )
            ->with( 'summer cup', 'name' )
            ->willReturn( $competition );

        $validator = new Tournament_Input_Validator( competition_lookup: $comp_service, competition_event: $comp_service );
        $validator->competition( 'summer-cup' );
        $this->assertFalse( $validator->has_errors() );
    }

    public function test_season_validation(): void {
        $validator = new Tournament_Input_Validator();
        $validator->season( '2026' );
        $this->assertFalse( $validator->has_errors() );

        $invalid = new Tournament_Input_Validator();
        $invalid->season( '' );
        $this->assertTrue( $invalid->has_errors() );
        $this->assertSame( [ 'season' ], $invalid->get_error_fields() );
        $this->assertSame( [ 'season_required' ], $invalid->get_error_messages() );
        $this->assertSame( 400, $invalid->get_status() );
    }

    public function test_venue_and_grade_and_num_entries_validation(): void {
        $validator = new Tournament_Input_Validator();
        $validator->venue( 12 )
                  ->grade( '3' )
                  ->num_entries( 32 );
        $this->assertFalse( $validator->has_errors() );

        $invalid = new Tournament_Input_Validator();
        $invalid->venue( null )
                ->grade( '' )
                ->num_entries( null );
        $this->assertTrue( $invalid->has_errors() );
        $this->assertSame( [ 'venue', 'grade', 'num_entries' ], $invalid->get_error_fields() );
        $this->assertSame(
            [
                'venue_required',
                'grade_required',
                'num_entries_required',
            ],
            $invalid->get_error_messages()
        );
    }

    public function test_date_error_context_carries_type_and_previous_type(): void {
        $v = new Tournament_Input_Validator();
        $v->date( '', 'closing' );
        $this->assertSame( [ 'date_required' ], $v->err_codes );
        $this->assertSame( [ [ 'type' => 'closing' ] ], $v->err_context );

        $v = new Tournament_Input_Validator();
        $v->date( '2026-02-30', 'start' );
        $this->assertSame( [ 'date_format_invalid' ], $v->err_codes );
        $this->assertSame( [ [ 'type' => 'start' ] ], $v->err_context );

        $v = new Tournament_Input_Validator();
        $v->date( '2026-01-01', 'closing', '2026-02-01', 'open' );
        $this->assertSame( [ 'date_not_after_previous' ], $v->err_codes );
        $this->assertSame( [ [ 'type' => 'closing', 'prev_type' => 'open' ] ], $v->err_context );

        $v = new Tournament_Input_Validator();
        $v->date( '' );
        $this->assertSame( [ [ 'type' => '' ] ], $v->err_context );
    }

    public function test_date_validation_missing_and_ordering(): void {
        $validator = new Tournament_Input_Validator();
        $validator->date( '' );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'date' ], $validator->get_error_fields() );
        $this->assertSame( [ 'date_required' ], $validator->get_error_messages() );

        $typed = new Tournament_Input_Validator();
        $typed->date( '', 'closing' );
        $this->assertSame( [ 'date_closing' ], $typed->get_error_fields() );
        $this->assertSame( [ 'date_required' ], $typed->get_error_messages() );

        $malformed = new Tournament_Input_Validator();
        $malformed->date( '2026-02-30', 'closing' );
        $this->assertTrue( $malformed->has_errors() );
        $this->assertSame( [ 'date_closing' ], $malformed->get_error_fields() );
        $this->assertSame( [ 'date_format_invalid' ], $malformed->get_error_messages() );

        $malformed_generic = new Tournament_Input_Validator();
        $malformed_generic->date( 'invalid-date' );
        $this->assertTrue( $malformed_generic->has_errors() );
        $this->assertSame( [ 'date' ], $malformed_generic->get_error_fields() );
        $this->assertSame( [ 'date_format_invalid' ], $malformed_generic->get_error_messages() );

        $ordered = new Tournament_Input_Validator();
        $ordered->date( '2026-05-01', 'open' )
                ->date( '2026-04-30', 'closing', '2026-05-01', 'open' );
        $this->assertTrue( $ordered->has_errors() );
        $this->assertSame( [ 'date_closing' ], $ordered->get_error_fields() );
        $this->assertSame( [ 'date_not_after_previous' ], $ordered->get_error_messages() );

        $equal_date = new Tournament_Input_Validator();
        $equal_date->date( '2026-05-01', 'start' )
                   ->date( '2026-05-01', 'end', '2026-05-01', 'start' );
        $this->assertTrue( $equal_date->has_errors() );
        $this->assertSame( [ 'date_end' ], $equal_date->get_error_fields() );
        $this->assertSame( [ 'date_not_after_previous' ], $equal_date->get_error_messages() );

        $valid_chain = new Tournament_Input_Validator();
        $valid_chain->date( '2026-01-01', 'open' )
                    ->date( '2026-02-01', 'closing', '2026-01-01', 'open' )
                    ->date( '2026-02-15', 'withdrawal', '2026-02-01', 'closing' )
                    ->date( '2026-03-01', 'start', '2026-02-15', 'withdrawal' )
                    ->date( '2026-03-10', 'end', '2026-03-01', 'start' );
        $this->assertFalse( $valid_chain->has_errors() );
    }

    public function test_from_errors_factory_and_get_details(): void {
        $validator = Tournament_Input_Validator::from_errors(
            [ 'date_start', 'venue' ],
            [ 'Start date invalid', 'Venue invalid' ],
            422
        );

        $this->assertTrue( $validator->has_errors() );
        $this->assertTrue( $validator->error );
        $this->assertSame( [ 'date_start', 'venue' ], $validator->get_error_fields() );
        $this->assertSame( [ 'Start date invalid', 'Venue invalid' ], $validator->get_error_messages() );
        $this->assertSame( 422, $validator->get_status() );
        $this->assertSame( 'Start date invalid', $validator->get_first_error_message() );

        $details = $validator->get_details();
        $this->assertTrue( $details->error );
        $this->assertSame( [ 'date_start', 'venue' ], $details->err_flds );
        $this->assertSame( [ 'Start date invalid', 'Venue invalid' ], $details->err_msgs );
        $this->assertNull( $details->msg );
        $this->assertSame( 422, $details->status );
    }

    public function test_from_errors_marks_status_only_failure_as_an_error(): void {
        $validator = Tournament_Input_Validator::from_errors( [], [], 403 );

        $this->assertTrue( $validator->has_errors() );
        $this->assertTrue( $validator->get_details()->error );
        $this->assertSame( [], $validator->get_error_fields() );
        $this->assertSame( [], $validator->get_error_messages() );
        $this->assertSame( 403, $validator->get_status() );
    }

    public function test_entry_events_validation_with_null_and_empty(): void {
        $comp_service = $this->createMockForIntersectionOfInterfaces( array( Competition_Event_Query_Interface::class, Competition_Lookup_Interface::class ) );
        $comp_service->expects( $this->never() )->method( 'get_events_for_competition' );

        $validator = new Tournament_Input_Validator( competition_lookup: $comp_service, competition_event: $comp_service );
        $validator->entry_events( null, 10, '2026' );
        $this->assertFalse( $validator->has_errors() );

        $comp_service_empty = $this->createMockForIntersectionOfInterfaces( array( Competition_Event_Query_Interface::class, Competition_Lookup_Interface::class ) );
        $comp_service_empty->expects( $this->once() )
            ->method( 'get_events_for_competition' )
            ->with( 10, '2026' )
            ->willReturn( [ (object) [ 'id' => 101 ], (object) [ 'id' => 102 ] ] );

        $validator_empty = new Tournament_Input_Validator( competition_lookup: $comp_service_empty, competition_event: $comp_service_empty );
        $validator_empty->entry_events( [], 10, '2026' );
        $this->assertFalse( $validator_empty->has_errors() );
    }

    public function test_entry_events_validation_with_valid_and_invalid_ids(): void {
        $comp_service = $this->createMockForIntersectionOfInterfaces( array( Competition_Event_Query_Interface::class, Competition_Lookup_Interface::class ) );
        $comp_service->expects( $this->exactly( 2 ) )
            ->method( 'get_events_for_competition' )
            ->with( 10, '2026' )
            ->willReturn(
                [
                    (object) [ 'id' => 101, 'name' => 'Men\'s Singles' ],
                    (object) [ 'id' => 102, 'name' => 'Ladies\' Singles' ],
                ]
            );

        $valid = new Tournament_Input_Validator( competition_lookup: $comp_service, competition_event: $comp_service );
        $valid->entry_events( [ 101, 102 ], 10, '2026' );
        $this->assertFalse( $valid->has_errors() );

        $invalid = new Tournament_Input_Validator( competition_lookup: $comp_service, competition_event: $comp_service );
        $invalid->entry_events( [ 101, 999 ], 10, '2026' );
        $this->assertTrue( $invalid->has_errors() );
        $this->assertSame( [ 'tournament_entry_events' ], $invalid->get_error_fields() );
        $this->assertSame( [ 'entry_event_invalid' ], $invalid->get_error_messages() );
    }

    public function test_entry_events_validation_fails_closed_when_competition_lookup_throws(): void {
        $comp_service = $this->createMockForIntersectionOfInterfaces( array( Competition_Event_Query_Interface::class, Competition_Lookup_Interface::class ) );
        $comp_service->expects( $this->once() )
            ->method( 'get_events_for_competition' )
            ->with( 999, '2026' )
            ->willThrowException( new RuntimeException( 'Competition not found' ) );

        $validator = new Tournament_Input_Validator( competition_lookup: $comp_service, competition_event: $comp_service );
        $validator->entry_events( [ 101 ], 999, '2026' );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'tournament_entry_events' ], $validator->get_error_fields() );
    }
}
