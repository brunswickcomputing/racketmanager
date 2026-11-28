<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Value_Objects;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Value_Objects\Season;

/**
 * @covers \Racketmanager\Domain\Value_Objects\Season
 */
final class Season_Test extends TestCase {

    public function test_single_year_season(): void {
        $season = Season::from_string( '2025' );

        self::assertSame( 2025, $season->get_start_year() );
        self::assertNull( $season->get_end_year() );
        self::assertFalse( $season->is_multi_year() );
        self::assertSame( '2025', $season->to_string() );
        self::assertSame( '2025', (string) $season );
        self::assertSame( '2025', $season->jsonSerialize() );
    }

    public function test_multi_year_season_canonicalization(): void {
        $season_hyphen = Season::from_string( '2025-2026' );
        $season_slash  = Season::from_string( '2025/2026' );
        $season_short  = Season::from_string( '2025-26' );
        $season_spaces = Season::from_string( ' 2025 / 2026 ' );

        self::assertSame( '2025-2026', $season_hyphen->to_string() );
        self::assertSame( '2025-2026', $season_slash->to_string() );
        self::assertSame( '2025-2026', $season_short->to_string() );
        self::assertSame( '2025-2026', $season_spaces->to_string() );

        self::assertTrue( $season_hyphen->equals( $season_slash ) );
        self::assertTrue( $season_hyphen->equals( $season_short ) );

        self::assertSame( 2025, $season_hyphen->get_start_year() );
        self::assertSame( 2026, $season_hyphen->get_end_year() );
        self::assertTrue( $season_hyphen->is_multi_year() );
    }

    public function test_century_wrap_short_year(): void {
        $season = Season::from_string( '1999-00' );
        self::assertSame( 1999, $season->get_start_year() );
        self::assertSame( 2000, $season->get_end_year() );
        self::assertSame( '1999-2000', $season->to_string() );
    }

    public function test_from_years(): void {
        $single = Season::from_years( 2025 );
        self::assertSame( '2025', $single->to_string() );
        self::assertFalse( $single->is_multi_year() );

        $multi = Season::from_years( 2025, 2026 );
        self::assertSame( '2025-2026', $multi->to_string() );
        self::assertTrue( $multi->is_multi_year() );
    }

