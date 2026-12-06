<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Value_Objects;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Value_Objects\Season;
use Racketmanager\Domain\Value_Objects\Season_Identifier;

final class Season_Identifier_Test extends TestCase {
    public function test_calendar_year_is_calendar_season(): void {
        $id = Season_Identifier::from_string( '2025' );
        self::assertFalse( $id->is_round() );
        self::assertNull( $id->get_round() );
        self::assertSame( '2025', $id->get_calendar_season()?->to_string() );
        self::assertSame( '2025', $id->to_string() );
    }

    public function test_multi_year_season_is_calendar_season(): void {
        $id = Season_Identifier::from_string( '2025-2026' );
        self::assertFalse( $id->is_round() );
        self::assertTrue( $id->get_calendar_season()?->is_multi_year() );
        self::assertSame( '2025-2026', (string) $id );
    }

    public function test_box_league_round_is_round_without_calendar_season(): void {
        $id = Season_Identifier::from_string( '2' );
        self::assertTrue( $id->is_round() );
        self::assertSame( 2, $id->get_round() );
        self::assertNull( $id->get_calendar_season() );
        self::assertSame( '2', $id->to_string() );
        self::assertSame( '"2"', json_encode( $id ) );
    }

    public function test_from_value_accepts_season_int_string_and_self(): void {
        self::assertSame( '2025', Season_Identifier::from_value( Season::from_string( '2025' ) )->to_string() );
        self::assertSame( '7', Season_Identifier::from_value( 7 )->to_string() );
        self::assertSame( '2026', Season_Identifier::from_value( 2026 )->to_string() );
        $id = Season_Identifier::from_round( 3 );
        self::assertSame( $id, Season_Identifier::from_value( $id ) );
    }

    public function test_equality_compares_canonical_value(): void {
        self::assertTrue( Season_Identifier::from_string( '3' )->equals( Season_Identifier::from_round( 3 ) ) );
        self::assertFalse( Season_Identifier::from_string( '3' )->equals( Season_Identifier::from_string( '2025' ) ) );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalid_values(): array {
        return array(
            'empty'              => array( '' ),
            'whitespace'         => array( '   ' ),
            'zero round'         => array( '0' ),
            'garbage'            => array( 'abc' ),
            'negative'           => array( '-1' ),
            'five digits'        => array( '10000' ),
            'bad span'           => array( '2025-2030' ),
            'round label'        => array( 'Round 2' ),
        );
    }

    #[DataProvider( 'invalid_values' )]
    public function test_invalid_values_throw( string $value ): void {
        $this->expectException( InvalidArgumentException::class );
        Season_Identifier::from_string( $value );
    }

    public function test_round_bounds_are_enforced(): void {
        self::assertSame( 999, Season_Identifier::from_round( 999 )->get_round() );
        $this->expectException( InvalidArgumentException::class );
        Season_Identifier::from_round( 1000 );
    }
}
