<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Util;

use PHPUnit\Framework\TestCase;
use Racketmanager\Util\Util_Lookup;

/**
 * Characterization test for Util_Lookup scoring types, event grades, and age limits/groups.
 */
final class Util_Lookup_Scoring_And_Age_Characterization_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_get_scoring_types_preserves_legacy_output(): void {
        $scoring_types = Util_Lookup::get_scoring_types();

        $this->assertCount( 9, $scoring_types );
        $this->assertSame( 'Fast 4', $scoring_types['F4'] );
        $this->assertSame( 'Fast 4 with match tie break', $scoring_types['FM'] );
        $this->assertSame( 'Pro', $scoring_types['PR'] );
        $this->assertSame( 'Tie break', $scoring_types['TB'] );
        $this->assertSame( 'Tie break with match tie break in final', $scoring_types['TBM'] );
        $this->assertSame( 'Tie break with match tie break', $scoring_types['TM'] );
        $this->assertSame( 'Tie break with tie break playoff', $scoring_types['TP'] );
        $this->assertSame( 'Tie break with match tie break playoff', $scoring_types['MP'] );
        $this->assertSame( 'Tie break with match tie break playoff in 2nd Leg', $scoring_types['MPL'] );
    }

    public function test_get_event_grades_preserves_legacy_output(): void {
        $grades = Util_Lookup::get_event_grades();

        $this->assertCount( 8, $grades );
        $this->assertSame( 'National', $grades['1'] );
        $this->assertSame( 'National', $grades['2'] );
        $this->assertSame( 'Regional', $grades['3'] );
        $this->assertSame( 'County', $grades['4'] );
        $this->assertSame( 'Local', $grades['5'] );
        $this->assertSame( 'Match plays', $grades['6'] );
        $this->assertSame( 'Internal', $grades['7'] );
        $this->assertSame( 'Ungraded', $grades['U'] );
    }

    public function test_get_age_limits_preserves_legacy_output(): void {
        $all_limits = Util_Lookup::get_age_limits();
        $this->assertCount( 22, $all_limits );
        $this->assertSame( 'Open', $all_limits['open'] );
        $this->assertSame( 'Under 8', $all_limits['8'] );
        $this->assertSame( 'Under 21', $all_limits['21'] );
        $this->assertSame( 'Over 30', $all_limits['30'] );
        $this->assertSame( 'Over 85', $all_limits['85'] );

        $open_limits = Util_Lookup::get_age_limits( 'open' );
        $this->assertSame( [ 'open' => 'Open' ], $open_limits );

        $junior_limits = Util_Lookup::get_age_limits( 'junior' );
        $this->assertCount( 9, $junior_limits );
        $this->assertSame( 'Under 18', $junior_limits['18'] );

        $senior_limits = Util_Lookup::get_age_limits( 'senior' );
        $this->assertCount( 12, $senior_limits );
        $this->assertSame( 'Over 40', $senior_limits['40'] );
    }

    public function test_get_age_limit_preserves_legacy_output(): void {
        $this->assertSame( 'Open', Util_Lookup::get_age_limit( 'open' ) );
        $this->assertSame( 'Under 18', Util_Lookup::get_age_limit( '18' ) );
        $this->assertSame( 'Over 50', Util_Lookup::get_age_limit( '50' ) );
        $this->assertSame( 'Open', Util_Lookup::get_age_limit( 'nonexistent' ) );
        $this->assertSame( 'Open', Util_Lookup::get_age_limit( null ) );
    }

    public function test_get_age_groups_preserves_legacy_output(): void {
        $groups = Util_Lookup::get_age_groups();

        $this->assertSame(
            [
                'open'   => 'Open',
                'junior' => 'Junior',
                'senior' => 'Senior',
            ],
            $groups
        );
    }

    public function test_get_age_group_preserves_legacy_output(): void {
        $this->assertSame( 'Open', Util_Lookup::get_age_group( 'open' ) );
        $this->assertSame( 'Junior', Util_Lookup::get_age_group( 'junior' ) );
        $this->assertSame( 'Senior', Util_Lookup::get_age_group( 'senior' ) );
    }

    public function test_translation_preserves_translated_lookups(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'xx_' . $text : $text;

        $this->assertSame( 'xx_Fast 4', Util_Lookup::get_scoring_types()['F4'] );
        $this->assertSame( 'xx_National', Util_Lookup::get_event_grades()['1'] );
        $this->assertSame( 'xx_Open', Util_Lookup::get_age_limits()['open'] );
        $this->assertSame( 'xx_Under 8', Util_Lookup::get_age_limits()['8'] );
        $this->assertSame( 'xx_Over 30', Util_Lookup::get_age_limits()['30'] );
        $this->assertSame( 'xx_Open', Util_Lookup::get_age_limit( 'nonexistent' ) );
        $this->assertSame( 'xx_Junior', Util_Lookup::get_age_groups()['junior'] );
    }
}
