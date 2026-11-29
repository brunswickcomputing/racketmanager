<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Event;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Event\Age_Limit_Lookup;

/**
 * Unit test for Age_Limit_Lookup.
 */
final class Age_Limit_Lookup_Test extends TestCase {

    public function test_for_range_null_returns_all_limits(): void {
        $limits = Age_Limit_Lookup::for_range( null );

        // 1 open + 9 junior + 12 senior = 22 limits
        $this->assertCount( 22, $limits );
        $this->assertArrayHasKey( 'open', $limits );
        $this->assertArrayHasKey( '8', $limits );
        $this->assertArrayHasKey( '21', $limits );
        $this->assertArrayHasKey( '30', $limits );
        $this->assertArrayHasKey( '85', $limits );
        $this->assertSame( 'Open', $limits['open'] );
        $this->assertSame( 'Under 18', $limits['18'] );
        $this->assertSame( 'Over 40', $limits['40'] );
    }

    public function test_for_range_open_returns_only_open(): void {
        $limits = Age_Limit_Lookup::for_range( 'open' );

        $this->assertCount( 1, $limits );
        $this->assertSame( [ 'open' => 'Open' ], $limits );
    }

    public function test_for_range_junior_returns_only_junior_limits(): void {
        $limits = Age_Limit_Lookup::for_range( 'junior' );

        $this->assertCount( 9, $limits );
        $this->assertSame( 'Under 8', $limits['8'] );
        $this->assertSame( 'Under 21', $limits['21'] );
        $this->assertArrayNotHasKey( 'open', $limits );
        $this->assertArrayNotHasKey( '30', $limits );
    }

    public function test_for_range_senior_returns_only_senior_limits(): void {
        $limits = Age_Limit_Lookup::for_range( 'senior' );

        $this->assertCount( 12, $limits );
        $this->assertSame( 'Over 30', $limits['30'] );
        $this->assertSame( 'Over 85', $limits['85'] );
        $this->assertArrayNotHasKey( 'open', $limits );
        $this->assertArrayNotHasKey( '18', $limits );
    }

    public function test_all_returns_same_as_for_range_null(): void {
        $this->assertSame( Age_Limit_Lookup::for_range( null ), Age_Limit_Lookup::all() );
    }

    public function test_label_returns_correct_label_or_open_fallback(): void {
        $this->assertSame( 'Under 14', Age_Limit_Lookup::label( '14' ) );
        $this->assertSame( 'Over 50', Age_Limit_Lookup::label( '50' ) );
        $this->assertSame( 'Open', Age_Limit_Lookup::label( 'open' ) );
        $this->assertSame( 'Open', Age_Limit_Lookup::label( 'nonexistent' ) );
        $this->assertSame( 'Open', Age_Limit_Lookup::label( null ) );
    }

    public function test_groups_returns_all_groups(): void {
        $groups = Age_Limit_Lookup::groups();

        $this->assertSame(
            [
                'open'   => 'Open',
                'junior' => 'Junior',
                'senior' => 'Senior',
            ],
            $groups
        );
    }

    public function test_group_label_returns_label_or_false(): void {
        $this->assertSame( 'Open', Age_Limit_Lookup::group_label( 'open' ) );
        $this->assertSame( 'Junior', Age_Limit_Lookup::group_label( 'junior' ) );
        $this->assertSame( 'Senior', Age_Limit_Lookup::group_label( 'senior' ) );
        $this->assertFalse( Age_Limit_Lookup::group_label( 'invalid' ) );
        $this->assertFalse( Age_Limit_Lookup::group_label( null ) );
    }
}
