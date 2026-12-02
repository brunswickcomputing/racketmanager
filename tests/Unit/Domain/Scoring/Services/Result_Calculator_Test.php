<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Scoring\Services;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Scoring\Services\Result_Calculator;
use Racketmanager\Domain\Scoring\Set_Score;
use stdClass;

final class Result_Calculator_Test extends TestCase {

    public function test_calculate_points_from_sets(): void {
        $sets = [
            new Set_Score( 6, 4 ),
            new Set_Score( 3, 6 ),
            new Set_Score( 7, 5 ),
        ];

        $result = Result_Calculator::calculate_points_from_sets( $sets );

        $this->assertEquals( 2.0, $result['home_points'] );
        $this->assertEquals( 1.0, $result['away_points'] );
    }

    public function test_calculate_points_from_sets_with_draw(): void {
        $sets = [
            new Set_Score( 6, 6 ),
        ];

        $result = Result_Calculator::calculate_points_from_sets( $sets );

        $this->assertEquals( 0.0, $result['home_points'] );
        $this->assertEquals( 0.0, $result['away_points'] );
    }

    public function test_calculate_points_from_sets_with_tiebreak(): void {
        $sets = [
            new Set_Score( 6, 7, 5, 7 ),
        ];

        $result = Result_Calculator::calculate_points_from_sets( $sets );

        $this->assertEquals( 0.0, $result['home_points'] );
        $this->assertEquals( 1.0, $result['away_points'] );
    }

    public function test_result_factory_handles_player_and_tiebreak_keys(): void {
        $data = [
            'home_points' => 0,
            'away_points' => 0,
            'sets' => [
                1 => ['player1' => 6, 'player2' => 2],
                2 => ['player1' => 6, 'player2' => 7, 'tiebreak' => 5],
                3 => ['player1' => 1, 'player2' => 0, 'settype' => 'MTB']
            ]
        ];

        $result = \Racketmanager\Domain\Result\Result_Factory::from_array($data, 10, 20);
        $sets = $result->get_sets();

        $this->assertCount(3, $sets);
        $this->assertEquals(6, $sets[1]->get_home_games());
        $this->assertEquals(2, $sets[1]->get_away_games());
        $this->assertNull($sets[1]->get_home_tiebreak());

        $this->assertEquals(6, $sets[2]->get_home_games());
        $this->assertEquals(7, $sets[2]->get_away_games());
        $this->assertNull($sets[2]->get_home_tiebreak());
        $this->assertEquals(5, $sets[2]->get_away_tiebreak());

        $this->assertEquals(1, $sets[3]->get_home_games());
        $this->assertEquals(0, $sets[3]->get_away_games());
        $this->assertEquals(2.0, $result->get_home_points());
        $this->assertEquals(1.0, $result->get_away_points());
    }

    public function test_result_factory_handles_empty_sets_and_tiebreaks(): void {
        $data = [
            'home_points' => 0,
            'away_points' => 0,
            'sets' => [
                1 => ['player1' => 6, 'player2' => 2],
                2 => ['player1' => 6, 'player2' => 0],
                3 => ['player1' => '', 'player2' => '', 'tiebreak' => '']
            ]
        ];

        $result = \Racketmanager\Domain\Result\Result_Factory::from_array($data, 10, 20);
        $sets = $result->get_sets();

        $this->assertCount(3, $sets);

        // Set 3 should be empty/null if it's 6-2 6-0
        // Currently Result_Factory::from_array converts '' to 0 via (int)
        // We want them to be null or some indicator that they are not set
        $this->assertNull($sets[3]->get_home_games());
        $this->assertNull($sets[3]->get_away_games());
        $this->assertNull($sets[3]->get_home_tiebreak());
        $this->assertNull($sets[3]->get_away_tiebreak());
    }

    public function test_calculate_stats_from_rubbers(): void {
        $rubber1 = (object) [
            'status'      => 0,
            'winner_id'   => '10',
            'home_points' => 2,
            'away_points' => 0,
            'custom'      => [
                'stats' => [
                    'sets'  => [ 'home' => 2, 'away' => 0 ],
                    'games' => [ 'home' => 12, 'away' => 4 ],
                ]
            ]
        ];
        $rubber2 = (object) [
            'status'      => 0,
            'winner_id'   => '20',
            'home_points' => 0,
            'away_points' => 2,
            'custom'      => [
                'stats' => [
                    'sets'  => [ 'home' => 0, 'away' => 2 ],
                    'games' => [ 'home' => 5, 'away' => 12 ],
                ]
            ]
        ];
        $rubber3 = (object) [
            'status'      => 3, // Shared
            'winner_id'   => '-1',
            'home_points' => 1,
            'away_points' => 1,
            'custom'      => [
                'stats' => [
                    'sets'  => [ 'home' => 1, 'away' => 1 ],
                    'games' => [ 'home' => 10, 'away' => 10 ],
                ]
            ]
        ];

        $rubbers = [ $rubber1, $rubber2, $rubber3 ];
        $home_id = '10';
        $away_id = '20';

        $result = Result_Calculator::calculate_stats_from_rubbers( $rubbers, $home_id, $away_id );

        $this->assertEquals( 1.5, $result['stats']['rubbers']['home'] );
        $this->assertEquals( 1.5, $result['stats']['rubbers']['away'] );
        $this->assertEquals( 3, $result['stats']['sets']['home'] );
        $this->assertEquals( 3, $result['stats']['sets']['away'] );
        $this->assertEquals( 27, $result['stats']['games']['home'] );
        $this->assertEquals( 26, $result['stats']['games']['away'] );
        $this->assertEquals( 1, $result['home_win'] );
        $this->assertEquals( 1, $result['away_win'] );
        $this->assertEquals( 1, $result['draw'] );
        $this->assertEquals( 1, $result['shared'] );
        $this->assertEquals( 3.0, $result['home_points'] );
        $this->assertEquals( 3.0, $result['away_points'] );
    }

