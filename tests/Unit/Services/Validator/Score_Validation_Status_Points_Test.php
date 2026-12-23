<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Validator;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;
use Racketmanager\Domain\Scoring\Scoring_Context;
use Racketmanager\Services\Validator\Score_Validation_Service;

final class Score_Validation_Status_Points_Test extends TestCase {

    private function context( array $point_rule = array( 'match_result' => 'sets' ) ): Scoring_Context {
        return new Scoring_Context(
            num_sets_to_win: 2,
            scoring_type: 'TB',
            point_rule: $point_rule,
            is_championship: false,
            final_round: null,
            num_rubbers: null,
            leg: null,
            num_sets: 3
        );
    }

    public static function status_scenario_provider(): array {
        $blank_sets = array(
            1 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
            2 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $played_home_win_sets = array(
            1 => array( 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ),
            2 => array( 'player1' => '6', 'player2' => '3', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $played_away_win_sets = array(
            1 => array( 'player1' => '4', 'player2' => '6', 'tiebreak' => '' ),
            2 => array( 'player1' => '3', 'player2' => '6', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $played_all_sets = array(
            1 => array( 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ),
            2 => array( 'player1' => '6', 'player2' => '3', 'tiebreak' => '' ),
            3 => array( 'player1' => '6', 'player2' => '2', 'tiebreak' => '' ),
        );

        $retired_home_sets = array(
            1 => array( 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ),
            2 => array( 'player1' => '2', 'player2' => '3', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $retired_away_sets = array(
            1 => array( 'player1' => '4', 'player2' => '6', 'tiebreak' => '' ),
            2 => array( 'player1' => '3', 'player2' => '2', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        return array(
            'walkover home (walkover_player1)' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::WALKOVER, 'home' ),
                'sets'             => $blank_sets,
                'expected_home'    => 2.0,
                'expected_away'    => 0.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 2, $points['home']['sets'] );
                    self::assertSame( 0, $points['away']['sets'] );
                    self::assertTrue( $points['away']['walkover'] ?? false );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 2, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                    self::assertSame( 12, $stats['games']['home'] );
                    self::assertSame( 0, $stats['games']['away'] );
                },
            ),
            'walkover away (walkover_player2)' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::WALKOVER, 'away' ),
                'sets'             => $blank_sets,
                'expected_home'    => 0.0,
                'expected_away'    => 2.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 0, $points['home']['sets'] );
                    self::assertSame( 2, $points['away']['sets'] );
                    self::assertTrue( $points['home']['walkover'] ?? false );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 0, $stats['sets']['home'] );
                    self::assertSame( 2, $stats['sets']['away'] );
                    self::assertSame( 0, $stats['games']['home'] );
                    self::assertSame( 12, $stats['games']['away'] );
                },
            ),
            'walkover legacy no side' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::WALKOVER ),
                'sets'             => $blank_sets,
                'expected_home'    => 0.0,
                'expected_away'    => 0.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 0, $points['home']['sets'] );
                    self::assertSame( 0, $points['away']['sets'] );
                    self::assertArrayNotHasKey( 'walkover', $points['home'] );
                    self::assertArrayNotHasKey( 'walkover', $points['away'] );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 0, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                },
            ),
            'retired home (retired_player1) with played set' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::RETIRED, 'home' ),
                'sets'             => $retired_home_sets,
                'expected_home'    => 1.0,
                'expected_away'    => 2.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 1, $points['home']['sets'] );
                    self::assertSame( 2, $points['away']['sets'] );
                    self::assertTrue( $points['home']['retired'] ?? false );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 1, $stats['sets']['home'] );
                    self::assertSame( 2, $stats['sets']['away'] );
                    self::assertSame( 8, $stats['games']['home'] );
                    self::assertSame( 7, $stats['games']['away'] );
                },
            ),
            'retired away (retired_player2) with played set' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::RETIRED, 'away' ),
                'sets'             => $retired_away_sets,
                'expected_home'    => 2.0,
                'expected_away'    => 1.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 2, $points['home']['sets'] );
                    self::assertSame( 1, $points['away']['sets'] );
                    self::assertTrue( $points['away']['retired'] ?? false );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 2, $stats['sets']['home'] );
                    self::assertSame( 1, $stats['sets']['away'] );
                    self::assertSame( 7, $stats['games']['home'] );
                    self::assertSame( 8, $stats['games']['away'] );
                },
            ),
            'retired legacy no side' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::RETIRED ),
                'sets'             => $retired_home_sets,
                'expected_home'    => 1.0,
                'expected_away'    => 0.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 1, $points['home']['sets'] );
                    self::assertSame( 0, $points['away']['sets'] );
                    self::assertArrayNotHasKey( 'retired', $points['home'] );
                    self::assertArrayNotHasKey( 'retired', $points['away'] );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 1, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                },
            ),
            'invalid home (invalid_player1)' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::INVALID, 'home' ),
                'sets'             => $played_home_win_sets,
                'expected_home'    => 0.0,
                'expected_away'    => 2.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 0, $points['home']['sets'] );
                    self::assertSame( 2, $points['away']['sets'] );
                    self::assertTrue( $points['home']['invalid'] ?? false );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 0, $stats['sets']['home'] );
                    self::assertSame( 2, $stats['sets']['away'] );
                    self::assertSame( 0, $stats['games']['home'] );
                    self::assertSame( 12, $stats['games']['away'] );
                },
            ),
            'invalid away (invalid_player2)' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::INVALID, 'away' ),
                'sets'             => $played_away_win_sets,
                'expected_home'    => 2.0,
                'expected_away'    => 0.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 2, $points['home']['sets'] );
                    self::assertSame( 0, $points['away']['sets'] );
                    self::assertTrue( $points['away']['invalid'] ?? false );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 2, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                    self::assertSame( 12, $stats['games']['home'] );
                    self::assertSame( 0, $stats['games']['away'] );
                },
            ),
            'invalid both (invalid_players)' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::INVALID, 'both' ),
                'sets'             => $played_home_win_sets,
                'expected_home'    => 0.0,
                'expected_away'    => 0.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 0, $points['home']['sets'] );
                    self::assertSame( 0, $points['away']['sets'] );
                    self::assertTrue( $points['both']['invalid'] ?? false );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 0, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                    self::assertSame( 0, $stats['games']['home'] );
                    self::assertSame( 0, $stats['games']['away'] );
                },
            ),
            'invalid legacy no side' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::INVALID ),
                'sets'             => $played_all_sets,
                'expected_home'    => 0.0,
                'expected_away'    => 0.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 0, $points['home']['sets'] );
                    self::assertSame( 0, $points['away']['sets'] );
                    self::assertArrayNotHasKey( 'invalid', $points['home'] );
                    self::assertArrayNotHasKey( 'invalid', $points['away'] );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 0, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                    self::assertSame( 18, $stats['games']['home'] );
                    self::assertSame( 9, $stats['games']['away'] );
                },
            ),
            'share text' => array(
                'status'           => Fixture_Result_Status::from_form_value( 'share' ),
                'sets'             => $blank_sets,
                'expected_home'    => 1.5,
                'expected_away'    => 1.5,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 3, $points['shared']['sets'] );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 0, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                },
            ),
            'share numeric string' => array(
                'status'           => Fixture_Result_Status::from_form_value( '3' ),
                'sets'             => $blank_sets,
                'expected_home'    => 1.5,
                'expected_away'    => 1.5,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 3, $points['shared']['sets'] );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 0, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                },
            ),
            'share numeric integer' => array(
                'status'           => Fixture_Result_Status::from_form_value( 3 ),
                'sets'             => $blank_sets,
                'expected_home'    => 1.5,
                'expected_away'    => 1.5,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 3, $points['shared']['sets'] );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 0, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                },
            ),
            'withdrawn' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::WITHDRAWN ),
                'sets'             => $blank_sets,
                'expected_home'    => 0.0,
                'expected_away'    => 0.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 1, $points['withdrawn'] );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 0, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                },
            ),
            'cancelled' => array(
                'status'           => new Fixture_Result_Status( Fixture_Status::CANCELLED ),
                'sets'             => $blank_sets,
                'expected_home'    => 0.0,
                'expected_away'    => 0.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 1, $points['cancelled'] );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 0, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                },
            ),
            'complete (null status)' => array(
                'status'           => Fixture_Result_Status::from_form_value( null ),
                'sets'             => $played_home_win_sets,
                'expected_home'    => 2.0,
                'expected_away'    => 0.0,
                'points_validator' => static function ( array $points ): void {
                    self::assertSame( 2, $points['home']['sets'] );
                    self::assertSame( 0, $points['away']['sets'] );
                },
                'stats_validator'  => static function ( array $stats ): void {
                    self::assertSame( 2, $stats['sets']['home'] );
                    self::assertSame( 0, $stats['sets']['away'] );
                    self::assertSame( 12, $stats['games']['home'] );
                    self::assertSame( 7, $stats['games']['away'] );
                },
            ),
        );
    }

    #[DataProvider( 'status_scenario_provider' )]
    public function test_points_and_stats_for_status(
        Fixture_Result_Status $status,
        array $sets,
        float $expected_home,
        float $expected_away,
        callable $points_validator,
        callable $stats_validator
    ): void {
        $service = new Score_Validation_Service();
        $service->validate( $this->context(), $sets, $status, 'set_' );

        self::assertFalse( $service->get_error(), 'Validator should not report errors for valid status scenario. Errors: ' . implode( ', ', $service->get_err_msgs() ) );
        self::assertSame( $expected_home, $service->get_home_points() );
        self::assertSame( $expected_away, $service->get_away_points() );

        $points_validator( $service->get_points() );
        $stats_validator( $service->get_stats() );
    }

    public function test_share_numeric_and_text_are_fully_identical(): void {
        $sets = array(
            1 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
            2 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $text_service    = new Score_Validation_Service();
        $numeric_service = new Score_Validation_Service();

        $text_service->validate( $this->context(), $sets, Fixture_Result_Status::from_form_value( 'share' ), 'set_' );
        $numeric_service->validate( $this->context(), $sets, Fixture_Result_Status::from_form_value( '3' ), 'set_' );

        self::assertSame( $text_service->get_home_points(), $numeric_service->get_home_points() );
        self::assertSame( $text_service->get_away_points(), $numeric_service->get_away_points() );
        self::assertSame( $text_service->get_points(), $numeric_service->get_points() );
        self::assertSame( $text_service->get_stats(), $numeric_service->get_stats() );
        self::assertSame( $text_service->get_sets(), $numeric_service->get_sets() );
    }

    public function test_walkover_and_invalid_with_point_penalty(): void {
        $context = $this->context(
            array(
                'match_result'       => 'sets',
                'forwalkover_rubber' => 1,
            )
        );

        $sets = array(
            1 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
            2 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $played_sets = array(
            1 => array( 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ),
            2 => array( 'player1' => '6', 'player2' => '3', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        // Walkover home: home gets 2.0, away gets penalty (-1.0).
        $wo_home = new Score_Validation_Service();
        $wo_home->validate( $context, $sets, new Fixture_Result_Status( Fixture_Status::WALKOVER, 'home' ), 'set_' );
        self::assertSame( 2.0, $wo_home->get_home_points() );
        self::assertSame( -1.0, $wo_home->get_away_points() );

        // Walkover away: away gets 2.0, home gets penalty (-1.0).
        $wo_away = new Score_Validation_Service();
        $wo_away->validate( $context, $sets, new Fixture_Result_Status( Fixture_Status::WALKOVER, 'away' ), 'set_' );
        self::assertSame( -1.0, $wo_away->get_home_points() );
        self::assertSame( 2.0, $wo_away->get_away_points() );

        // Invalid home: away gets 2.0, home gets penalty (-1.0).
        $inv_home = new Score_Validation_Service();
        $inv_home->validate( $context, $played_sets, new Fixture_Result_Status( Fixture_Status::INVALID, 'home' ), 'set_' );
        self::assertSame( -1.0, $inv_home->get_home_points() );
        self::assertSame( 2.0, $inv_home->get_away_points() );

        // Invalid away: home gets 2.0, away gets penalty (-1.0).
        $inv_away = new Score_Validation_Service();
        $inv_away->validate( $context, $played_sets, new Fixture_Result_Status( Fixture_Status::INVALID, 'away' ), 'set_' );
        self::assertSame( 2.0, $inv_away->get_home_points() );
        self::assertSame( -1.0, $inv_away->get_away_points() );

        // Invalid both: both get penalty score (1.0 each).
        $inv_both = new Score_Validation_Service();
        $inv_both->validate( $context, $played_sets, new Fixture_Result_Status( Fixture_Status::INVALID, 'both' ), 'set_' );
        self::assertSame( 1.0, $inv_both->get_home_points() );
        self::assertSame( 1.0, $inv_both->get_away_points() );
    }

    public function test_retired_set_placement_and_set_type_adjustments(): void {
        $sets = array(
            1 => array( 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ),
            2 => array( 'player1' => '2', 'player2' => '3', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        // Retirement in set 2: set 1 is TB completed, set 2 is TB retired, set 3 is null.
        $service = new Score_Validation_Service();
        $service->validate( $this->context(), $sets, new Fixture_Result_Status( Fixture_Status::RETIRED, 'home' ), 'set_' );

        $validated_sets = $service->get_sets();
        self::assertSame( 'TB', $validated_sets[1]['settype'] );
        self::assertTrue( $validated_sets[1]['completed'] );
        self::assertSame( 'TB', $validated_sets[2]['settype'] );
        self::assertTrue( $validated_sets[2]['completed'] );
        self::assertSame( 'null', $validated_sets[3]['settype'] );
        self::assertFalse( $validated_sets[3]['completed'] );
    }

    public function test_abandoned_unplayed_sets_shared_evenly(): void {
        $sets = array(
            1 => array( 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ),
            2 => array( 'player1' => '1', 'player2' => '1', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $service = new Score_Validation_Service();
        $service->validate( $this->context(), $sets, new Fixture_Result_Status( Fixture_Status::ABANDONED ), 'set_' );

        // Set 1 won by home (1 point). Set 2 is uncompleted.
        // Remaining 2 sets shared at 0.5 each: home gets 1 + 1 = 2.0; away gets 0 + 1 = 1.0.
        self::assertSame( 2.0, $service->get_home_points() );
        self::assertSame( 1.0, $service->get_away_points() );
        self::assertSame( 2, $service->get_points()['shared']['sets'] );
    }
}
