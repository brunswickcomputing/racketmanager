<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Fixture\Fixture_Hydration_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Date;
use Racketmanager\Domain\Scoring\Score;
use Racketmanager\Domain\Value_Objects\Points;
use Racketmanager\Domain\Value_Objects\Team_Slot;

final class Fixture_Native_Value_Objects_Test extends TestCase {
    public function test_hydration_uses_native_value_objects_without_changing_scalar_reads(): void {
        $dto = Fixture_Hydration_DTO::from_array( array(
            'home_team' => '0012', 'away_team' => '1_semi_1',
            'home_points' => '3.50', 'away_points' => '0',
            'date' => '2026-04-12 18:30:00', 'date_original' => '0000-00-00 00:00:00',
        ) );
        self::assertInstanceOf( Team_Slot::class, $dto->home_team_slot );
        self::assertInstanceOf( Points::class, $dto->home_points_value );
        self::assertInstanceOf( Fixture_Date::class, $dto->fixture_date );
        $fixture = new Fixture( $dto );
        self::assertSame( '0012', $fixture->home_team );
        self::assertSame( '1_semi_1', $fixture->away_team );
        self::assertSame( '3.50', $fixture->home_points );
        self::assertSame( '0', $fixture->away_points );
        self::assertSame( '2026-04-12 18:30:00', $fixture->date );
        self::assertSame( '0000-00-00 00:00:00', $fixture->date_original );
        self::assertSame( 12, $fixture->get_home_team_id()?->value() );
        self::assertNull( $fixture->get_away_team_id() );
        self::assertInstanceOf( Score::class, $fixture->get_result_score() );
        self::assertSame( 3.5, $fixture->get_result_score()->get_home_points() );
        self::assertSame( '0012', $fixture->get_home_team_slot()?->to_string() );
        self::assertSame( '3.50', $fixture->get_home_points_value()?->to_string() );
    }

    public function test_byes_zero_and_partial_results_keep_their_distinct_states(): void {
        $fixture = Fixture::from_array( array( 'home_team' => '-1', 'away_team' => '20', 'home_points' => '0' ) );
        self::assertTrue( $fixture->get_home_team_slot()->is_bye() );
        self::assertNull( $fixture->get_home_team_id() );
        self::assertSame( '0', $fixture->get_home_points() );
        self::assertNull( $fixture->get_result_score() );
        $fixture->set_away_points( '1.5' );
        self::assertSame( 1.5, $fixture->get_result_score()?->get_away_points() );
        $fixture->set_home_points( null );
        self::assertNull( $fixture->get_result_score() );
        $fixture->reset_result();
        self::assertNull( $fixture->get_away_points() );
        self::assertSame( '-1', $fixture->get_home_team() );
    }

    public function test_legacy_marker_remains_distinct_from_unplayed_and_from_numeric_score(): void {
        $fixture = Fixture::from_array( array( 'home_points' => '', 'away_points' => '0' ) );
        self::assertSame( '', $fixture->home_points );
        self::assertNull( $fixture->get_home_points_value()->number() );
        self::assertNull( $fixture->get_result_score() );
        self::assertSame( '0', $fixture->away_points );
        self::assertNull( Fixture::from_array( array() )->get_home_points_value() );
        $fixture->set_home_points( '1.50' );
        self::assertSame( 1.5, $fixture->get_result_score()->get_home_points() );
        self::assertSame( '1.50', $fixture->home_points );
    }

    public function test_native_state_is_exposed_as_legacy_scalars_in_public_object_shape(): void {
        $fixture = Fixture::from_array( array( 'home_team' => '-1', 'home_points' => '0', 'date' => '2026-03-10' ) );
        $public  = get_object_vars( $fixture );
        self::assertSame( '-1', $public['home_team'] );
        self::assertSame( '0', $public['home_points'] );
        self::assertSame( '2026-03-10', $public['date'] );
        self::assertArrayNotHasKey( 'home_team_slot', $public );
        self::assertArrayNotHasKey( 'home_points_value', $public );
        self::assertArrayNotHasKey( 'fixture_date', $public );
    }

    public function test_finite_signed_points_are_supported_in_native_state(): void {
        $p1 = Points::from_value( '-2' );
        self::assertSame( '-2', $p1->to_string() );
        self::assertSame( -2.0, $p1->number() );

        $p2 = Points::from_value( -1.5 );
        self::assertSame( '-1.5', $p2->to_string() );
        self::assertSame( -1.5, $p2->number() );
    }

    public function test_non_finite_points_throw_invalid_argument_exception(): void {
        $this->expectException( InvalidArgumentException::class );
        Points::from_value( INF );
    }

    public function test_negative_points_hydration_and_mutation_does_not_construct_score(): void {
        $dto = Fixture_Hydration_DTO::from_array( array(
            'home_points'     => '-1',
            'away_points'     => '3',
            'home_points_tie' => -2.5,
            'away_points_tie' => 1.5,
        ) );
        $fixture = new Fixture( $dto );

        self::assertSame( '-1', $fixture->home_points );
        self::assertSame( '3', $fixture->away_points );
        self::assertSame( -2.5, $fixture->home_points_tie );
        self::assertSame( 1.5, $fixture->away_points_tie );
        self::assertSame( -1.0, $fixture->get_home_points_value()?->number() );
        self::assertSame( -2.5, $fixture->get_home_tie_points_value()?->number() );
        self::assertNull( $fixture->get_result_score() );

        $fixture->set_home_points( '4' );
        self::assertNotNull( $fixture->get_result_score() );
        self::assertSame( 4.0, $fixture->get_result_score()->get_home_points() );

        $fixture->set_home_points( '-3' );
        self::assertSame( '-3', $fixture->home_points );
        self::assertNull( $fixture->get_result_score() );
    }

    public function test_datetime_and_legacy_zero_date_preserve_storage_without_fabricating_a_calendar_date(): void {
        $valid = Fixture_Date::from_string( '2026-07-20T18:45:00+01:00' );
        self::assertSame( '2026-07-20T18:45:00+01:00', $valid->to_string() );
        self::assertSame( '2026-07-20', $valid->calendar_date()?->format( 'Y-m-d' ) );
        $legacy = Fixture_Date::from_string( '0000-00-00 00:00:00' );
        self::assertSame( '0000-00-00 00:00:00', $legacy->to_string() );
        self::assertNull( $legacy->calendar_date() );
    }
}