    public function test_calculate_stats_with_walkovers(): void {
        $rubber1 = (object) [
            'status'      => 1, // Walkover
            'winner_id'   => '10',
            'home_points' => 2,
            'away_points' => 0,
        ];

        $rubbers = [ $rubber1 ];
        $home_id = '10';
        $away_id = '20';

        $result = Result_Calculator::calculate_stats_from_rubbers( $rubbers, $home_id, $away_id );

        $this->assertEquals( 1, $result['away_walkover'] );
        $this->assertEquals( 0, $result['home_walkover'] );
        $this->assertEquals( 1, $result['home_win'] );
        $this->assertEquals( 2.0, $result['home_points'] );
    }

    public function test_calculate_stats_with_string_and_numeric_enum_values(): void {
        $rubber_wo_away = (object) [
            'status'      => '1', // String Walkover code
            'winner_id'   => '20',
            'home_points' => 0,
            'away_points' => 2,
        ];
        $rubber_shared = (object) [
            'status'      => Fixture_Status::SHARED->value,
            'winner_id'   => '-1',
            'home_points' => 1,
            'away_points' => 1,
        ];

        $rubbers = [ $rubber_wo_away, $rubber_shared ];
        $home_id = '10';
        $away_id = '20';

        $result = Result_Calculator::calculate_stats_from_rubbers( $rubbers, $home_id, $away_id );

        $this->assertEquals( 1, $result['home_walkover'] );
        $this->assertEquals( 0, $result['away_walkover'] );
        $this->assertEquals( 1, $result['shared'] );
        $this->assertEquals( 1, $result['away_win'] );
        $this->assertEquals( 1, $result['draw'] );
    }

    public function test_calculate_points_from_stats_match_win_points(): void {
        $stats_result = [
            'home_win'      => 2,
            'away_win'      => 1,
            'draw'          => 0,
            'home_walkover' => 0,
            'away_walkover' => 0,
            'home_points'   => 4.0, // Rubbers points
            'away_points'   => 2.0,
        ];
        $point_rule = [
            'matches_win' => 3,
        ];
        $status = 0;
        $num_rubbers = 3;

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, $status, $num_rubbers );

