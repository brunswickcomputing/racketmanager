<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Event;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Event\Age_Check_Result;
use Racketmanager\Domain\Event\Age_Validator;

/**
 * Unit test for Age_Validator.
 */
final class Age_Validator_Test extends TestCase {

    public function test_returns_age_check_result(): void {
        $result = Age_Validator::check( 16, 18, 'M', null );

        $this->assertInstanceOf( Age_Check_Result::class, $result );
    }

    public function test_empty_player_age_is_invalid_with_missing_reason(): void {
        $result_null = Age_Validator::check( null, 18, 'M', null );
        $this->assertFalse( $result_null->valid );
        $this->assertSame( Age_Validator::REASON_MISSING_AGE, $result_null->reason );
        $this->assertNull( $result_null->player_age );
        $this->assertSame( 18, $result_null->effective_limit );

        $result_zero = Age_Validator::check( 0, 18, 'F', 5 );
        $this->assertFalse( $result_zero->valid );
        $this->assertSame( Age_Validator::REASON_MISSING_AGE, $result_zero->reason );
        $this->assertSame( 0, $result_zero->player_age );
        $this->assertSame( 18, $result_zero->effective_limit );
    }

    public function test_junior_age_limit_validation(): void {
        // Player within limit (age 16 in Under 18)
        $valid = Age_Validator::check( 16, 18, 'M', null );
        $this->assertTrue( $valid->valid );
        $this->assertNull( $valid->reason );
        $this->assertSame( 16, $valid->player_age );
        $this->assertSame( 18, $valid->effective_limit );

        // Player at exact limit (age 18 in Under 18)
        $exact = Age_Validator::check( 18, 18, 'M', null );
        $this->assertTrue( $exact->valid );
        $this->assertNull( $exact->reason );

        // Player exceeds limit (age 19 in Under 18)
        $invalid = Age_Validator::check( 19, 18, 'M', null );
        $this->assertFalse( $invalid->valid );
        $this->assertSame( Age_Validator::REASON_GREATER_THAN_LIMIT, $invalid->reason );
        $this->assertSame( 19, $invalid->player_age );
        $this->assertSame( 18, $invalid->effective_limit );
    }

    public function test_senior_age_limit_validation_without_offset(): void {
        // Player meets senior limit (age 45 in Over 40)
        $valid = Age_Validator::check( 45, 40, 'M', null );
        $this->assertTrue( $valid->valid );
        $this->assertNull( $valid->reason );

        // Player exact senior limit (age 40 in Over 40)
        $exact = Age_Validator::check( 40, 40, 'M', null );
        $this->assertTrue( $exact->valid );
        $this->assertNull( $exact->reason );

        // Player below senior limit (age 38 in Over 40)
        $invalid = Age_Validator::check( 38, 40, 'M', null );
        $this->assertFalse( $invalid->valid );
        $this->assertSame( Age_Validator::REASON_LESS_THAN_LIMIT, $invalid->reason );
        $this->assertSame( 38, $invalid->player_age );
        $this->assertSame( 40, $invalid->effective_limit );
    }

    public function test_senior_age_limit_validation_with_female_offset(): void {
        // Event limit 40, offset 5: effective limit for female is 35
        // Female player age 36: meets adjusted limit (36 >= 35)
        $valid_f = Age_Validator::check( 36, 40, 'F', 5 );
        $this->assertTrue( $valid_f->valid );
        $this->assertNull( $valid_f->reason );
        $this->assertSame( 35, $valid_f->effective_limit );

        // Female player age 34: fails adjusted limit (34 < 35)
        $invalid_f = Age_Validator::check( 34, 40, 'F', 5 );
        $this->assertFalse( $invalid_f->valid );
        $this->assertSame( Age_Validator::REASON_LESS_THAN_LIMIT, $invalid_f->reason );
        $this->assertSame( 34, $invalid_f->player_age );
        $this->assertSame( 35, $invalid_f->effective_limit );

        // Male player with same offset: offset does NOT apply to male (effective limit 40)
        $invalid_m = Age_Validator::check( 36, 40, 'M', 5 );
        $this->assertFalse( $invalid_m->valid );
        $this->assertSame( Age_Validator::REASON_LESS_THAN_LIMIT, $invalid_m->reason );
        $this->assertSame( 40, $invalid_m->effective_limit );
    }

    public function test_negative_player_age_behavior(): void {
        // Negative age in junior event: -5 > 18 is false -> valid = true (legacy parity)
        $junior_neg = Age_Validator::check( -5, 18, 'M', null );
        $this->assertTrue( $junior_neg->valid );

        // Negative age in senior event: -5 < 35 is true -> invalid
        $senior_neg = Age_Validator::check( -5, 35, 'M', null );
        $this->assertFalse( $senior_neg->valid );
        $this->assertSame( Age_Validator::REASON_LESS_THAN_LIMIT, $senior_neg->reason );
        $this->assertSame( -5, $senior_neg->player_age );
        $this->assertSame( 35, $senior_neg->effective_limit );
    }

    public function test_result_exposes_only_domain_facts(): void {
        $result = Age_Validator::check( 19, 18, 'M', null );

        $this->assertSame(
            [ 'valid', 'reason', 'player_age', 'effective_limit' ],
            array_keys( get_object_vars( $result ) )
        );
    }
}
