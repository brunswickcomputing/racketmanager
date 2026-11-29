<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Util;

use PHPUnit\Framework\TestCase;
use Racketmanager\Util\Util;
use stdClass;

/**
 * Characterization test for Util scoring rules and age validation methods.
 */
final class Util_Characterization_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_get_set_type_preserves_legacy_output(): void {
        $this->assertSame( 'TB', Util::get_set_type( 'TB' ) );
        $this->assertSame( 'MTB', Util::get_set_type( 'TBM', 'final', 3, 3 ) );
        $this->assertSame( 'TB', Util::get_set_type( 'TBM', 'final', 3, 1 ) );
        $this->assertSame( 'TB', Util::get_set_type( 'TBM', 'semi', 3, 3 ) );
        $this->assertSame( 'MTB', Util::get_set_type( 'TM', null, 3, 3 ) );
        $this->assertSame( 'TB', Util::get_set_type( 'TM', null, 3, 2 ) );
        $this->assertSame( 'fast4', Util::get_set_type( 'F4' ) );
        $this->assertSame( 'MTB', Util::get_set_type( 'FM', null, 3, 3 ) );
        $this->assertSame( 'fast4', Util::get_set_type( 'FM', null, 3, 1 ) );
        $this->assertSame( 'pro', Util::get_set_type( 'PR' ) );
        $this->assertSame( 'TB', Util::get_set_type( 'TP', null, 3, 1, 4, 4 ) );
        $this->assertSame( 'null', Util::get_set_type( 'TP', null, 3, 2, 4, 4 ) );
        $this->assertSame( 'MTB', Util::get_set_type( 'MP', null, 3, 1, 4, 4 ) );
        $this->assertSame( 'null', Util::get_set_type( 'MP', null, 3, 2, 4, 4 ) );
        $this->assertSame( 'MTB', Util::get_set_type( 'MPL', 'final', 3, 1, 4, 4, 1 ) );
        $this->assertSame( 'null', Util::get_set_type( 'MPL', 'final', 3, 2, 4, 4, 1 ) );
        $this->assertSame( 'null', Util::get_set_type( 'nonexistent' ) );
    }

    public function test_get_set_info_preserves_legacy_output(): void {
        $tb = Util::get_set_info( 'TB' );
        $this->assertSame( 'TB', $tb->set_type );
        $this->assertSame( 7, $tb->max_win );
        $this->assertSame( 6, $tb->min_win );
        $this->assertSame( 5, $tb->max_loss );
        $this->assertSame( 4, $tb->min_loss );
        $this->assertSame( 6, $tb->tiebreak_set );
        $this->assertTrue( $tb->tiebreak_allowed );
        $this->assertFalse( $tb->tiebreak_required );

        $mtb = Util::get_set_info( 'MTB' );
        $this->assertSame( 'MTB', $mtb->set_type );
        $this->assertSame( 99, $mtb->max_win );
        $this->assertSame( 10, $mtb->min_win );
        $this->assertNull( $mtb->tiebreak_set );
        $this->assertFalse( $mtb->tiebreak_allowed );

        $fast4 = Util::get_set_info( 'fast4' );
        $this->assertSame( 'fast4', $fast4->set_type );
        $this->assertSame( 4, $fast4->max_win );
        $this->assertSame( 4, $fast4->min_win );
        $this->assertSame( 3, $fast4->tiebreak_set );
        $this->assertTrue( $fast4->tiebreak_allowed );

        $standard = Util::get_set_info( 'standard' );
        $this->assertSame( 'standard', $standard->set_type );
        $this->assertSame( 99, $standard->max_win );
        $this->assertSame( 6, $standard->min_win );
        $this->assertFalse( $standard->tiebreak_allowed );

        $pro = Util::get_set_info( 'pro' );
        $this->assertSame( 'pro', $pro->set_type );
        $this->assertSame( 9, $pro->max_win );
        $this->assertSame( 8, $pro->min_win );
        $this->assertSame( 7, $pro->tiebreak_set );
        $this->assertTrue( $pro->tiebreak_allowed );

        $invalid = Util::get_set_info( 'other' );
        $this->assertSame( 0, $invalid->max_win );
        $this->assertSame( 0, $invalid->min_win );
    }

    public function test_check_age_within_limit_preserves_legacy_output(): void {
        // Missing player age
        $empty_check = Util::check_age_within_limit( null, 18, 'M', null );
        $this->assertFalse( $empty_check->valid );
        $this->assertNull( $empty_check->msg );

        $zero_check = Util::check_age_within_limit( 0, 18, 'M', null );
        $this->assertFalse( $zero_check->valid );
        $this->assertNull( $zero_check->msg );

        // Junior: valid
        $junior_valid = Util::check_age_within_limit( 16, 18, 'M', null );
        $this->assertTrue( $junior_valid->valid );
        $this->assertNull( $junior_valid->msg );

        // Junior: invalid (exceeds limit)
        $junior_invalid = Util::check_age_within_limit( 19, 18, 'M', null );
        $this->assertFalse( $junior_invalid->valid );
        $this->assertSame( 'player age (19) greater than event age limit (18)', $junior_invalid->msg );

        // Senior without offset: valid
        $senior_valid = Util::check_age_within_limit( 40, 40, 'M', null );
        $this->assertTrue( $senior_valid->valid );
        $this->assertNull( $senior_valid->msg );

        // Senior without offset: invalid
        $senior_invalid = Util::check_age_within_limit( 35, 40, 'M', null );
        $this->assertFalse( $senior_invalid->valid );
        $this->assertSame( 'player age (35) less than event age limit (40)', $senior_invalid->msg );

        // Senior with female offset
        $senior_f_valid = Util::check_age_within_limit( 36, 40, 'F', 5 );
        $this->assertTrue( $senior_f_valid->valid );
        $this->assertNull( $senior_f_valid->msg );

        $senior_f_invalid = Util::check_age_within_limit( 34, 40, 'F', 5 );
        $this->assertFalse( $senior_f_invalid->valid );
        $this->assertSame( 'player age (34) less than event age limit (35)', $senior_f_invalid->msg );
    }

    public function test_check_age_within_limit_uses_translation(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'translated: ' . $text : $text;

        $junior_invalid = Util::check_age_within_limit( 19, 18, 'M', null );
        $this->assertSame( 'translated: player age (19) greater than event age limit (18)', $junior_invalid->msg );

        $senior_invalid = Util::check_age_within_limit( 35, 40, 'M', null );
        $this->assertSame( 'translated: player age (35) less than event age limit (40)', $senior_invalid->msg );
    }

    public function test_check_age_within_limit_returns_exact_legacy_shape(): void {
        $results = [
            Util::check_age_within_limit( null, 18, 'M', null ),
            Util::check_age_within_limit( 16, 18, 'M', null ),
            Util::check_age_within_limit( 19, 18, 'M', null ),
            Util::check_age_within_limit( 34, 40, 'F', 5 ),
        ];

        foreach ( $results as $result ) {
            $this->assertInstanceOf( stdClass::class, $result );
            $this->assertSame( [ 'valid', 'msg' ], array_keys( get_object_vars( $result ) ) );
        }
    }
}
