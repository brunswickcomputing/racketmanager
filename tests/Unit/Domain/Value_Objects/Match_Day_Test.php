<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Value_Objects;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Value_Objects\Match_Day;

/**
 * @covers \Racketmanager\Domain\Value_Objects\Match_Day
 */
final class Match_Day_Test extends TestCase {

    public function test_day_of_week_normalization(): void {
        $monday    = Match_Day::from_string( 'Monday' );
        $mon       = Match_Day::from_string( 'mon' );
        $tuesday   = Match_Day::from_string( 'TUESDAY' );
        $wednesday = Match_Day::from_string( 'Wed' );
        $thursday  = Match_Day::from_string( 'Thursday' );
        $friday    = Match_Day::from_string( 'fri' );
        $saturday  = Match_Day::from_string( 'Saturday' );
        $sunday    = Match_Day::from_string( 'sun' );

        self::assertTrue( $monday->is_day_of_week() );
        self::assertFalse( $monday->is_round() );
        self::assertSame( 'Monday', $monday->get_day_name() );
        self::assertNull( $monday->get_round() );
        self::assertSame( 'Monday', $monday->to_string() );
        self::assertSame( 'Monday', (string) $monday );
        self::assertSame( 'Monday', $monday->jsonSerialize() );

        self::assertTrue( $monday->equals( $mon ) );
        self::assertSame( 'Tuesday', $tuesday->get_day_name() );
        self::assertSame( 'Wednesday', $wednesday->get_day_name() );
        self::assertSame( 'Thursday', $thursday->get_day_name() );
        self::assertSame( 'Friday', $friday->get_day_name() );
        self::assertSame( 'Saturday', $saturday->get_day_name() );
        self::assertSame( 'Sunday', $sunday->get_day_name() );
    }

    public function test_round_index_from_int(): void {
        $round = Match_Day::from_int( 3 );

        self::assertFalse( $round->is_day_of_week() );
        self::assertTrue( $round->is_round() );
        self::assertNull( $round->get_day_name() );
        self::assertSame( 3, $round->get_round() );
        self::assertSame( '3', $round->to_string() );
        self::assertSame( '3', (string) $round );
        self::assertSame( 3, $round->jsonSerialize() );
    }

    public function test_round_index_from_string(): void {
        $r1 = Match_Day::from_string( 'Round 5' );
        $r2 = Match_Day::from_string( 'round 5' );
        $r3 = Match_Day::from_string( 'R5' );
        $r4 = Match_Day::from_string( '5' );

        self::assertTrue( $r1->is_round() );
        self::assertSame( 5, $r1->get_round() );
        self::assertTrue( $r1->equals( $r2 ) );
        self::assertTrue( $r1->equals( $r3 ) );
        self::assertTrue( $r1->equals( $r4 ) );
        self::assertTrue( $r1->equals( Match_Day::from_int( 5 ) ) );
    }

    public function test_from_int_rejects_non_positive(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'must be a positive integer' );
        Match_Day::from_int( 0 );
    }

    public function test_from_int_rejects_negative(): void {
        $this->expectException( InvalidArgumentException::class );
        Match_Day::from_int( -3 );
    }

    public function test_from_string_rejects_empty(): void {
        $this->expectException( InvalidArgumentException::class );
        Match_Day::from_string( '   ' );
    }

    public function test_from_string_rejects_invalid_day(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Must be a valid day of week or round number' );
        Match_Day::from_string( 'Funday' );
    }

    public function test_from_string_rejects_non_positive_round_string(): void {
        $this->expectException( InvalidArgumentException::class );
        Match_Day::from_string( 'Round 0' );
    }

    public function test_try_from(): void {
        self::assertNotNull( Match_Day::try_from( 'Monday' ) );
        self::assertNotNull( Match_Day::try_from( 4 ) );
        self::assertNotNull( Match_Day::try_from( 'Round 2' ) );

        $original = Match_Day::from_int( 1 );
        self::assertSame( $original, Match_Day::try_from( $original ) );

        self::assertNull( Match_Day::try_from( 'invalid' ) );
        self::assertNull( Match_Day::try_from( 0 ) );
        self::assertNull( Match_Day::try_from( -1 ) );
        self::assertNull( Match_Day::try_from( null ) );
        self::assertNull( Match_Day::try_from( [] ) );
    }

    public function test_equals(): void {
        $d1 = Match_Day::from_string( 'Monday' );
        $d2 = Match_Day::from_string( 'Tuesday' );
        $r1 = Match_Day::from_int( 1 );
        $r2 = Match_Day::from_int( 2 );

        self::assertTrue( $d1->equals( Match_Day::from_string( 'mon' ) ) );
        self::assertFalse( $d1->equals( $d2 ) );
        self::assertFalse( $d1->equals( $r1 ) );
        self::assertFalse( $r1->equals( $d1 ) );
        self::assertTrue( $r1->equals( Match_Day::from_string( '1' ) ) );
        self::assertFalse( $r1->equals( $r2 ) );
    }

    public function test_unscheduled_preserves_legacy_zero_without_being_a_round(): void {
        $zero = Match_Day::unscheduled();
        self::assertTrue( $zero->is_unscheduled() );
        self::assertFalse( $zero->is_round() );
        self::assertFalse( $zero->is_day_of_week() );
        self::assertSame( 0, $zero->get_round() );
        self::assertSame( '0', $zero->to_string() );
        self::assertTrue( $zero->equals( Match_Day::from_stored_int( 0 ) ) );
        self::assertFalse( $zero->equals( Match_Day::from_int( 1 ) ) );
    }

    public function test_from_stored_int_maps_zero_and_positive_and_rejects_negative(): void {
        self::assertTrue( Match_Day::from_stored_int( 0 )->is_unscheduled() );
        self::assertSame( 4, Match_Day::from_stored_int( 4 )->get_round() );
        self::assertFalse( Match_Day::from_stored_int( 4 )->is_unscheduled() );
        $this->expectException( \InvalidArgumentException::class );
        Match_Day::from_stored_int( -1 );
    }
}
