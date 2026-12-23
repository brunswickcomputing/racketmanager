<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;

final class Fixture_Result_Status_Test extends TestCase {

    public static function form_values(): array {
        return array(
            array( 'share' ),
            array( 'walkover_player1' ),
            array( 'walkover_player2' ),
            array( 'retired_player1' ),
            array( 'retired_player2' ),
            array( 'abandoned' ),
            array( 'cancelled' ),
            array( 'invalid_player1' ),
            array( 'invalid_player2' ),
            array( 'invalid_players' ),
        );
    }

    #[DataProvider( 'form_values' )]
    public function test_form_round_trip( string $value ): void {
        $this->assertSame( $value, Fixture_Result_Status::from_form_value( $value )->to_form_value() );
    }

    public function test_share_is_code_3(): void {
        $status = Fixture_Result_Status::from_form_value( 'share' );
        $this->assertSame( 3, $status->code() );
        $this->assertTrue( $status->is_shared() );
        $this->assertNull( $status->side );
    }

    public function test_sides(): void {
        $this->assertSame( 'home', Fixture_Result_Status::from_form_value( 'walkover_player1' )->side );
        $this->assertSame( 'away', Fixture_Result_Status::from_form_value( 'retired_player2' )->side );
    }

    public function test_numeric_input(): void {
        $this->assertTrue( Fixture_Result_Status::from_form_value( '3' )->is_shared() );
        $this->assertTrue( Fixture_Result_Status::from_form_value( 3 )->is_shared() );
        $this->assertSame( Fixture_Status::COMPLETE, Fixture_Result_Status::from_form_value( '0' )->status );
        $this->assertSame( Fixture_Status::COMPLETE, Fixture_Result_Status::from_form_value( '99' )->status );
    }

    public function test_empty_and_unknown_are_complete(): void {
        foreach ( array( null, '', '  ', 'bogus' ) as $value ) {
            $status = Fixture_Result_Status::from_form_value( $value );
            $this->assertSame( Fixture_Status::COMPLETE, $status->status );
            $this->assertNull( $status->to_form_value() );
        }
    }

    public function test_from_stored_share_without_custom(): void {
        $status = Fixture_Result_Status::from_stored( 3, null );
        $this->assertTrue( $status->is_shared() );
        $this->assertSame( 'share', $status->to_form_value() );
        $this->assertSame( 'share', Fixture_Result_Status::from_stored( '3', array() )->to_form_value() );
    }

    public function test_from_stored_with_side(): void {
        $this->assertSame( 'walkover_player1', Fixture_Result_Status::from_stored( 1, array( 'walkover' => 'home' ) )->to_form_value() );
        $this->assertSame( 'retired_player2', Fixture_Result_Status::from_stored( 2, array( 'retired' => 'away' ) )->to_form_value() );
    }

    public function test_legacy_without_side(): void {
        $this->assertSame( 'walkover', Fixture_Result_Status::from_stored( 1, array() )->to_form_value() );
        $this->assertSame( 'retired', Fixture_Result_Status::from_stored( 2, null )->to_form_value() );
        $this->assertNull( Fixture_Result_Status::from_stored( 1, array( 'walkover' => 'bogus' ) )->side );
    }

    public function test_stored_code_wins_over_custom_flags(): void {
        $status = Fixture_Result_Status::from_stored( 0, array( 'share' => true, 'walkover' => 'home' ) );
        $this->assertSame( Fixture_Status::COMPLETE, $status->status );
        $this->assertNull( $status->to_form_value() );
    }

    public function test_invalid_from_stored(): void {
        $this->assertSame( 'invalid_players', Fixture_Result_Status::from_stored( 9, array( 'invalid' => 'both' ) )->to_form_value() );
        $this->assertSame( 'invalid_player1', Fixture_Result_Status::from_stored( 9, array( 'invalid' => 'home' ) )->to_form_value() );
        $this->assertSame( 'invalid_player2', Fixture_Result_Status::from_stored( 9, array( 'invalid' => 'away' ) )->to_form_value() );
        $this->assertSame( 'invalid', Fixture_Result_Status::from_stored( 9, array() )->to_form_value() );
    }

    public function test_walkover_both_is_dropped(): void {
        $this->assertNull( Fixture_Result_Status::from_stored( 1, array( 'walkover' => 'both' ) )->side );
        $this->assertNull( Fixture_Result_Status::from_stored( 2, array( 'retired' => 'both' ) )->side );
    }

