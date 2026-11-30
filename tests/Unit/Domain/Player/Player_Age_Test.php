<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Player;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Player\Player_Age;

final class Player_Age_Test extends TestCase {

    public function test_calculate_returns_zero_for_null_or_empty_input(): void {
        $this->assertSame( 0, Player_Age::calculate( null ) );
        $this->assertSame( 0, Player_Age::calculate( '' ) );
        $this->assertSame( 0, Player_Age::calculate( '   ' ) );
    }

    public function test_calculate_returns_zero_for_non_numeric_input(): void {
        $this->assertSame( 0, Player_Age::calculate( 'invalid' ) );
        $this->assertSame( 0, Player_Age::calculate( 'abc1990' ) );
        $this->assertSame( 0, Player_Age::calculate( '15/05/1990' ) );
    }

    public function test_calculate_with_integer_year_and_default_current_year(): void {
        $current_year = (int) gmdate( 'Y' );
        $this->assertSame( $current_year - 1995, Player_Age::calculate( 1995 ) );
    }

    public function test_calculate_with_numeric_string_year(): void {
        $current_year = (int) gmdate( 'Y' );
        $this->assertSame( $current_year - 2000, Player_Age::calculate( '2000' ) );
    }

    public function test_calculate_with_custom_as_of_year_integer(): void {
        $this->assertSame( 30, Player_Age::calculate( 1995, 2025 ) );
        $this->assertSame( 30, Player_Age::calculate( '1995', 2025 ) );
    }

    public function test_calculate_with_custom_as_of_year_string(): void {
        $this->assertSame( 25, Player_Age::calculate( 2000, '2025' ) );
    }

    public function test_calculate_with_custom_as_of_date_string(): void {
        $this->assertSame( 35, Player_Age::calculate( 1990, '2025-08-15' ) );
        $this->assertSame( 35, Player_Age::calculate( '1990', '2025-12-31 23:59:59' ) );
    }

    public function test_calculate_future_birth_year_returns_negative_without_clamping(): void {
        $this->assertSame( -5, Player_Age::calculate( 2030, 2025 ) );
        $this->assertSame( -2, Player_Age::calculate( '2028', '2026-01-01' ) );
    }
}