    public function test_from_years_rejects_backward_or_same_year(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'must be greater than start year' );
        Season::from_years( 2026, 2025 );
    }

    public function test_from_years_rejects_same_year(): void {
        $this->expectException( InvalidArgumentException::class );
        Season::from_years( 2025, 2025 );
    }

    public function test_from_years_rejects_invalid_years(): void {
        $this->expectException( InvalidArgumentException::class );
        Season::from_years( 999 );
    }

    public function test_from_years_rejects_invalid_end_year(): void {
        $this->expectException( InvalidArgumentException::class );
        Season::from_years( 2025, 10000 );
    }

    public function test_empty_string_throws_exception(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'cannot be empty' );
        Season::from_string( '   ' );
    }

    public function test_invalid_string_format_throws_exception(): void {
        $this->expectException( InvalidArgumentException::class );
        Season::from_string( 'not-a-season' );
    }

    public function test_backward_years_in_string_throws_exception(): void {
        $this->expectException( InvalidArgumentException::class );
        Season::from_string( '2026-2025' );
    }

    public function test_backward_short_year_in_string_throws_exception(): void {
        $this->expectException( InvalidArgumentException::class );
        Season::from_string( '2025-24' );
    }

    public function test_zero_padded_year_throws_exception(): void {
        $this->expectException( InvalidArgumentException::class );
        Season::from_string( '0999' );
    }

    public function test_zero_year_throws_exception(): void {
        $this->expectException( InvalidArgumentException::class );
        Season::from_string( '0000' );
    }

    public function test_multi_year_span_exceeded_throws_exception(): void {
        $this->expectException( InvalidArgumentException::class );
        Season::from_string( '2025-2030' );
    }

    public function test_temporal_ordering(): void {
        $s1 = Season::from_string( '2024' );
        $s2 = Season::from_string( '2025' );
        $s3 = Season::from_string( '2025-2026' );
        $s4 = Season::from_string( '2026-2027' );

        self::assertTrue( $s1->is_before( $s2 ) );
        self::assertTrue( $s2->is_before( $s3 ) );
        self::assertTrue( $s3->is_before( $s4 ) );

        self::assertTrue( $s4->is_after( $s3 ) );
        self::assertTrue( $s3->is_after( $s2 ) );
        self::assertTrue( $s2->is_after( $s1 ) );

        self::assertLessThan( 0, $s1->compare_to( $s2 ) );
        self::assertSame( 0, $s2->compare_to( Season::from_string( '2025' ) ) );
        self::assertGreaterThan( 0, $s4->compare_to( $s3 ) );
    }

    public function test_same_year_in_string_throws_exception(): void {
        $this->expectException( InvalidArgumentException::class );
        Season::from_string( '2025-2025' );
    }

    public function test_try_from(): void {
        self::assertNotNull( Season::try_from( '2025' ) );
        self::assertNotNull( Season::try_from( 2025 ) );
        self::assertNotNull( Season::try_from( '2025-2026' ) );

        $original = Season::from_string( '2025-2026' );
        self::assertSame( $original, Season::try_from( $original ) );

        self::assertNull( Season::try_from( 'invalid' ) );
        self::assertNull( Season::try_from( null ) );
        self::assertNull( Season::try_from( [] ) );
    }

    public function test_contains_year(): void {
        $single = Season::from_string( '2025' );
        self::assertTrue( $single->contains_year( 2025 ) );
        self::assertFalse( $single->contains_year( 2024 ) );
        self::assertFalse( $single->contains_year( 2026 ) );

        $multi = Season::from_string( '2025-2026' );
        self::assertTrue( $multi->contains_year( 2025 ) );
        self::assertTrue( $multi->contains_year( 2026 ) );
        self::assertFalse( $multi->contains_year( 2024 ) );
        self::assertFalse( $multi->contains_year( 2027 ) );
    }

    public function test_next_and_previous(): void {
        $single = Season::from_string( '2025' );
        self::assertSame( '2026', $single->next()->to_string() );
        self::assertSame( '2024', $single->previous()->to_string() );

        $multi = Season::from_string( '2025-2026' );
        self::assertSame( '2026-2027', $multi->next()->to_string() );
        self::assertSame( '2024-2025', $multi->previous()->to_string() );
    }

    public function test_equals(): void {
        $s1 = Season::from_string( '2025-2026' );
        $s2 = Season::from_years( 2025, 2026 );
        $s3 = Season::from_string( '2026-2027' );

        self::assertTrue( $s1->equals( $s2 ) );
        self::assertFalse( $s1->equals( $s3 ) );
    }

    public function test_boundary_years_parsing(): void {
        $min_year = Season::from_string( '1000' );
        self::assertSame( 1000, $min_year->get_start_year() );
        self::assertSame( '1000', $min_year->to_string() );

        $max_year = Season::from_string( '9999' );
        self::assertSame( 9999, $max_year->get_start_year() );
        self::assertSame( '9999', $max_year->to_string() );

        $min_multi = Season::from_string( '1000-1001' );
        self::assertSame( 1000, $min_multi->get_start_year() );
        self::assertSame( 1001, $min_multi->get_end_year() );

        $max_multi = Season::from_string( '9998-9999' );
        self::assertSame( 9998, $max_multi->get_start_year() );
        self::assertSame( 9999, $max_multi->get_end_year() );
    }

    public function test_boundary_rejects_out_of_range(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'must be a 4-digit positive integer between 1000 and 9999' );
        Season::from_years( 999 );
    }
}
