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

    public function test_amend_date_returns_original_when_empty_date_or_zero_adjustment(): void {
        $this->assertSame( '', Date_Util::amend_date( '', 5 ) );
        $this->assertSame( '2026-11-05', Date_Util::amend_date( '2026-11-05', 0 ) );
    }

    public function test_amend_date_throws_type_error_for_invalid_date(): void {
        $this->expectException( \TypeError::class );
        Date_Util::amend_date( 'garbage', 5 );
    }
}
