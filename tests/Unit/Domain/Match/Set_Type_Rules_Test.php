<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Match;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Match\Set_Type_Rules;

/**
 * Unit test for Set_Type_Rules domain rules.
 */
final class Set_Type_Rules_Test extends TestCase {

    public function test_rules_returns_all_expected_scoring_rules(): void {
        $rules = Set_Type_Rules::rules();

        $this->assertCount( 10, $rules );
        $this->assertSame( 'Fast 4', $rules['F4'] );
        $this->assertSame( 'Fast 4 with match tie break', $rules['FM'] );
        $this->assertSame( 'Pro', $rules['PR'] );
        $this->assertSame( 'Tie break', $rules['TB'] );
        $this->assertSame( 'Tie break with match tie break in final', $rules['TBM'] );
        $this->assertSame( 'Tie break with match tie break', $rules['TM'] );
        $this->assertSame( 'Tie break with tie break playoff', $rules['TP'] );
        $this->assertSame( 'Tie break with match tie break playoff', $rules['MP'] );
        $this->assertSame( 'Tie break with match tie break playoff in 2nd Leg', $rules['MPL'] );
        $this->assertSame( 'Match tie break', $rules['MTB'] );
    }

    public function test_rule_returns_correct_label_or_null(): void {
        $this->assertSame( 'Tie break', Set_Type_Rules::rule( 'TB' ) );
        $this->assertSame( 'Fast 4', Set_Type_Rules::rule( 'F4' ) );
        $this->assertSame( 'Match tie break', Set_Type_Rules::rule( 'MTB' ) );
        $this->assertNull( Set_Type_Rules::rule( 'UNKNOWN' ) );
    }

