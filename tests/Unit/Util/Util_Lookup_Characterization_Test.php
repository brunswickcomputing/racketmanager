<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Util;

use PHPUnit\Framework\TestCase;
use Racketmanager\Util\Util_Lookup;

final class Util_Lookup_Characterization_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_get_match_days_preserves_legacy_output(): void {
        $days = Util_Lookup::get_match_days();

        $this->assertCount( 7, $days );
        $this->assertSame(
            [
                '0' => 'Monday',
                '1' => 'Tuesday',
                '2' => 'Wednesday',
                '3' => 'Thursday',
                '4' => 'Friday',
                '5' => 'Saturday',
                '6' => 'Sunday',
            ],
            $days
        );
    }

    public function test_get_match_day_preserves_legacy_output(): void {
        $this->assertSame( 'Monday', Util_Lookup::get_match_day( '0' ) );
        $this->assertSame( 'Tuesday', Util_Lookup::get_match_day( '1' ) );
        $this->assertSame( 'Wednesday', Util_Lookup::get_match_day( '2' ) );
        $this->assertSame( 'Thursday', Util_Lookup::get_match_day( '3' ) );
        $this->assertSame( 'Friday', Util_Lookup::get_match_day( '4' ) );
        $this->assertSame( 'Saturday', Util_Lookup::get_match_day( '5' ) );
        $this->assertSame( 'Sunday', Util_Lookup::get_match_day( '6' ) );
        $this->assertSame( 'Unknown', Util_Lookup::get_match_day( '7' ) );
        $this->assertSame( 'Unknown', Util_Lookup::get_match_day( '-1' ) );
    }

    public function test_get_match_day_unusual_inputs_faithfully_reflect_legacy_strict_types_behavior(): void {
        foreach ( [ '', 'abc', '01', '1.5', ' 1' ] as $unusual ) {
            try {
                // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                @Util_Lookup::get_match_day( $unusual );
                $this->fail( "Expected TypeError for input '{$unusual}'" );
            } catch ( \TypeError $e ) {
                $this->assertStringContainsString( 'Return value must be of type string, null returned', $e->getMessage() );
            }
        }
    }

    public function test_get_match_day_number_preserves_legacy_output(): void {
        $this->assertSame( 0, Util_Lookup::get_match_day_number( 'Monday' ) );
        $this->assertSame( 1, Util_Lookup::get_match_day_number( 'Tuesday' ) );
        $this->assertSame( 2, Util_Lookup::get_match_day_number( 'Wednesday' ) );
        $this->assertSame( 3, Util_Lookup::get_match_day_number( 'Thursday' ) );
        $this->assertSame( 4, Util_Lookup::get_match_day_number( 'Friday' ) );
        $this->assertSame( 5, Util_Lookup::get_match_day_number( 'Saturday' ) );
        $this->assertSame( 6, Util_Lookup::get_match_day_number( 'Sunday' ) );
        $this->assertSame( 0, Util_Lookup::get_match_day_number( 'Unknown' ) );
        $this->assertSame( 0, Util_Lookup::get_match_day_number( '' ) );
        $this->assertSame( 0, Util_Lookup::get_match_day_number( 'tuesday' ) );
    }

    public function test_get_match_types_preserves_legacy_output(): void {
        $types = Util_Lookup::get_match_types();

        $this->assertSame(
            [
                'S' => 'Singles',
                'D' => 'Doubles',
            ],
            $types
        );
    }

    public function test_get_match_type_preserves_legacy_output(): void {
        $this->assertSame( 'Singles', Util_Lookup::get_match_type( 'S' ) );
        $this->assertSame( 'Doubles', Util_Lookup::get_match_type( 'D' ) );
        $this->assertFalse( Util_Lookup::get_match_type( 'Unknown' ) );
        $this->assertFalse( Util_Lookup::get_match_type( '' ) );
    }

    public function test_get_match_type_key_preserves_legacy_output(): void {
        $this->assertSame( 'S', Util_Lookup::get_match_type_key( 'Singles' ) );
        $this->assertSame( 'D', Util_Lookup::get_match_type_key( 'Doubles' ) );
        $this->assertFalse( Util_Lookup::get_match_type_key( 'singles' ) );
        $this->assertFalse( Util_Lookup::get_match_type_key( 'Unknown' ) );
        $this->assertFalse( Util_Lookup::get_match_type_key( '' ) );
    }

    public function test_get_standing_statuses_preserves_legacy_output(): void {
        $statuses = Util_Lookup::get_standing_statuses();

        $this->assertArrayHasKey( 'C', $statuses );
        $this->assertArrayHasKey( 'P1', $statuses );
        $this->assertArrayHasKey( 'P2', $statuses );
        $this->assertArrayHasKey( 'P3', $statuses );
        $this->assertArrayHasKey( 'P4', $statuses );
        $this->assertArrayHasKey( 'W1', $statuses );
        $this->assertArrayHasKey( 'W2', $statuses );
        $this->assertArrayHasKey( 'W3', $statuses );
        $this->assertArrayHasKey( 'RB', $statuses );
        $this->assertArrayHasKey( 'R2', $statuses );
        $this->assertArrayHasKey( 'RQ', $statuses );
        $this->assertArrayHasKey( 'RT', $statuses );
        $this->assertArrayHasKey( 'BT', $statuses );
        $this->assertArrayHasKey( 'NT', $statuses );
        $this->assertArrayHasKey( 'W', $statuses );
        $this->assertArrayHasKey( '+', $statuses );
        $this->assertArrayHasKey( '-', $statuses );
        $this->assertArrayHasKey( '=', $statuses );

        $this->assertSame( 'Champions', $statuses['C'] );
        $this->assertSame( 'Withdrawn', $statuses['W'] );
        $this->assertSame( 'Move up', $statuses['+'] );
        $this->assertSame( 'Move down', $statuses['-'] );
        $this->assertSame( 'No movement', $statuses['='] );
    }

    public function test_get_standing_status_preserves_legacy_output(): void {
        $this->assertSame( 'Champions', Util_Lookup::get_standing_status( 'C' ) );
        $this->assertSame( 'Promoted in first place', Util_Lookup::get_standing_status( 'P1' ) );
        $this->assertSame( 'Withdrawn', Util_Lookup::get_standing_status( 'W' ) );
        $this->assertSame( 'Move up', Util_Lookup::get_standing_status( '+' ) );
        $this->assertSame( 'Unknown', Util_Lookup::get_standing_status( null ) );
        $this->assertSame( 'Unknown', Util_Lookup::get_standing_status( '' ) );
        $this->assertSame( 'Unknown', Util_Lookup::get_standing_status( 'NONEXISTENT' ) );
    }

    public function test_lookup_translation_preserves_translated_fallbacks_lists_and_reverse_searches(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'xx_' . $text : $text;

        $this->assertSame( 'xx_Unknown', Util_Lookup::get_standing_status( 'ZZ' ) );
        $this->assertSame( 'xx_Unknown', Util_Lookup::get_match_day( '7' ) );
        $this->assertSame( 'xx_Monday', Util_Lookup::get_match_days()['0'] );
        $this->assertSame( 'xx_Tuesday', Util_Lookup::get_match_days()['1'] );
        $this->assertSame( 'xx_Singles', Util_Lookup::get_match_types()['S'] );
        $this->assertSame( 'xx_Champions', Util_Lookup::get_standing_statuses()['C'] );
        $this->assertSame( 1, Util_Lookup::get_match_day_number( 'xx_Tuesday' ) );
        $this->assertSame( 0, Util_Lookup::get_match_day_number( 'Tuesday' ) );
    }

    public function test_get_number_of_seeds_preserves_legacy_output(): void {
        $this->assertSame( 0, Util_Lookup::get_number_of_seeds( null ) );
        $this->assertSame( 0, Util_Lookup::get_number_of_seeds( 0 ) );
        $this->assertSame( 2, Util_Lookup::get_number_of_seeds( -5 ) );
        $this->assertSame( 2, Util_Lookup::get_number_of_seeds( 10 ) );
        $this->assertSame( 4, Util_Lookup::get_number_of_seeds( 20 ) );
        $this->assertSame( 8, Util_Lookup::get_number_of_seeds( 40 ) );
        $this->assertSame( 16, Util_Lookup::get_number_of_seeds( 80 ) );
        $this->assertSame( 32, Util_Lookup::get_number_of_seeds( 132 ) );
        $this->assertSame( 0, Util_Lookup::get_number_of_seeds( 133 ) );
    }
}