        // 4 + 3 = 7
        $this->assertEquals( 7.0, $points['home_points'] );
        $this->assertEquals( 2.0, $points['away_points'] );
    }

    public function test_calculate_points_from_stats_rubber_count_mode(): void {
        $stats_result = [
            'home_win'      => 2,
            'away_win'      => 1,
            'draw'          => 0,
            'home_walkover' => 0,
            'away_walkover' => 0,
            'home_points'   => 0.0,
            'away_points'   => 0.0,
        ];
        $point_rule = [
            'match_result' => 'rubber_count',
            'rubber_win'   => 2,
        ];
        $status = 0;
        $num_rubbers = 3;

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, $status, $num_rubbers );

        // 2 wins * 2 points = 4
        $this->assertEquals( 4.0, $points['home_points'] );
        // 1 win * 2 points = 2
        $this->assertEquals( 2.0, $points['away_points'] );
    }

    public function test_calculate_points_from_stats_rubber_count_walkover(): void {
        // Walkover fixture where home won 3 rubbers and away conceded 3 walkovers.
        // Positive draw count and rubber_draw rule verify that draw bonus is excluded in walkover mode.
        $stats_result = [
            'home_win'      => 3,
            'away_win'      => 0,
            'draw'          => 1,
            'home_walkover' => 0,
            'away_walkover' => 3,
            'home_points'   => 0.0,
            'away_points'   => 0.0,
        ];
        $point_rule   = [
            'match_result'       => 'rubber_count',
            'rubber_win'         => 2.0,
            'rubber_draw'        => 1.5,
            'forwalkover_rubber' => 1.0,
            'forwalkover_match'  => 2.0,
        ];
        $status       = Fixture_Status::WALKOVER->value;
        $num_rubbers  = 4;

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, $status, $num_rubbers );

        // Home: 3 wins * 2.0 - 0 = 6.0 points, 0 penalty = 6.0 (draw bonus 1.5 excluded).
        // Away: 0 wins * 2.0 - 1.0 * 3 walkovers = -3.0 points, - 2.0 * 3 match penalty = -9.0 (draw bonus excluded).
        $this->assertIsFloat( $points['home_points'] );
        $this->assertIsFloat( $points['away_points'] );
        $this->assertSame( 6.0, $points['home_points'] );
        $this->assertSame( -9.0, $points['away_points'] );

        // Reverse scenario: home conceded 2 walkovers, away won 2, draw bonus excluded.
        $stats_result_reversed = [
            'home_win'      => 0,
            'away_win'      => 2,
            'draw'          => 1,
            'home_walkover' => 2,
            'away_walkover' => 0,
            'home_points'   => 0.0,
            'away_points'   => 0.0,
        ];

        $points_reversed = Result_Calculator::calculate_points_from_stats( $stats_result_reversed, $point_rule, $status, $num_rubbers );

        $this->assertSame( -6.0, $points_reversed['home_points'] );
        $this->assertSame( 4.0, $points_reversed['away_points'] );

        // Asymmetric walkovers conceded by BOTH teams in the same walkover fixture.
        $stats_result_both = [
            'home_win'      => 2,
            'away_win'      => 1,
            'draw'          => 1,
            'home_walkover' => 1,
            'away_walkover' => 2,
            'home_points'   => 0.0,
            'away_points'   => 0.0,
        ];

        $points_both = Result_Calculator::calculate_points_from_stats( $stats_result_both, $point_rule, $status, $num_rubbers );

        // Home: 2 * 2.0 - 1.0 * 1 rubber - 2.0 * 1 match = 1.0 (draw bonus 1.5 excluded).
        // Away: 1 * 2.0 - 1.0 * 2 rubber - 2.0 * 2 match = -4.0 (draw bonus 1.5 excluded).
        $this->assertIsFloat( $points_both['home_points'] );
        $this->assertIsFloat( $points_both['away_points'] );
        $this->assertSame( 1.0, $points_both['home_points'] );
        $this->assertSame( -4.0, $points_both['away_points'] );
    }

    public function test_calculate_points_from_stats_rubber_count_shared(): void {
        $stats_result = [
            'home_win'      => 1,
            'away_win'      => 1,
            'draw'          => 2,
            'home_walkover' => 0,
            'away_walkover' => 0,
            'home_points'   => 0.0,
            'away_points'   => 0.0,
        ];
        $point_rule   = [
            'match_result' => 'rubber_count',
            'shared_match' => 1.5,
        ];
        $status       = Fixture_Status::SHARED->value;
        $num_rubbers  = 4;

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, $status, $num_rubbers );

        // Shared match: shared_match * num_rubbers = 1.5 * 4 = 6.0.
        $this->assertIsFloat( $points['home_points'] );
        $this->assertIsFloat( $points['away_points'] );
        $this->assertSame( 6.0, $points['home_points'] );
        $this->assertSame( 6.0, $points['away_points'] );
    }

    public function test_calculate_points_from_stats_rubber_count_draw_and_penalties(): void {
        $stats_result = [
            'home_win'      => 2,
            'away_win'      => 1,
            'draw'          => 1,
            'home_walkover' => 1,
            'away_walkover' => 2,
            'home_points'   => 0.0,
            'away_points'   => 0.0,
        ];
        $point_rule   = [
            'match_result'       => 'rubber_count',
            'rubber_win'         => 2.0,
            'rubber_draw'        => 1.0,
            'forwalkover_rubber' => 0.5,
            'forwalkover_match'  => 3.0,
        ];
        $status       = Fixture_Status::COMPLETE->value;
        $num_rubbers  = 4;

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, $status, $num_rubbers );

        // Non-walkover status: deducts ONLY per-rubber penalty; forwalkover_match is NOT deducted.
        // Home: 2 * 2.0 + 1 * 1.0 - 0.5 * 1 = 4.5.
        // Away: 1 * 2.0 + 1 * 1.0 - 0.5 * 2 = 2.0.
        $this->assertSame( 4.5, $points['home_points'] );
        $this->assertSame( 2.0, $points['away_points'] );
    }

    public function test_calculate_points_from_stats_games_mode(): void {
        $stats_result = [
            'stats'         => [
                'games' => [
                    'home' => 48,
                    'away' => 36,
                ],
            ],
            'home_walkover' => 1,
            'away_walkover' => 2,
        ];
        $point_rule   = [
            'match_result'      => 'games',
            'forwalkover_match' => 5.0,
        ];
        $status       = Fixture_Status::COMPLETE->value;
        $num_rubbers  = 6;

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, $status, $num_rubbers );

        // Non-walkover status: forwalkover_match is NOT deducted despite nonzero walkover counts.
        $this->assertIsFloat( $points['home_points'] );
        $this->assertIsFloat( $points['away_points'] );
        $this->assertSame( 48.0, $points['home_points'] );
        $this->assertSame( 36.0, $points['away_points'] );
    }

    public function test_calculate_points_from_stats_games_mode_walkover(): void {
        // Both teams concede asymmetric nonzero walkovers in games mode.
        $stats_result = [
            'stats'         => [
                'games' => [
                    'home' => 36,
                    'away' => 12,
                ],
            ],
            'home_walkover' => 1,
            'away_walkover' => 2,
        ];
        $point_rule   = [
            'match_result'      => 'games',
            'forwalkover_match' => 5.0,
        ];
        $status       = Fixture_Status::WALKOVER->value;
        $num_rubbers  = 6;

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, $status, $num_rubbers );

        // Home: 36.0 - 5.0 * 1 = 31.0.
        // Away: 12.0 - 5.0 * 2 = 2.0.
        $this->assertIsFloat( $points['home_points'] );
        $this->assertIsFloat( $points['away_points'] );
        $this->assertSame( 31.0, $points['home_points'] );
        $this->assertSame( 2.0, $points['away_points'] );
    }

    public function test_calculate_points_from_stats_games_mode_missing_games_fallback(): void {
        $stats_result = [];
        $point_rule   = [
            'match_result' => 'games',
        ];

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, null, 0 );

        $this->assertIsFloat( $points['home_points'] );
        $this->assertIsFloat( $points['away_points'] );
        $this->assertSame( 0.0, $points['home_points'] );
        $this->assertSame( 0.0, $points['away_points'] );
    }

    public function test_calculate_points_from_stats_standard_walkover(): void {
        // Both teams concede asymmetric nonzero walkovers in standard match win mode.
        $stats_result = [
            'home_points'   => 6.0,
            'away_points'   => 2.0,
            'home_win'      => 3,
            'away_win'      => 1,
            'home_walkover' => 1,
            'away_walkover' => 2,
        ];
        $point_rule   = [
            'matches_win'       => 3.0,
            'forwalkover_match' => 2.0,
        ];
        $status       = Fixture_Status::WALKOVER->value;
        $num_rubbers  = 4;

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, $status, $num_rubbers );

        // Home: 6.0 + 3.0 (win) - 2.0 * 1 = 7.0.
        // Away: 2.0 + 0 (loss) - 2.0 * 2 = -2.0.
        $this->assertIsFloat( $points['home_points'] );
        $this->assertIsFloat( $points['away_points'] );
        $this->assertSame( 7.0, $points['home_points'] );
        $this->assertSame( -2.0, $points['away_points'] );
    }

    public function test_calculate_points_from_stats_standard_draw(): void {
        $stats_result = [
            'home_points'   => 3.0,
            'away_points'   => 3.0,
            'home_win'      => 2,
            'away_win'      => 2,
            'home_walkover' => 1,
            'away_walkover' => 2,
        ];
        $point_rule   = [
            'matches_win'       => 3.0,
            'matches_draw'      => 1.5,
            'forwalkover_match' => 4.0,
        ];
        $status       = Fixture_Status::COMPLETE->value;
        $num_rubbers  = 4;

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, $status, $num_rubbers );

        // Equal wins: both receive matches_draw (3.0 + 1.5 = 4.5).
        // Non-walkover status: forwalkover_match is NOT deducted.
        $this->assertSame( 4.5, $points['home_points'] );
        $this->assertSame( 4.5, $points['away_points'] );
    }

    public function test_calculate_points_from_stats_non_walkover_status_ignores_match_penalty(): void {
        $point_rule_standard = [
            'matches_win'       => 3.0,
            'forwalkover_match' => 5.0,
        ];
        $stats_standard      = [
            'home_points'   => 4.0,
            'away_points'   => 2.0,
            'home_win'      => 3,
            'away_win'      => 1,
            'home_walkover' => 1,
            'away_walkover' => 2,
        ];

        $points_standard = Result_Calculator::calculate_points_from_stats( $stats_standard, $point_rule_standard, Fixture_Status::COMPLETE->value, 4 );

        // Standard: 4.0 + 3.0 win = 7.0; match penalty is NOT deducted. Away: 2.0.
        $this->assertSame( 7.0, $points_standard['home_points'] );
        $this->assertSame( 2.0, $points_standard['away_points'] );

        $point_rule_games = [
            'match_result'      => 'games',
            'forwalkover_match' => 5.0,
        ];
        $stats_games      = [
            'stats'         => [
                'games' => [
                    'home' => 50,
                    'away' => 30,
                ],
            ],
            'home_walkover' => 1,
            'away_walkover' => 2,
        ];

        $points_games = Result_Calculator::calculate_points_from_stats( $stats_games, $point_rule_games, Fixture_Status::COMPLETE->value, 6 );

        // Games: match penalty is NOT deducted.
        $this->assertSame( 50.0, $points_games['home_points'] );
        $this->assertSame( 30.0, $points_games['away_points'] );

        $point_rule_rubber = [
            'match_result'       => 'rubber_count',
            'rubber_win'         => 2.0,
            'rubber_draw'        => 1.0,
            'forwalkover_rubber' => 0.5,
            'forwalkover_match'  => 5.0,
        ];
        $stats_rubber      = [
            'home_win'      => 2,
            'away_win'      => 1,
            'draw'          => 1,
            'home_walkover' => 1,
            'away_walkover' => 2,
            'home_points'   => 0.0,
            'away_points'   => 0.0,
        ];

        $points_rubber = Result_Calculator::calculate_points_from_stats( $stats_rubber, $point_rule_rubber, Fixture_Status::COMPLETE->value, 4 );

        // Rubber count: per-rubber penalty is deducted, but match penalty (5.0) is NOT deducted.
        // Home: 2 * 2.0 + 1 * 1.0 - 0.5 * 1 = 4.5.
        // Away: 1 * 2.0 + 1 * 1.0 - 0.5 * 2 = 2.0.
        $this->assertSame( 4.5, $points_rubber['home_points'] );
        $this->assertSame( 2.0, $points_rubber['away_points'] );
    }

    public function test_calculate_points_from_stats_with_absent_rules_and_null_status(): void {
        $stats_result = [
            'home_points' => 2.0,
            'away_points' => 1.0,
            'home_win'    => 1,
            'away_win'    => 0,
        ];
        $point_rule   = [];

        $points = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, null, 1 );

        // Dispatches to default standard mode; missing matches_win/matches_draw fall back to 0.0.
        $this->assertIsFloat( $points['home_points'] );
        $this->assertIsFloat( $points['away_points'] );
        $this->assertSame( 2.0, $points['home_points'] );
        $this->assertSame( 1.0, $points['away_points'] );

        // Also test unknown match_result string.
        $point_rule_unknown = [
            'match_result' => 'unrecognized_mode',
            'matches_win'  => 2.5,
        ];

        $points_unknown = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule_unknown, null, 1 );

        // Home wins (1 > 0): 2.0 + 2.5 = 4.5, away: 1.0.
        $this->assertSame( 4.5, $points_unknown['home_points'] );
        $this->assertSame( 1.0, $points_unknown['away_points'] );
    }

    public function test_determine_winner_and_loser_standard(): void {
        $result = Result_Calculator::determine_winner_and_loser( 3.0, 1.0, 10, 20 );
        $this->assertEquals( 10, $result['winner_id'] );
        $this->assertEquals( 20, $result['loser_id'] );

        $result = Result_Calculator::determine_winner_and_loser( 1.0, 3.0, 10, 20 );
        $this->assertEquals( 20, $result['winner_id'] );
        $this->assertEquals( 10, $result['loser_id'] );
    }

    public function test_determine_winner_and_loser_walkover(): void {
        $result = Result_Calculator::determine_winner_and_loser( 2.0, 0.0, 10, 20, 1, ['walkover' => 'home'] );
        $this->assertEquals( 10, $result['winner_id'] );
        $this->assertEquals( 20, $result['loser_id'] );

        $result = Result_Calculator::determine_winner_and_loser( 0.0, 2.0, 10, 20, 1, ['walkover' => 'away'] );
        $this->assertEquals( 20, $result['winner_id'] );
        $this->assertEquals( 10, $result['loser_id'] );
    }

    public function test_determine_winner_and_loser_draw(): void {
        $result = Result_Calculator::determine_winner_and_loser( 2.0, 2.0, 10, 20 );
        $this->assertEquals( -1, $result['winner_id'] );
        $this->assertEquals( -1, $result['loser_id'] );
    }

    public function test_determine_winner_and_loser_bye(): void {
        $result = Result_Calculator::determine_winner_and_loser( 2.0, 0.0, '-1', 20 );
        $this->assertEquals( 20, $result['winner_id'] );
        $this->assertEquals( 0, $result['loser_id'] );
    }

    public function test_calculate_aggregate_result(): void {
        $current_home_points = 2.0;
        $current_away_points = 1.0;
        $linked_home_points  = 2.0; // Team 20 was home in linked leg
        $linked_away_points  = 0.0; // Team 10 was away in linked leg
        $home_team_id        = 10;
        $away_team_id        = 20;

        $result = Result_Calculator::calculate_aggregate_result(
            $current_home_points,
            $current_away_points,
            $linked_home_points,
            $linked_away_points,
            $home_team_id,
            $away_team_id
        );

        // Aggregate Home (10): 2.0 (leg 2 home) + 0.0 (leg 1 away) = 2.0
        // Aggregate Away (20): 1.0 (leg 2 away) + 2.0 (leg 1 home) = 3.0
        $this->assertEquals( 2.0, $result['home_points_tie'] );
        $this->assertEquals( 3.0, $result['away_points_tie'] );
        $this->assertEquals( 20, $result['winner_id_tie'] );
        $this->assertEquals( 10, $result['loser_id_tie'] );
    }

    public function test_calculate_aggregate_result_draw(): void {
        // Team 10 (Home): 2.0 in Leg 2, Team 20 (Away): 1.0 in Leg 2
        // Team 20 (Home): 2.0 in Leg 1, Team 10 (Away): 1.0 in Leg 1
        $result = Result_Calculator::calculate_aggregate_result( 2.0, 1.0, 2.0, 1.0, 10, 20 );

        // Aggregate Home (10): 2.0 + 1.0 = 3.0
        // Aggregate Away (20): 1.0 + 2.0 = 3.0
        $this->assertEquals( 3.0, $result['home_points_tie'] );
        $this->assertEquals( 3.0, $result['away_points_tie'] );
        $this->assertEquals( -1, $result['winner_id_tie'] );
        $this->assertEquals( -1, $result['loser_id_tie'] );
    }

    public function test_calculate_stats_from_rubbers_handles_string_and_int_ids(): void {
        $rubber1 = new stdClass();
        $rubber1->status = 0;
        $rubber1->winner_id = 101; // integer ID
        $rubber1->home_points = 2.0;
        $rubber1->away_points = 0.0;

        $rubber2 = new stdClass();
        $rubber2->status = 0;
        $rubber2->winner_id = '102'; // string ID
        $rubber2->home_points = 0.0;
        $rubber2->away_points = 2.0;

        $rubber3 = new stdClass();
        $rubber3->status = 3; // Shared
        $rubber3->winner_id = -1;
        $rubber3->home_points = 1.0;
        $rubber3->away_points = 1.0;

        $rubber4 = new stdClass();
        $rubber4->status = 1; // Walkover
        $rubber4->winner_id = '101';
        $rubber4->home_points = 2.0;
        $rubber4->away_points = 0.0;

        $rubbers = [ $rubber1, $rubber2, $rubber3, $rubber4 ];

        $stats = Result_Calculator::calculate_stats_from_rubbers( $rubbers, '101', '102' );

        $this->assertSame( 2, $stats['home_win'] );
        $this->assertSame( 1, $stats['away_win'] );
        $this->assertSame( 1, $stats['draw'] );
        $this->assertSame( 1, $stats['shared'] );
        $this->assertSame( 1, $stats['away_walkover'] );
        $this->assertSame( 0, $stats['home_walkover'] );
        $this->assertSame( 5.0, $stats['home_points'] );
        $this->assertSame( 3.0, $stats['away_points'] );
        $this->assertSame( 2.5, $stats['stats']['rubbers']['home'] );
        $this->assertSame( 1.5, $stats['stats']['rubbers']['away'] );
    }

    public function test_calculate_points_from_stats_uses_float_comparison_for_wins(): void {
        $stats_result = [
            'home_points'   => 4.0,
            'away_points'   => 4.0,
            'home_win'      => 2.5, // Float wins from shared rubbers
            'away_win'      => 2.0,
            'draw'          => 0,
            'home_walkover' => 0,
            'away_walkover' => 0,
            'stats'         => [
                'games' => [ 'home' => 30, 'away' => 25 ],
            ],
        ];

        $point_rule = [
            'matches_win'  => 2.0,
            'matches_draw' => 1.0,
        ];

        $res = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, 6, 0 );

        $this->assertSame( 6.0, $res['home_points'] );
        $this->assertSame( 4.0, $res['away_points'] );

        // Away wins > home wins
        $stats_result['home_win'] = 1.5;
        $stats_result['away_win'] = 2.0;

        $res2 = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, 6, 0 );

        $this->assertSame( 4.0, $res2['home_points'] );
        $this->assertSame( 6.0, $res2['away_points'] );

        // Equal wins -> draw points
        $stats_result['home_win'] = 2.0;
        $stats_result['away_win'] = 2.0;

        $res3 = Result_Calculator::calculate_points_from_stats( $stats_result, $point_rule, 6, 0 );

        $this->assertSame( 5.0, $res3['home_points'] );
        $this->assertSame( 5.0, $res3['away_points'] );
    }

    public function test_determine_winner_and_loser_walkover_direction(): void {
        // Custom walkover = home (home team is awarded the win)
        $res1 = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, 1, [ 'walkover' => 'home' ] );
        $this->assertSame( 10, $res1['winner_id'] );
        $this->assertSame( 20, $res1['loser_id'] );

        // Custom walkover = away (away team is awarded the win)
        $res2 = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, 1, [ 'walkover' => 'away' ] );
        $this->assertSame( 20, $res2['winner_id'] );
        $this->assertSame( 10, $res2['loser_id'] );

        // Fallback to points when direction not specified
        $res3 = Result_Calculator::determine_winner_and_loser( 4.0, 2.0, 10, 20, 1, [] );
        $this->assertSame( 10, $res3['winner_id'] );
        $this->assertSame( 20, $res3['loser_id'] );

        $res4 = Result_Calculator::determine_winner_and_loser( 2.0, 4.0, 10, 20, 1, [] );
        $this->assertSame( 20, $res4['winner_id'] );
        $this->assertSame( 10, $res4['loser_id'] );
    }

    public function test_determine_winner_and_loser_withdrawn_retired_and_bye(): void {
        // Withdrawn
        $res_withdrawn = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, 7, [] );
        $this->assertSame( -1, $res_withdrawn['winner_id'] );
        $this->assertSame( -1, $res_withdrawn['loser_id'] );

        // Retired away
        $res_retired = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, 2, [ 'retired' => 'away' ] );
        $this->assertSame( 10, $res_retired['winner_id'] );
        $this->assertSame( 20, $res_retired['loser_id'] );

        // Bye / team id -1
        $res_bye_home = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, -1, 20 );
        $this->assertSame( 20, $res_bye_home['winner_id'] );
        $this->assertSame( 0, $res_bye_home['loser_id'] );

        // Bye / team id '-1'
        $res_bye_away = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, '-1' );
        $this->assertSame( 10, $res_bye_away['winner_id'] );
        $this->assertSame( 0, $res_bye_away['loser_id'] );
    }

    public function test_calculate_stats_from_rubbers_with_mixed_type_ids(): void {
        $rubbers = [
            (object) [
                'winner_id'   => 101, // int winner
                'loser_id'    => '102',
                'status'      => 0,
                'home_points' => '3.0',
                'away_points' => 0.0,
            ],
            (object) [
                'winner_id'   => '102', // string winner
                'loser_id'    => 101,
                'status'      => 1, // Walkover
                'home_points' => 0,
                'away_points' => '3.0',
            ],
            (object) [
                'winner_id'   => -1, // Draw
                'status'      => 3,
                'home_points' => 1.5,
                'away_points' => 1.5,
            ],
        ];

        // Pass integer home_id and string away_id
        $stats = Result_Calculator::calculate_stats_from_rubbers( $rubbers, 101, '102' );

        $this->assertSame( 1, $stats['home_win'] );
        $this->assertSame( 1, $stats['away_win'] );
        $this->assertSame( 1, $stats['draw'] );
        $this->assertSame( 1, $stats['home_walkover'] );
        $this->assertSame( 0, $stats['away_walkover'] );
        $this->assertSame( 4.5, $stats['home_points'] );
        $this->assertSame( 4.5, $stats['away_points'] );
    }

    public function test_calculate_aggregate_result_mixed_ids(): void {
        // Current Leg (Leg 2): Home (101) = 4, Away (102) = 1.
        // Linked Leg (Leg 1): Home (102) = 4, Away (101) = 2.
        // Aggregate for Home (101): Leg 2 Home (4) + Leg 1 Away (2) = 6.
        // Aggregate for Away (102): Leg 2 Away (1) + Leg 1 Home (4) = 5.
        $res = Result_Calculator::calculate_aggregate_result(
            current_home_points: 4.0,
            current_away_points: 1.0,
            linked_home_points: 4.0,
            linked_away_points: 2.0,
            home_team_id: 101,
            away_team_id: '102'
        );

        $this->assertSame( 6.0, $res['home_points_tie'] );
        $this->assertSame( 5.0, $res['away_points_tie'] );
        $this->assertSame( 101, $res['winner_id_tie'] );
        $this->assertSame( '102', $res['loser_id_tie'] );
    }

    public function test_determine_winner_and_loser_status_only_and_custom_only(): void {
        // Status only: withdrawn (status 7) with empty custom.
        $res_withdrawn_status = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, Fixture_Status::WITHDRAWN->value, [] );
        $this->assertSame( -1, $res_withdrawn_status['winner_id'] );
        $this->assertSame( -1, $res_withdrawn_status['loser_id'] );

        // Custom only: withdrawn flag with null status.
        $res_withdrawn_custom = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'withdrawn' => true ] );
        $this->assertSame( -1, $res_withdrawn_custom['winner_id'] );
        $this->assertSame( -1, $res_withdrawn_custom['loser_id'] );

        // Status only: walkover (status 1) without direction falls back to score comparison.
        $res_walkover_status = Result_Calculator::determine_winner_and_loser( 3.0, 1.0, 10, 20, Fixture_Status::WALKOVER->value, [] );
        $this->assertSame( 10, $res_walkover_status['winner_id'] );
        $this->assertSame( 20, $res_walkover_status['loser_id'] );

        // Custom only: walkover direction home.
        $res_walkover_custom_home = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'walkover' => 'home' ] );
        $this->assertSame( 10, $res_walkover_custom_home['winner_id'] );
        $this->assertSame( 20, $res_walkover_custom_home['loser_id'] );

        // Custom only: walkover direction away.
        $res_walkover_custom_away = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'walkover' => 'away' ] );
        $this->assertSame( 20, $res_walkover_custom_away['winner_id'] );
        $this->assertSame( 10, $res_walkover_custom_away['loser_id'] );

        // Status only: retired (status 2) without direction yields (0, 0).
        $res_retired_status = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, Fixture_Status::RETIRED->value, [] );
        $this->assertSame( 0, $res_retired_status['winner_id'] );
        $this->assertSame( 0, $res_retired_status['loser_id'] );

        // Custom only: retired direction away (away conceded -> home wins).
        $res_retired_custom_away = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'retired' => 'away' ] );
        $this->assertSame( 10, $res_retired_custom_away['winner_id'] );
        $this->assertSame( 20, $res_retired_custom_away['loser_id'] );

        // Custom only: retired direction home (home conceded -> away wins).
        $res_retired_custom_home = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'retired' => 'home' ] );
        $this->assertSame( 20, $res_retired_custom_home['winner_id'] );
        $this->assertSame( 10, $res_retired_custom_home['loser_id'] );

        // Custom only: retired direction unspecified yields (0, 0).
        $res_retired_custom_unspecified = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'retired' => 'yes' ] );
        $this->assertSame( 0, $res_retired_custom_unspecified['winner_id'] );
        $this->assertSame( 0, $res_retired_custom_unspecified['loser_id'] );

        // Status only: shared (status 3) with empty custom.
        $res_shared_status = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, Fixture_Status::SHARED->value, [] );
        $this->assertSame( -1, $res_shared_status['winner_id'] );
        $this->assertSame( -1, $res_shared_status['loser_id'] );

        // Custom only: shared flag with null status.
        $res_shared_custom = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'share' => true ] );
        $this->assertSame( -1, $res_shared_custom['winner_id'] );
        $this->assertSame( -1, $res_shared_custom['loser_id'] );
    }

    public function test_determine_winner_and_loser_walkover_fallback_draw(): void {
        // Walkover status with tied scores falls back to draw (-1, -1).
        $res_tied = Result_Calculator::determine_winner_and_loser( 2.0, 2.0, 10, 20, Fixture_Status::WALKOVER->value, [] );
        $this->assertSame( -1, $res_tied['winner_id'] );
        $this->assertSame( -1, $res_tied['loser_id'] );

        // Custom walkover with unrecognized direction and tied scores.
        $res_custom_tied = Result_Calculator::determine_winner_and_loser( 3.5, 3.5, 10, 20, null, [ 'walkover' => 'unrecognized' ] );
        $this->assertSame( -1, $res_custom_tied['winner_id'] );
        $this->assertSame( -1, $res_custom_tied['loser_id'] );
    }

    public function test_determine_winner_and_loser_retired_home(): void {
        // When home team retires ('home'), away team is awarded the win.
        $res = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, Fixture_Status::RETIRED->value, [ 'retired' => 'home' ] );
        $this->assertSame( 20, $res['winner_id'] );
        $this->assertSame( 10, $res['loser_id'] );
    }

    public function test_determine_winner_and_loser_retired_unspecified(): void {
        // Retirement with invalid/unrecognized direction string returns 0, 0.
        $res_invalid = Result_Calculator::determine_winner_and_loser( 1.0, 2.0, 10, 20, Fixture_Status::RETIRED->value, [ 'retired' => 'unknown_direction' ] );
        $this->assertSame( 0, $res_invalid['winner_id'] );
        $this->assertSame( 0, $res_invalid['loser_id'] );

        // Retirement with empty string returns 0, 0.
        $res_empty = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, Fixture_Status::RETIRED->value, [ 'retired' => '' ] );
        $this->assertSame( 0, $res_empty['winner_id'] );
        $this->assertSame( 0, $res_empty['loser_id'] );
    }

    public function test_determine_winner_and_loser_shared(): void {
        // Status SHARED (3) returns -1, -1.
        $res_status = Result_Calculator::determine_winner_and_loser( 4.0, 2.0, 10, 20, Fixture_Status::SHARED->value );
        $this->assertSame( -1, $res_status['winner_id'] );
        $this->assertSame( -1, $res_status['loser_id'] );

        // Custom share flag returns -1, -1 regardless of points.
        $res_custom = Result_Calculator::determine_winner_and_loser( 6.0, 0.0, 10, 20, null, [ 'share' => '1' ] );
        $this->assertSame( -1, $res_custom['winner_id'] );
        $this->assertSame( -1, $res_custom['loser_id'] );
    }

    public function test_determine_winner_and_loser_bye_away(): void {
        // Away team is bye placeholder '-1', home team wins and loser is 0.
        $res = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, '-1' );
        $this->assertSame( 10, $res['winner_id'] );
        $this->assertSame( 0, $res['loser_id'] );

        // Away team is bye integer -1.
        $res_int = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, -1 );
        $this->assertSame( 10, $res_int['winner_id'] );
        $this->assertSame( 0, $res_int['loser_id'] );
    }

    public function test_determine_winner_and_loser_precedence(): void {
        // 1. Withdrawn takes precedence over Walkover.
        $res_w_wo = Result_Calculator::determine_winner_and_loser( 4.0, 0.0, 10, 20, Fixture_Status::WITHDRAWN->value, [ 'walkover' => 'home' ] );
        $this->assertSame( -1, $res_w_wo['winner_id'] );
        $this->assertSame( -1, $res_w_wo['loser_id'] );

        // 2. Withdrawn takes precedence over Bye.
        $res_w_bye = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, -1, 20, Fixture_Status::WITHDRAWN->value, [] );
        $this->assertSame( -1, $res_w_bye['winner_id'] );
        $this->assertSame( -1, $res_w_bye['loser_id'] );

        // 3. Walkover takes precedence over Retired.
        $res_wo_ret = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, Fixture_Status::WALKOVER->value, [ 'walkover' => 'home', 'retired' => 'home' ] );
        $this->assertSame( 10, $res_wo_ret['winner_id'] );
        $this->assertSame( 20, $res_wo_ret['loser_id'] );

        // 4. Walkover takes precedence over Bye.
        $res_wo_bye = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, -1, 20, Fixture_Status::WALKOVER->value, [ 'walkover' => 'away' ] );
        $this->assertSame( 20, $res_wo_bye['winner_id'] );
        $this->assertSame( -1, $res_wo_bye['loser_id'] );

        // 5. Retired takes precedence over Shared.
        $res_ret_sh = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 10, 20, Fixture_Status::RETIRED->value, [ 'retired' => 'away', 'share' => true ] );
        $this->assertSame( 10, $res_ret_sh['winner_id'] );
        $this->assertSame( 20, $res_ret_sh['loser_id'] );

        // 6. Retired takes precedence over Bye.
        $res_ret_bye = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, -1, 20, Fixture_Status::RETIRED->value, [ 'retired' => 'home' ] );
        $this->assertSame( 20, $res_ret_bye['winner_id'] );
        $this->assertSame( -1, $res_ret_bye['loser_id'] );

        // 7. Shared takes precedence over Bye.
        $res_sh_bye = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, -1, 20, Fixture_Status::SHARED->value, [] );
        $this->assertSame( -1, $res_sh_bye['winner_id'] );
        $this->assertSame( -1, $res_sh_bye['loser_id'] );

        // 8. Bye takes precedence over Points.
        $res_bye_pts = Result_Calculator::determine_winner_and_loser( 10.0, 0.0, -1, 20, null, [] );
        $this->assertSame( 20, $res_bye_pts['winner_id'] );
        $this->assertSame( 0, $res_bye_pts['loser_id'] );
    }

    public function test_determine_winner_and_loser_mixed_id_types(): void {
        // String team IDs.
        $res_str = Result_Calculator::determine_winner_and_loser( 4.0, 2.0, 'team_1', 'team_2' );
        $this->assertSame( 'team_1', $res_str['winner_id'] );
        $this->assertSame( 'team_2', $res_str['loser_id'] );

        // Mixed types: int home, string away.
        $res_mixed_home = Result_Calculator::determine_winner_and_loser( 3.0, 1.0, 101, 'team_2' );
        $this->assertSame( 101, $res_mixed_home['winner_id'] );
        $this->assertSame( 'team_2', $res_mixed_home['loser_id'] );

        // Mixed types: string home, int away.
        $res_mixed_away = Result_Calculator::determine_winner_and_loser( 1.0, 3.0, 'team_1', 202 );
        $this->assertSame( 202, $res_mixed_away['winner_id'] );
        $this->assertSame( 'team_1', $res_mixed_away['loser_id'] );

        // Mixed types with draw.
        $res_mixed_draw = Result_Calculator::determine_winner_and_loser( 2.0, 2.0, 101, 'team_2' );
        $this->assertSame( -1, $res_mixed_draw['winner_id'] );
        $this->assertSame( -1, $res_mixed_draw['loser_id'] );

        // Mixed types with walkover.
        $res_mixed_wo = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, 'team_1', 202, null, [ 'walkover' => 'away' ] );
        $this->assertSame( 202, $res_mixed_wo['winner_id'] );
        $this->assertSame( 'team_1', $res_mixed_wo['loser_id'] );
    }

    public function test_determine_winner_and_loser_nan_scores(): void {
        // Home points NaN returns draw (-1, -1).
        $res_nan_home = Result_Calculator::determine_winner_and_loser( NAN, 2.0, 10, 20 );
        $this->assertSame( -1, $res_nan_home['winner_id'] );
        $this->assertSame( -1, $res_nan_home['loser_id'] );

        // Away points NaN returns draw (-1, -1).
        $res_nan_away = Result_Calculator::determine_winner_and_loser( 2.0, NAN, 10, 20 );
        $this->assertSame( -1, $res_nan_away['winner_id'] );
        $this->assertSame( -1, $res_nan_away['loser_id'] );

        // Both points NaN returns draw (-1, -1).
        $res_nan_both = Result_Calculator::determine_winner_and_loser( NAN, NAN, 10, 20 );
        $this->assertSame( -1, $res_nan_both['winner_id'] );
        $this->assertSame( -1, $res_nan_both['loser_id'] );

        // Walkover score fallback with NaN points returns draw (-1, -1).
        $res_wo_nan = Result_Calculator::determine_winner_and_loser( NAN, 2.0, 10, 20, Fixture_Status::WALKOVER->value, [] );
        $this->assertSame( -1, $res_wo_nan['winner_id'] );
        $this->assertSame( -1, $res_wo_nan['loser_id'] );
    }

    public function test_determine_winner_and_loser_both_byes(): void {
        // Both teams are integer -1 placeholder.
        $res_both_int = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, -1, -1 );
        $this->assertSame( -1, $res_both_int['winner_id'] );
        $this->assertSame( 0, $res_both_int['loser_id'] );

        // Both teams are string '-1' placeholder.
        $res_both_str = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, '-1', '-1' );
        $this->assertSame( '-1', $res_both_str['winner_id'] );
        $this->assertSame( 0, $res_both_str['loser_id'] );

        // Mixed: home string '-1', away int -1.
        $res_mixed_str_int = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, '-1', -1 );
        $this->assertSame( -1, $res_mixed_str_int['winner_id'] );
        $this->assertSame( 0, $res_mixed_str_int['loser_id'] );

        // Mixed: home int -1, away string '-1'.
        $res_mixed_int_str = Result_Calculator::determine_winner_and_loser( 0.0, 0.0, -1, '-1' );
        $this->assertSame( '-1', $res_mixed_int_str['winner_id'] );
        $this->assertSame( 0, $res_mixed_int_str['loser_id'] );
    }
}
