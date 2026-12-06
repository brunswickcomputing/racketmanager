<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Value_Objects;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Value_Objects\Match_Start_Time;

final class Match_Start_Time_Test extends TestCase {

    public function test_default_factory(): void {
        $time = Match_Start_Time::default();

        $this->assertSame( 19, $time->hour );
        $this->assertSame( 30, $time->minutes );
        $this->assertSame( '19:30', $time->to_string() );
        $this->assertSame( '19:30', (string) $time );
        $this->assertSame( array( 'hour' => 19, 'minutes' => 30 ), $time->to_array() );
        $this->assertSame( array( 'hour' => 19, 'minutes' => 30 ), $time->jsonSerialize() );
    }

    public function test_construct_valid_values(): void {
        $time = new Match_Start_Time( 9, 5 );

        $this->assertSame( 9, $time->hour );
        $this->assertSame( 5, $time->minutes );
        $this->assertSame( '09:05', $time->to_string() );
        $this->assertSame( array( 'hour' => 9, 'minutes' => 5 ), $time->to_array() );
    }

    public function test_construct_invalid_hour_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Hour must be between 0 and 23, got 24.' );

        new Match_Start_Time( 24, 0 );
    }

    public function test_construct_negative_hour_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Hour must be between 0 and 23, got -1.' );

        new Match_Start_Time( -1, 0 );
    }

    public function test_construct_invalid_minutes_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Minutes must be between 0 and 59, got 60.' );

        new Match_Start_Time( 10, 60 );
    }

    public function test_construct_negative_minutes_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Minutes must be between 0 and 59, got -5.' );

        new Match_Start_Time( 10, -5 );
    }

    public function test_from_array_empty_yields_default(): void {
        $time = Match_Start_Time::from_array( array() );

        $this->assertSame( 19, $time->hour );
        $this->assertSame( 30, $time->minutes );
    }

    public function test_from_array_valid(): void {
        $time = Match_Start_Time::from_array( array( 'hour' => 18, 'minutes' => 45 ) );

        $this->assertSame( 18, $time->hour );
        $this->assertSame( 45, $time->minutes );
        $this->assertSame( '18:45', $time->to_string() );
    }

    public function test_from_array_missing_keys_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Array must contain both "hour" and "minutes" keys.' );

        Match_Start_Time::from_array( array( 'hour' => 18 ) );
    }

    public function test_from_array_non_numeric_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( '"hour" and "minutes" must be numeric.' );

        Match_Start_Time::from_array( array( 'hour' => 'invalid', 'minutes' => 30 ) );
    }

    public function test_from_string_valid_hh_mm(): void {
        $time = Match_Start_Time::from_string( '14:15' );

        $this->assertSame( 14, $time->hour );
        $this->assertSame( 15, $time->minutes );
    }

    public function test_from_string_valid_hh_mm_ss(): void {
        $time = Match_Start_Time::from_string( '08:30:00' );

        $this->assertSame( 8, $time->hour );
        $this->assertSame( 30, $time->minutes );
    }

    public function test_from_string_empty_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Match start time string cannot be empty.' );

        Match_Start_Time::from_string( '   ' );
    }

    public function test_from_string_invalid_format_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Invalid match start time string: "not-a-time". Expected format HH:MM.' );

        Match_Start_Time::from_string( 'not-a-time' );
    }

    public function test_try_from(): void {
        $from_inst = Match_Start_Time::default();
        $this->assertSame( $from_inst, Match_Start_Time::try_from( $from_inst ) );

        $from_arr = Match_Start_Time::try_from( array( 'hour' => 20, 'minutes' => 0 ) );
        $this->assertNotNull( $from_arr );
        $this->assertSame( '20:00', $from_arr->to_string() );

        $from_str = Match_Start_Time::try_from( '11:45' );
        $this->assertNotNull( $from_str );
        $this->assertSame( '11:45', $from_str->to_string() );

        $this->assertNull( Match_Start_Time::try_from( 'invalid' ) );
        $this->assertNull( Match_Start_Time::try_from( 12345 ) );
    }

    public function test_from_value(): void {
        $from_str = Match_Start_Time::from_value( '16:20' );
        $this->assertSame( '16:20', $from_str->to_string() );

        $from_arr = Match_Start_Time::from_value( array( 'hour' => 10, 'minutes' => 30 ) );
        $this->assertSame( '10:30', $from_arr->to_string() );

        $this->expectException( InvalidArgumentException::class );
        Match_Start_Time::from_value( false );
    }

    public function test_equals(): void {
        $t1 = new Match_Start_Time( 19, 30 );
        $t2 = Match_Start_Time::default();
        $t3 = new Match_Start_Time( 19, 45 );

        $this->assertTrue( $t1->equals( $t2 ) );
        $this->assertFalse( $t1->equals( $t3 ) );
    }
}
