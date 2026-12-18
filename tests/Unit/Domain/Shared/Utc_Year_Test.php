<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Shared;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Shared\Utc_Year;
use Racketmanager\Tests\Support\Fixed_Clock;

final class Utc_Year_Test extends TestCase {
	public function test_uses_utc_year_before_utc_new_year(): void {
		$clock = new Fixed_Clock( '2027-01-01 00:30:00', 'Europe/Paris' );
		$this->assertSame( 2026, Utc_Year::of( $clock->now() ) );
	}

	public function test_uses_utc_year_after_utc_new_year(): void {
		$clock = new Fixed_Clock( '2027-01-01 00:30:00', 'UTC' );
		$this->assertSame( 2027, Utc_Year::of( $clock->now() ) );
	}
}
