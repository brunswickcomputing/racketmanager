<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Player_Selection_Policy;
use Racketmanager\Domain\Fixture\Player_Selection_Result;

final class Player_Selection_Policy_Test extends TestCase {

    public function test_is_valid_player_ref(): void {
        $this->assertFalse( Player_Selection_Policy::is_valid_player_ref( null ) );
        $this->assertFalse( Player_Selection_Policy::is_valid_player_ref( '' ) );
        $this->assertFalse( Player_Selection_Policy::is_valid_player_ref( 0 ) );
        $this->assertFalse( Player_Selection_Policy::is_valid_player_ref( 'NaN' ) );
        $this->assertTrue( Player_Selection_Policy::is_valid_player_ref( 123 ) );
        $this->assertTrue( Player_Selection_Policy::is_valid_player_ref( '456' ) );
        $this->assertTrue( Player_Selection_Policy::is_valid_player_ref( 'H1' ) );
    }

    public function test_new_player_is_eligible_for_standard_rubber(): void {
        $result = Player_Selection_Policy::check_eligibility(
            is_already_selected: false,
            is_playoff: false,
            is_reverse_rubber: false
        );

        $this->assertTrue( $result->is_valid() );
        $this->assertNull( $result->get_error_reason() );
    }

    public function test_new_player_is_not_eligible_for_playoff(): void {
        $result = Player_Selection_Policy::check_eligibility(
            is_already_selected: false,
            is_playoff: true,
            is_reverse_rubber: false
        );

        $this->assertFalse( $result->is_valid() );
        $this->assertSame( Player_Selection_Result::REASON_PLAYOFF_MUST_HAVE_PLAYED, $result->get_error_reason() );
    }

    public function test_new_player_is_not_eligible_for_reverse_rubber(): void {
        $result = Player_Selection_Policy::check_eligibility(
            is_already_selected: false,
            is_playoff: false,
            is_reverse_rubber: true
        );

        $this->assertFalse( $result->is_valid() );
        $this->assertSame( Player_Selection_Result::REASON_REVERSE_RUBBER_MUST_HAVE_PLAYED, $result->get_error_reason() );
    }

    public function test_already_selected_player_is_not_eligible_for_standard_rubber(): void {
        $result = Player_Selection_Policy::check_eligibility(
            is_already_selected: true,
            is_playoff: false,
            is_reverse_rubber: false
        );

        $this->assertFalse( $result->is_valid() );
        $this->assertSame( Player_Selection_Result::REASON_ALREADY_SELECTED, $result->get_error_reason() );
    }

    public function test_already_selected_player_is_eligible_for_playoff(): void {
        $result = Player_Selection_Policy::check_eligibility(
            is_already_selected: true,
            is_playoff: true,
            is_reverse_rubber: false
        );

        $this->assertTrue( $result->is_valid() );
        $this->assertNull( $result->get_error_reason() );
    }

    public function test_already_selected_player_is_eligible_for_reverse_rubber(): void {
        $result = Player_Selection_Policy::check_eligibility(
            is_already_selected: true,
            is_playoff: false,
            is_reverse_rubber: true
        );

        $this->assertTrue( $result->is_valid() );
        $this->assertNull( $result->get_error_reason() );
    }
}
