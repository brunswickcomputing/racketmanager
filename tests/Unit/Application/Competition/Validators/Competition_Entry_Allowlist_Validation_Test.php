<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Validators;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Validators\Competition_Entry_Input_Validator;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Competition_Entry_Allowlist_Validation_Test extends TestCase {
    private const MESSAGE = 'One or more selected events are not available for this season';

    public function test_null_allowlist_means_unconfigured_and_allows_every_event(): void {
        $validator = ( new Competition_Entry_Input_Validator() )->events_allowed( [ 10 => [], 11 => [] ], null );

        $this->assertFalse( $validator->has_errors() );
    }

    public function test_events_on_the_allowlist_are_accepted_including_numeric_string_keys(): void {
        $validator = ( new Competition_Entry_Input_Validator() )->events_allowed( [ 10 => [], '11' => [] ], [ 10, '11' ] );

        $this->assertFalse( $validator->has_errors() );
    }

    public function test_event_outside_the_allowlist_is_rejected_on_the_event_field(): void {
        $validator = ( new Competition_Entry_Input_Validator() )->events_allowed( [ 10 => [], 12 => [] ], [ 10, 11 ] );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'event' ], $validator->get_error_fields() );
        $this->assertSame( [ self::MESSAGE ], $validator->get_error_messages() );
    }

    public function test_explicit_empty_allowlist_rejects_every_event(): void {
        $validator = ( new Competition_Entry_Input_Validator() )->events_allowed( [ 10 => [] ], [] );

        $this->assertSame( [ self::MESSAGE ], $validator->get_error_messages() );
    }

    public function test_non_numeric_or_non_positive_event_keys_are_rejected(): void {
        foreach ( [ 'abc', '10abc', '1.5', '0', '-3', 'invalid_event' ] as $key ) {
            $validator = ( new Competition_Entry_Input_Validator() )->events_allowed( [ $key => [] ], [ 0, 1, 10, -3 ] );

            $this->assertSame( [ self::MESSAGE ], $validator->get_error_messages(), 'Key ' . $key . ' must be rejected' );
        }
    }

    public function test_no_events_entered_is_left_to_events_entry_validation(): void {
        $validator = ( new Competition_Entry_Input_Validator() )->events_allowed( [], [] );

        $this->assertFalse( $validator->has_errors() );
    }

    public function test_raw_malformed_and_nested_array_keys_parsed_by_dto_are_rejected(): void {
        $data = [
            'event'     => [ '10abc', '-3', '0', 'abc', [ 'nested' ] ],
            'teamEvent' => [ '10abc' => [ 101 ] ],
        ];
        $dto = \Racketmanager\Infrastructure\Wordpress\Request\Competition\Competition_Entry_Request_Factory::league( $data );
        $validator = ( new Competition_Entry_Input_Validator() )->events_allowed( $dto->events_entered, [ 10, 20 ] );

        $this->assertSame( [ '10abc', -3, 0, 'abc', 'invalid_event' ], array_keys( $dto->events_entered ) );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ self::MESSAGE ], $validator->get_error_messages() );
    }

    public function test_cup_dto_preserves_malformed_and_nested_array_keys_which_are_rejected(): void {
        $data = [
            'event' => [ '10abc', '-3', '0', 'abc', [ 'nested' ] ],
        ];
        $dto = \Racketmanager\Infrastructure\Wordpress\Request\Competition\Competition_Entry_Request_Factory::cup( $data );
        $validator = ( new Competition_Entry_Input_Validator() )->events_allowed( $dto->events_entered, [ 10, 20 ] );

        $this->assertSame( [ '10abc', -3, 0, 'abc', 'invalid_event' ], array_keys( $dto->events_entered ) );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ self::MESSAGE ], $validator->get_error_messages() );
    }
}
