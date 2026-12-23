<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Enums;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Enums\Fixture_Status;

final class Fixture_Status_Form_Value_Test extends TestCase {
    public static function form_values(): array {
        return array(
            array( 'share', Fixture_Status::SHARED, null ),
            array( 'walkover_player1', Fixture_Status::WALKOVER, 'home' ),
            array( 'walkover_player2', Fixture_Status::WALKOVER, 'away' ),
            array( 'retired_player1', Fixture_Status::RETIRED, 'home' ),
            array( 'retired_player2', Fixture_Status::RETIRED, 'away' ),
            array( 'abandoned', Fixture_Status::ABANDONED, null ),
            array( 'cancelled', Fixture_Status::CANCELLED, null ),
            array( 'invalid_player1', Fixture_Status::INVALID, 'home' ),
            array( 'invalid_player2', Fixture_Status::INVALID, 'away' ),
            array( 'invalid_players', Fixture_Status::INVALID, 'both' ),
        );
    }

    #[DataProvider( 'form_values' )]
    public function test_round_trip( string $form, Fixture_Status $status, ?string $side ): void {
        $this->assertSame( $status, Fixture_Status::from_form_value( $form ) );
        $this->assertSame( $side, Fixture_Status::form_value_side( $form ) );
        $this->assertSame( $form, $status->to_form_value( $side ) );
    }

    public static function lenient_values(): array {
        return array(
            array( 'walkover', Fixture_Status::WALKOVER ),
            array( 'retired', Fixture_Status::RETIRED ),
            array( 'invalid', Fixture_Status::INVALID ),
            array( ' Share ', Fixture_Status::SHARED ),
            array( 'CANCELLED', Fixture_Status::CANCELLED ),
        );
    }

    #[DataProvider( 'lenient_values' )]
    public function test_lenient_values( string $form, Fixture_Status $status ): void {
        $this->assertSame( $status, Fixture_Status::from_form_value( $form ) );
    }

    public static function non_form_values(): array {
        return array( array( null ), array( '' ), array( 'bogus' ), array( '3' ), array( 'none' ) );
    }

    #[DataProvider( 'non_form_values' )]
    public function test_non_form_values_are_null( ?string $value ): void {
        $this->assertNull( Fixture_Status::from_form_value( $value ) );
        $this->assertNull( Fixture_Status::form_value_side( $value ) );
    }

    public function test_statuses_without_form_value(): void {
        $this->assertNull( Fixture_Status::COMPLETE->to_form_value() );
        $this->assertNull( Fixture_Status::RESCHEDULED->to_form_value() );
        $this->assertNull( Fixture_Status::WITHDRAWN->to_form_value() );
    }

    public function test_unknown_side_gives_no_suffix(): void {
        $this->assertSame( 'walkover', Fixture_Status::WALKOVER->to_form_value( 'bogus' ) );
        $this->assertSame( 'share', Fixture_Status::SHARED->to_form_value( 'home' ) );
    }

    public function test_numeric_key_resolves_to_share(): void {
        $this->assertSame( 'share', Fixture_Status::from_value( '3' )->to_form_value() );
        $this->assertSame( 'share', Fixture_Status::from_value( 3 )->to_form_value() );
    }
}
