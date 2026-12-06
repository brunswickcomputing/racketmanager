<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\DTO\Match;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Match\Set_Info_DTO;
use Racketmanager\Domain\Match\Set_Type_Rules;

class Set_Info_DTO_Test extends TestCase {

    public function test_set_type_rules_info_returns_typed_set_info_dto(): void {
        $standard = Set_Type_Rules::info( Set_Type_Rules::SET_TYPE_STANDARD );
        $this->assertInstanceOf( Set_Info_DTO::class, $standard );
        $this->assertSame( 'standard', $standard->set_type );
        $this->assertSame( 99, $standard->max_win );
        $this->assertSame( 6, $standard->min_win );
        $this->assertSame( 97, $standard->max_loss );
        $this->assertSame( 4, $standard->min_loss );
        $this->assertSame( 6, $standard->tiebreak_set );
        $this->assertFalse( $standard->tiebreak_allowed );
        $this->assertFalse( $standard->tiebreak_required );

        $tb = Set_Type_Rules::info( Set_Type_Rules::SET_TYPE_TB );
        $this->assertInstanceOf( Set_Info_DTO::class, $tb );
        $this->assertSame( 'TB', $tb->set_type );
        $this->assertSame( 7, $tb->max_win );
        $this->assertSame( 6, $tb->min_win );
        $this->assertSame( 5, $tb->max_loss );
        $this->assertSame( 4, $tb->min_loss );
        $this->assertSame( 6, $tb->tiebreak_set );
        $this->assertTrue( $tb->tiebreak_allowed );
        $this->assertFalse( $tb->tiebreak_required );

        $pro = Set_Type_Rules::info( Set_Type_Rules::SET_TYPE_PRO );
        $this->assertInstanceOf( Set_Info_DTO::class, $pro );
        $this->assertSame( 'pro', $pro->set_type );
        $this->assertSame( 9, $pro->max_win );
        $this->assertSame( 8, $pro->min_win );
        $this->assertSame( 7, $pro->max_loss );
        $this->assertSame( 6, $pro->min_loss );
        $this->assertSame( 7, $pro->tiebreak_set );
        $this->assertTrue( $pro->tiebreak_allowed );
        $this->assertFalse( $pro->tiebreak_required );

        $mtb = Set_Type_Rules::info( Set_Type_Rules::SET_TYPE_MTB );
        $this->assertInstanceOf( Set_Info_DTO::class, $mtb );
        $this->assertSame( 'MTB', $mtb->set_type );
        $this->assertSame( 99, $mtb->max_win );
        $this->assertSame( 10, $mtb->min_win );
        $this->assertSame( 97, $mtb->max_loss );
        $this->assertSame( 8, $mtb->min_loss );
        $this->assertNull( $mtb->tiebreak_set );
        $this->assertFalse( $mtb->tiebreak_allowed );
        $this->assertFalse( $mtb->tiebreak_required );

        $fast4 = Set_Type_Rules::info( Set_Type_Rules::SET_TYPE_FAST4 );
        $this->assertInstanceOf( Set_Info_DTO::class, $fast4 );
        $this->assertSame( 'fast4', $fast4->set_type );
        $this->assertSame( 4, $fast4->max_win );
        $this->assertSame( 4, $fast4->min_win );
        $this->assertSame( 2, $fast4->max_loss );
        $this->assertSame( 2, $fast4->min_loss );
        $this->assertSame( 3, $fast4->tiebreak_set );
        $this->assertTrue( $fast4->tiebreak_allowed );
        $this->assertFalse( $fast4->tiebreak_required );

        $null_type = Set_Type_Rules::info( Set_Type_Rules::SET_TYPE_NULL );
        $this->assertInstanceOf( Set_Info_DTO::class, $null_type );
        $this->assertSame( 'null', $null_type->set_type );
        $this->assertSame( 0, $null_type->max_win );
        $this->assertSame( 0, $null_type->min_win );
    }

    public function test_with_set_type_immutably_derives_new_instance(): void {
        $original = Set_Type_Rules::info( 'standard' );
        $derived  = $original->with_set_type( 'null' );

        $this->assertNotSame( $original, $derived );
        $this->assertSame( 'standard', $original->set_type );
        $this->assertSame( 'null', $derived->set_type );

        $this->assertSame( $original->max_win, $derived->max_win );
        $this->assertSame( $original->min_win, $derived->min_win );
        $this->assertSame( $original->max_loss, $derived->max_loss );
        $this->assertSame( $original->min_loss, $derived->min_loss );
        $this->assertSame( $original->tiebreak_set, $derived->tiebreak_set );
        $this->assertSame( $original->tiebreak_allowed, $derived->tiebreak_allowed );
        $this->assertSame( $original->tiebreak_required, $derived->tiebreak_required );
    }
}