    public function test_non_sided_status_has_no_side_from_stored(): void {
        $this->assertNull( Fixture_Result_Status::from_stored( 3, array( 'walkover' => 'home' ) )->side );
    }

    public function test_constructor_rejects_incoherent_side(): void {
        foreach ( array(
            array( Fixture_Status::SHARED, 'home' ),
            array( Fixture_Status::COMPLETE, 'away' ),
            array( Fixture_Status::WALKOVER, 'bogus' ),
            array( Fixture_Status::WALKOVER, 'both' ),
            array( Fixture_Status::RETIRED, 'both' ),
        ) as $case ) {
            try {
                new Fixture_Result_Status( $case[0], $case[1] );
                $this->fail( 'Expected exception' );
            } catch ( \InvalidArgumentException ) {
                $this->addToAssertionCount( 1 );
            }
        }
        $this->assertSame( 'both', ( new Fixture_Result_Status( Fixture_Status::INVALID, 'both' ) )->side );
    }

    public function test_case_and_trim(): void {
        $this->assertSame( 'share', Fixture_Result_Status::from_form_value( 'SHARE' )->to_form_value() );
        $this->assertSame( 'walkover_player1', Fixture_Result_Status::from_form_value( ' Walkover_Player1 ' )->to_form_value() );
    }

    public function test_numeric_codes_without_form_value(): void {
        $this->assertSame( Fixture_Status::COMPLETE, Fixture_Result_Status::from_form_value( '5' )->status );
        $this->assertSame( Fixture_Status::COMPLETE, Fixture_Result_Status::from_form_value( '7' )->status );
        $this->assertSame( 'walkover', Fixture_Result_Status::from_form_value( '1' )->to_form_value() );
        $this->assertSame( 'retired', Fixture_Result_Status::from_form_value( '2' )->to_form_value() );
        $this->assertNull( Fixture_Result_Status::from_form_value( '9' )->side );
    }

    public function test_unknown_or_null_code_is_complete(): void {
        $this->assertSame( Fixture_Status::COMPLETE, Fixture_Result_Status::from_stored( null )->status );
        $this->assertSame( Fixture_Status::COMPLETE, Fixture_Result_Status::from_stored( 42 )->status );
    }

    public function test_apply_to_custom_writes_share_and_preserves_unrelated_keys(): void {
        $custom = Fixture_Result_Status::from_form_value( '3' )->apply_to_custom( array( 'sets' => array( 1 ), 'walkover' => 'home' ) );
        $this->assertSame( array( 'sets' => array( 1 ), 'share' => 'true' ), $custom );
    }

    public function test_apply_to_custom_writes_side_and_clears_stale_flags(): void {
        $custom = Fixture_Result_Status::from_form_value( 'walkover_player2' )->apply_to_custom( array( 'share' => 'true', 'retired' => 'home' ) );
        $this->assertSame( array( 'walkover' => 'away' ), $custom );
        $custom = Fixture_Result_Status::from_form_value( 'complete' )->apply_to_custom( $custom );
        $this->assertSame( array(), $custom );
    }

    public function test_apply_to_custom_retired_side(): void {
        $custom = Fixture_Result_Status::from_form_value( 'retired_player1' )->apply_to_custom( array() );
        $this->assertSame( array( 'retired' => 'home' ), $custom );
    }

    public function test_winner_side_infers_missing_side_only(): void {
        $this->assertSame( 'walkover_player1', Fixture_Result_Status::from_stored( 1, array(), 'home' )->to_form_value() );
        $this->assertSame( 'walkover_player2', Fixture_Result_Status::from_stored( 1, null, 'away' )->to_form_value() );
        $this->assertSame( 'retired_player2', Fixture_Result_Status::from_stored( 2, array(), 'home' )->to_form_value() );
        $this->assertSame( 'retired_player1', Fixture_Result_Status::from_stored( 2, array(), 'away' )->to_form_value() );
        $this->assertSame( 'walkover', Fixture_Result_Status::from_stored( 1, array(), null )->to_form_value() );
        $this->assertSame( 'walkover_player1', Fixture_Result_Status::from_stored( 1, array( 'walkover' => 'home' ), 'away' )->to_form_value() );
        $this->assertSame( 'share', Fixture_Result_Status::from_stored( 3, array(), 'home' )->to_form_value() );
    }
}
