<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Finance\Validators;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Ports\Competition_Service_Interface;
use Racketmanager\Application\Finance\Validators\Finance_Input_Validator;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use RuntimeException;

final class Finance_Input_Validator_Test extends TestCase {
    public function test_required_values_return_legacy_field_and_message_details(): void {
        $validator = new Finance_Input_Validator();
        $validator->modal( null, 'purchaseOrder' )
            ->status( '' )
            ->compare( null, 1 )
            ->season( null )
            ->date( null, 'start' );

        self::assertTrue( $validator->has_errors() );
        self::assertSame( [ 'purchaseOrder', 'status', 'compare', 'season', 'date_start' ], $validator->get_error_fields() );
        self::assertSame(
            [
                'Modal name not supplied',
                'Status must be set',
                'New value not found',
                'Season is required',
                'Start date must be set',
            ],
            $validator->get_error_messages()
        );
        self::assertSame( 400, $validator->get_status() );

        $details = $validator->get_details();
        self::assertTrue( $details->error );
        self::assertSame( $validator->get_error_fields(), $details->err_flds );
        self::assertSame( $validator->get_error_messages(), $details->err_msgs );
        self::assertSame( 400, $details->status );
    }

    public function test_compare_keeps_strict_value_comparison_and_legacy_mismatch_message(): void {
        $validator = new Finance_Input_Validator();
        $validator->compare( '12', 12, 'competition' );

        self::assertSame( [ 'competition' ], $validator->get_error_fields() );
        self::assertSame( [ 'Passed values do not match' ], $validator->get_error_messages() );

        $valid = new Finance_Input_Validator();
        $valid->compare( 12, 12 );
        self::assertFalse( $valid->has_errors() );
    }

    public function test_competition_lookup_uses_numeric_or_normalized_name_and_reports_legacy_errors(): void {
        $competition = Competition_Test_Factory::create();
        $service     = $this->createMock( Competition_Service_Interface::class );
        $service->expects( self::once() )
            ->method( 'get_by_id' )
            ->with( 12 )
            ->willReturn( $competition );

        $valid = new Finance_Input_Validator( $service );
        $valid->competition( '12' );
        self::assertFalse( $valid->has_errors() );

        $missing_service = $this->createMock( Competition_Service_Interface::class );
        $missing_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 'Summer League', 'name' )
            ->willThrowException( new RuntimeException( 'Not found' ) );

        $missing = new Finance_Input_Validator( $missing_service );
        $missing->competition( 'Summer-League' );
        self::assertSame( [ 'Competition not found' ], $missing->get_error_messages() );
        self::assertSame( 404, $missing->get_status() );

        $unspecified = new Finance_Input_Validator();
        $unspecified->competition( null );
        self::assertSame( [ 'Competition not specified' ], $unspecified->get_error_messages() );
        self::assertSame( 404, $unspecified->get_status() );
    }

    public function test_exists_false_rejects_an_existing_competition(): void {
        $service = $this->createMock( Competition_Service_Interface::class );
        $service->expects( self::once() )
            ->method( 'get_by_id' )
            ->with( 3 )
            ->willReturn( Competition_Test_Factory::create() );

        $validator = new Finance_Input_Validator( $service );
        $validator->competition( 3, false );

        self::assertSame( [ 'Competition already found' ], $validator->get_error_messages() );
        self::assertSame( 400, $validator->get_status() );
    }

    public function test_date_accepts_a_valid_date_after_the_previous_date(): void {
        $validator = new Finance_Input_Validator();
        $validator->date( '2026-06-01', 'end', '2026-05-01', 'start' );

        self::assertFalse( $validator->has_errors() );
        self::assertSame( [], $validator->get_error_fields() );
    }

    public function test_date_rejects_an_equal_previous_date_with_typed_field_and_message(): void {
        $validator = new Finance_Input_Validator();
        $validator->date( '2026-05-01', 'end', '2026-05-01', 'start' );

        self::assertSame( [ 'date_end' ], $validator->get_error_fields() );
        self::assertSame( [ 'End date must be after start date' ], $validator->get_error_messages() );
        self::assertSame( 400, $validator->get_status() );
    }

    public function test_date_rejects_an_earlier_previous_date_with_typed_field_and_message(): void {
        $validator = new Finance_Input_Validator();
        $validator->date( '2026-04-01', 'end', '2026-05-01', 'start' );

        self::assertSame( [ 'date_end' ], $validator->get_error_fields() );
        self::assertSame( [ 'End date must be after start date' ], $validator->get_error_messages() );
    }

    public function test_compare_reports_missing_original_value(): void {
        $validator = new Finance_Input_Validator();
        $validator->compare( 5, null, 'compare' );

        self::assertSame( [ 'compare' ], $validator->get_error_fields() );
        self::assertSame( [ 'Original value not found' ], $validator->get_error_messages() );
    }

    public function test_competition_without_service_reports_not_found(): void {
        $validator = new Finance_Input_Validator();
        $validator->competition( 12 );

        self::assertSame( [ 'competition' ], $validator->get_error_fields() );
        self::assertSame( [ 'Competition not found' ], $validator->get_error_messages() );
        self::assertSame( 404, $validator->get_status() );
    }

    public function test_details_top_level_message_is_left_for_the_adapter(): void {
        $validator = new Finance_Input_Validator();
        $validator->modal( '' );

        self::assertNull( $validator->get_details()->msg );
        self::assertSame( 'Modal name not supplied', $validator->get_first_error_message() );
    }
}