    public function test_type_mtb_scoring(): void {
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'MTB' ) );
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'MTB', 'final', 3, 1 ) );
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'MTB', 'final', 3, 3 ) );
    }

    public function test_type_tb_scoring(): void {
        $this->assertSame( 'TB', Set_Type_Rules::type( 'TB' ) );
        $this->assertSame( 'TB', Set_Type_Rules::type( 'TB', 'final', 3, 3 ) );
    }

    public function test_type_tbm_scoring(): void {
        $this->assertSame( 'TB', Set_Type_Rules::type( 'TBM', 'semi', 3, 3 ) );
        $this->assertSame( 'TB', Set_Type_Rules::type( 'TBM', 'final', 3, 2 ) );
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'TBM', 'final', 3, 3 ) );
    }

    public function test_type_tm_scoring(): void {
        $this->assertSame( 'TB', Set_Type_Rules::type( 'TM', 'semi', 3, 1 ) );
        $this->assertSame( 'TB', Set_Type_Rules::type( 'TM', 'semi', 3, 2 ) );
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'TM', 'semi', 3, 3 ) );
    }

    public function test_type_f4_scoring(): void {
        $this->assertSame( 'fast4', Set_Type_Rules::type( 'F4' ) );
    }

    public function test_type_fm_scoring(): void {
        $this->assertSame( 'fast4', Set_Type_Rules::type( 'FM', null, 3, 1 ) );
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'FM', null, 3, 3 ) );
    }

    public function test_type_pr_scoring(): void {
        $this->assertSame( 'pro', Set_Type_Rules::type( 'PR' ) );
    }

    public function test_type_tp_scoring(): void {
        $this->assertSame( 'TB', Set_Type_Rules::type( 'TP', null, 3, 1, 1, 4 ) );
        $this->assertSame( 'TB', Set_Type_Rules::type( 'TP', null, 3, 1, 4, 4 ) );
        $this->assertSame( 'null', Set_Type_Rules::type( 'TP', null, 3, 2, 4, 4 ) );
    }

    public function test_type_mp_scoring(): void {
        // Standard rubber (not last rubber):
        $this->assertSame( 'TB', Set_Type_Rules::type( 'MP', null, 3, 1, 1, 4 ) );
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'MP', null, 3, 3, 1, 4 ) );

        // Last rubber:
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'MP', null, 3, 1, 4, 4 ) );
        $this->assertSame( 'null', Set_Type_Rules::type( 'MP', null, 3, 2, 4, 4 ) );
    }

    public function test_type_mpl_scoring(): void {
        // Leg 1, round not final:
        $this->assertSame( 'TB', Set_Type_Rules::type( 'MPL', 'semi', 3, 1, 4, 4, 1 ) );
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'MPL', 'semi', 3, 3, 4, 4, 1 ) );

        // Leg 2, last rubber:
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'MPL', 'semi', 3, 1, 4, 4, 2 ) );
        $this->assertSame( 'null', Set_Type_Rules::type( 'MPL', 'semi', 3, 2, 4, 4, 2 ) );

        // Final round, last rubber:
        $this->assertSame( 'MTB', Set_Type_Rules::type( 'MPL', 'final', 3, 1, 4, 4, 1 ) );
        $this->assertSame( 'null', Set_Type_Rules::type( 'MPL', 'final', 3, 2, 4, 4, 1 ) );
    }

    public function test_type_unrecognized_scoring(): void {
        $this->assertSame( 'null', Set_Type_Rules::type( 'UNKNOWN' ) );
        $this->assertSame( 'null', Set_Type_Rules::type( 'nonexistent' ) );
    }

    public function test_info_for_all_set_types(): void {
        $tb = Set_Type_Rules::info( 'TB' );
        $this->assertSame( 'TB', $tb->set_type );
        $this->assertSame( 7, $tb->max_win );
        $this->assertSame( 6, $tb->min_win );
        $this->assertSame( 5, $tb->max_loss );
        $this->assertSame( 4, $tb->min_loss );
        $this->assertSame( 6, $tb->tiebreak_set );
        $this->assertTrue( $tb->tiebreak_allowed );
        $this->assertFalse( $tb->tiebreak_required );

        $mtb = Set_Type_Rules::info( 'MTB' );
        $this->assertSame( 'MTB', $mtb->set_type );
        $this->assertSame( 99, $mtb->max_win );
        $this->assertSame( 10, $mtb->min_win );
        $this->assertSame( 97, $mtb->max_loss );
        $this->assertSame( 8, $mtb->min_loss );
        $this->assertNull( $mtb->tiebreak_set );
        $this->assertFalse( $mtb->tiebreak_allowed );

        $fast4 = Set_Type_Rules::info( 'fast4' );
        $this->assertSame( 'fast4', $fast4->set_type );
        $this->assertSame( 4, $fast4->max_win );
        $this->assertSame( 4, $fast4->min_win );
        $this->assertSame( 2, $fast4->max_loss );
        $this->assertSame( 2, $fast4->min_loss );
        $this->assertSame( 3, $fast4->tiebreak_set );
        $this->assertTrue( $fast4->tiebreak_allowed );

        $standard = Set_Type_Rules::info( 'standard' );
        $this->assertSame( 'standard', $standard->set_type );
        $this->assertSame( 99, $standard->max_win );
        $this->assertSame( 6, $standard->min_win );
        $this->assertFalse( $standard->tiebreak_allowed );

        $pro = Set_Type_Rules::info( 'pro' );
        $this->assertSame( 'pro', $pro->set_type );
        $this->assertSame( 9, $pro->max_win );
        $this->assertSame( 8, $pro->min_win );
        $this->assertSame( 7, $pro->tiebreak_set );
        $this->assertTrue( $pro->tiebreak_allowed );

        $unknown = Set_Type_Rules::info( 'unknown' );
        $this->assertSame( 0, $unknown->max_win );
        $this->assertSame( 0, $unknown->min_win );
        $this->assertFalse( $unknown->tiebreak_allowed );

        $other = Set_Type_Rules::info( 'other' );
        $this->assertSame( 0, $other->max_win );
        $this->assertSame( 0, $other->min_win );
        $this->assertFalse( $other->tiebreak_allowed );
    }
}
