<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Validators;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Validators\Plan_Input_Validator;

final class Plan_Input_Validator_Test extends TestCase {
    public function test_required_plan_values_report_fields_and_messages(): void {
        $validator = new Plan_Input_Validator();
        $validator->start_time( null )
            ->num_courts_available( 0 )
            ->time_increment( null );

        self::assertTrue( $validator->has_errors() );
        self::assertSame( [ 'start_time', 'numCourtsAvailable', 'timeIncrement' ], $validator->get_error_fields() );
        self::assertSame(
            [
                'Start time must be specified',
                'You must specify the number of courts available',
                'Time increment must be specified',
            ],
            $validator->get_error_messages()
        );

        $details = $validator->get_details();
        self::assertTrue( $details->error );
        self::assertSame( 400, $details->status );
    }

    public function test_valid_values_have_no_errors_and_preserve_legacy_falsy_only_checks(): void {
        $validator = new Plan_Input_Validator();
        $validator->start_time( ' ' )
            ->num_courts_available( 2 )
            ->time_increment( ' ' );

        self::assertFalse( $validator->has_errors() );
        self::assertSame( [], $validator->get_error_fields() );
        self::assertNull( $validator->get_details()->status );
    }
}
