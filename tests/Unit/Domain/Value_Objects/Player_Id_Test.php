<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Value_Objects;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Value_Objects\Player_Id;

/**
 * @covers \Racketmanager\Domain\Value_Objects\Player_Id
 */
final class Player_Id_Test extends TestCase {

    public function test_create_from_int(): void {
        $id = Player_Id::from_int( 17 );

        self::assertSame( 17, $id->value() );
        self::assertSame( '17', $id->to_string() );
        self::assertSame( '17', (string) $id );
        self::assertSame( 17, $id->jsonSerialize() );
    }

    public function test_create_from_string(): void {
        $id = Player_Id::from_string( ' 456 ' );

        self::assertSame( 456, $id->value() );
        self::assertSame( '456', (string) $id );

        $with_leading_zeros = Player_Id::from_string( '007' );
        self::assertSame( 7, $with_leading_zeros->value() );
    }

    public function test_rejects_overflow_string(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'must be a positive integer within valid range' );
        Player_Id::from_string( '99999999999999999999' );
    }

    public function test_rejects_zero(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'must be a positive integer' );
        Player_Id::from_int( 0 );
    }

    public function test_rejects_negative(): void {
        $this->expectException( InvalidArgumentException::class );
        Player_Id::from_int( -10 );
    }

    public function test_rejects_non_digit_string(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'must contain digits only' );
        Player_Id::from_string( 'xyz' );
    }

    public function test_rejects_negative_string(): void {
        $this->expectException( InvalidArgumentException::class );
        Player_Id::from_string( '-7' );
    }

    public function test_try_from(): void {
        self::assertNotNull( Player_Id::try_from( 1 ) );
        self::assertNotNull( Player_Id::try_from( '17' ) );
        self::assertSame( 7, Player_Id::try_from( '007' )?->value() );

        $original = Player_Id::from_int( 55 );
        self::assertSame( $original, Player_Id::try_from( $original ) );

        self::assertNull( Player_Id::try_from( 0 ) );
        self::assertNull( Player_Id::try_from( -1 ) );
        self::assertNull( Player_Id::try_from( '0' ) );
        self::assertNull( Player_Id::try_from( 'invalid' ) );
        self::assertNull( Player_Id::try_from( '99999999999999999999' ) );
        self::assertNull( Player_Id::try_from( null ) );
    }

    public function test_equals(): void {
        $id1 = Player_Id::from_int( 17 );
        $id2 = Player_Id::from_string( '17' );
        $id3 = Player_Id::from_int( 18 );

        self::assertTrue( $id1->equals( $id2 ) );
        self::assertFalse( $id1->equals( $id3 ) );
    }
}
