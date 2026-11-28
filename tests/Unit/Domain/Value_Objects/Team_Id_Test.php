<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Value_Objects;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Value_Objects\Team_Id;

/**
 * @covers \Racketmanager\Domain\Value_Objects\Team_Id
 */
final class Team_Id_Test extends TestCase {

    public function test_create_from_int(): void {
        $id = Team_Id::from_int( 42 );

        self::assertSame( 42, $id->value() );
        self::assertSame( '42', $id->to_string() );
        self::assertSame( '42', (string) $id );
        self::assertSame( 42, $id->jsonSerialize() );
    }

    public function test_create_from_string(): void {
        $id = Team_Id::from_string( ' 123 ' );

        self::assertSame( 123, $id->value() );
        self::assertSame( '123', (string) $id );

        $with_leading_zeros = Team_Id::from_string( '007' );
        self::assertSame( 7, $with_leading_zeros->value() );
    }

    public function test_rejects_overflow_string(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'must be a positive integer within valid range' );
        Team_Id::from_string( '99999999999999999999' );
    }

    public function test_rejects_zero(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'must be a positive integer' );
        Team_Id::from_int( 0 );
    }

    public function test_rejects_negative(): void {
        $this->expectException( InvalidArgumentException::class );
        Team_Id::from_int( -10 );
    }

    public function test_rejects_non_digit_string(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'must contain digits only' );
        Team_Id::from_string( 'abc' );
    }

    public function test_rejects_negative_string(): void {
        $this->expectException( InvalidArgumentException::class );
        Team_Id::from_string( '-5' );
    }

    public function test_try_from(): void {
        self::assertNotNull( Team_Id::try_from( 1 ) );
        self::assertNotNull( Team_Id::try_from( '42' ) );
        self::assertSame( 7, Team_Id::try_from( '007' )?->value() );

        $original = Team_Id::from_int( 99 );
        self::assertSame( $original, Team_Id::try_from( $original ) );

        self::assertNull( Team_Id::try_from( 0 ) );
        self::assertNull( Team_Id::try_from( -1 ) );
        self::assertNull( Team_Id::try_from( '0' ) );
        self::assertNull( Team_Id::try_from( 'invalid' ) );
        self::assertNull( Team_Id::try_from( '99999999999999999999' ) );
        self::assertNull( Team_Id::try_from( null ) );
    }

    public function test_equals(): void {
        $id1 = Team_Id::from_int( 42 );
        $id2 = Team_Id::from_string( '42' );
        $id3 = Team_Id::from_int( 43 );
        $player_id = \Racketmanager\Domain\Value_Objects\Player_Id::from_int( 42 );

        self::assertTrue( $id1->equals( $id2 ) );
        self::assertFalse( $id1->equals( $id3 ) );
        self::assertFalse( $id1->equals( $player_id ) );
    }
}
