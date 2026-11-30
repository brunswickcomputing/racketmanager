<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Shared;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Shared\Date_Util;

final class Date_Util_Test extends TestCase {

    public function test_amend_date_adds_days(): void {
        $this->assertSame( '2026-11-10', Date_Util::amend_date( '2026-11-05', 5 ) );
    }

    public function test_amend_date_subtracts_days(): void {
        $this->assertSame( '2026-10-29', Date_Util::amend_date( '2026-11-05', 7, '-' ) );
    }

    public function test_amend_date_with_weeks(): void {
        $this->assertSame( '2026-11-19', Date_Util::amend_date( '2026-11-05', 2, '+', 'week' ) );
    }

    public function test_amend_date_preserves_time_format_when_colon_present(): void {
        $this->assertSame( '2026-11-06 14:30:00', Date_Util::amend_date( '2026-11-05 14:30:00', 1 ) );
    }

    public function test_amend_date_supports_various_timeframes_and_time_formats(): void {
        $this->assertSame( '2026-05-22', Date_Util::amend_date( '2026-05-15', 7, '+', 'days' ) );
        $this->assertSame( '2026-05-01', Date_Util::amend_date( '2026-05-15', 2, '-', 'weeks' ) );
        $this->assertSame( '2026-05-29 19:30:00', Date_Util::amend_date( '2026-05-15 19:30:00', 2, '+', 'weeks' ) );
        $this->assertSame( '2026-05-16 19:30:00', Date_Util::amend_date( '2026-05-15 19:30', 1, '+', 'day' ) );
    }

    public function test_amend_date_returns_original_when_empty_date_or_zero_adjustment(): void {
        $this->assertSame( '', Date_Util::amend_date( '', 5 ) );
        $this->assertSame( '2026-11-05', Date_Util::amend_date( '2026-11-05', 0 ) );
    }

    public function test_amend_date_throws_type_error_for_invalid_date(): void {
        $this->expectException( \TypeError::class );
        Date_Util::amend_date( 'garbage', 5 );
    }

    public function test_format_date_formats_valid_date(): void {
        $this->assertSame( '15 May 2026', Date_Util::format_date( '2026-05-15' ) );
    }

    public function test_format_date_with_custom_format(): void {
        $this->assertSame( '2026-05-15 14:30', Date_Util::format_date( '2026-05-15 14:30:00', 'Y-m-d H:i' ) );
    }

    public function test_format_date_returns_na_for_empty_inputs(): void {
        $this->assertSame( 'N/A', Date_Util::format_date( null ) );
        $this->assertSame( 'N/A', Date_Util::format_date( '' ) );
        $this->assertSame( 'N/A', Date_Util::format_date( '   ' ) );
    }

    public function test_format_date_returns_na_for_zero_dates(): void {
        $this->assertSame( 'N/A', Date_Util::format_date( '0000-00-00' ) );
        $this->assertSame( 'N/A', Date_Util::format_date( '0000-00-00 00:00:00' ) );
    }

    public function test_format_date_returns_na_for_invalid_date_strings(): void {
        $this->assertSame( 'N/A', Date_Util::format_date( 'invalid-date' ) );
        $this->assertSame( 'N/A', Date_Util::format_date( 'garbage' ) );
    }

    public function test_format_date_uses_translator_for_na(): void {
        $translator = static fn( string $text, string $domain ): string => 'racketmanager' === $domain && 'N/A' === $text ? 'Non applicable' : $text;

        $this->assertSame( 'Non applicable', Date_Util::format_date( null, 'j M Y', $translator ) );
        $this->assertSame( 'Non applicable', Date_Util::format_date( 'invalid', 'j M Y', $translator ) );
        $this->assertSame( '15 May 2026', Date_Util::format_date( '2026-05-15', 'j M Y', $translator ) );
    }
}
