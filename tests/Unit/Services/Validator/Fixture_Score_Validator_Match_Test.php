<?php
declare(strict_types=1);

namespace {
    // Mock __ function if it doesn't exist in the environment
    if ( ! function_exists( '__' ) ) {
        function __( $text, $domain ) {
            return $text;
        }
    }
}

namespace Racketmanager\Tests\Unit\Services\Validator {

    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;
    use Racketmanager\Domain\Scoring\Scoring_Context;
    use Racketmanager\Services\Validator\Score_Validation_Service;

    class Fixture_Score_Validator_Match_Test extends TestCase {

        private $validator;

        protected function setUp(): void {
            parent::setUp();
            $this->validator = new Score_Validation_Service();
        }

        private function create_scoring_context( $overrides = [] ): Scoring_Context {
            $data = [
                'num_sets_to_win' => 2,
                'scoring_type'    => 'TB',
                'point_rule'      => [ 'match_result' => 'sets' ],
                'is_championship' => false,
                'final_round'     => null,
                'num_rubbers'     => null,
                'leg'             => null,
                'num_sets'        => 3,
            ];

            foreach ( $overrides as $key => $value ) {
                $data[ $key ] = $value;
            }

            return new Scoring_Context(
                num_sets_to_win: $data['num_sets_to_win'],
                scoring_type:    $data['scoring_type'],
                point_rule:      $data['point_rule'],
                is_championship: $data['is_championship'],
                final_round:     $data['final_round'],
                num_rubbers:     $data['num_rubbers'],
                leg:             $data['leg'],
                num_sets:        $data['num_sets']
            );
        }

        public function test_validate_complete_match_2_0(): void {
            $context = $this->create_scoring_context();
            $sets = [
                1 => [ 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ],
                2 => [ 'player1' => '6', 'player2' => '2', 'tiebreak' => '' ],
                3 => [ 'player1' => '', 'player2' => '', 'tiebreak' => '' ],
            ];

            $this->validator->validate( $context, $sets, null, 'set_' );

            $this->assertFalse( $this->validator->get_error() );
            $this->assertEquals( 2, $this->validator->get_home_points() );
            $this->assertEquals( 0, $this->validator->get_away_points() );

            $stats = $this->validator->get_stats();
            $this->assertEquals( 2, $stats['sets']['home'] );
            $this->assertEquals( 0, $stats['sets']['away'] );
            $this->assertEquals( 12, $stats['games']['home'] );
            $this->assertEquals( 6, $stats['games']['away'] );

            $validated_sets = $this->validator->get_sets();
            $this->assertTrue( $validated_sets[1]['completed'] );
            $this->assertTrue( $validated_sets[2]['completed'] );
            $this->assertFalse( $validated_sets[3]['completed'] );
            $this->assertEquals( 'null', $validated_sets[3]['settype'] );
        }

        #[DataProvider( 'points_outcome_scenarios_provider' )]
        public function test_validate_points_outcomes(
            array $sets,
            ?string $match_status,
            float|int $expected_home_points,
            float|int $expected_away_points
        ): void {
            $context = $this->create_scoring_context();

            $this->validator->validate( $context, $sets, $match_status, 'set_' );

            $this->assertFalse( $this->validator->get_error() );
            $this->assertEquals( $expected_home_points, $this->validator->get_home_points() );
            $this->assertEquals( $expected_away_points, $this->validator->get_away_points() );
        }

        public static function points_outcome_scenarios_provider(): array {
            return [
                'complete match 2-1' => [
                    'sets' => [
                        1 => [ 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ],
                        2 => [ 'player1' => '4', 'player2' => '6', 'tiebreak' => '' ],
                        3 => [ 'player1' => '6', 'player2' => '0', 'tiebreak' => '' ],
                    ],
                    'match_status' => null,
                    'expected_home_points' => 2,
                    'expected_away_points' => 1,
                ],
                'retired match player 1' => [
                    'sets' => [
                        1 => [ 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ],
                        2 => [ 'player1' => '1', 'player2' => '2', 'tiebreak' => '' ],
                        3 => [ 'player1' => '', 'player2' => '', 'tiebreak' => '' ],
                    ],
                    // Retirement mid-set is accepted; remaining sets are awarded to the opponent.
                    'match_status' => 'retired_player1',
                    'expected_home_points' => 1,
                    'expected_away_points' => 2,
                ],
                'abandoned match 6-2 3-2 leader below min_win' => [
                    'sets' => [
                        1 => [ 'player1' => '6', 'player2' => '2', 'tiebreak' => '' ],
                        2 => [ 'player1' => '3', 'player2' => '2', 'tiebreak' => '' ],
                        3 => [ 'player1' => '', 'player2' => '', 'tiebreak' => '' ],
                    ],
                    // Set 1 won by home (1 pt). Set 2 is uncompleted (< min_win 6), so remaining 2 sets are shared equally: 1.0 + 2*0.5 = 2.0 home, 1.0 away.
                    'match_status' => 'abandoned',
                    'expected_home_points' => 2.0,
                    'expected_away_points' => 1.0,
                ],
                'abandoned match 6-2 2-6 1-0' => [
                    'sets' => [
                        1 => [ 'player1' => '6', 'player2' => '2', 'tiebreak' => '' ],
                        2 => [ 'player1' => '2', 'player2' => '6', 'tiebreak' => '' ],
                        3 => [ 'player1' => '1', 'player2' => '0', 'tiebreak' => '' ],
                    ],
                    // Set 1 won by home (1 pt), set 2 won by away (1 pt). Set 3 is uncompleted, so remaining 1 set shared equally: 1.5 / 1.5.
                    'match_status' => 'abandoned',
                    'expected_home_points' => 1.5,
                    'expected_away_points' => 1.5,
                ],
                'abandoned match 3-2 in set 1' => [
                    'sets' => [
                        1 => [ 'player1' => '3', 'player2' => '2', 'tiebreak' => '' ],
                        2 => [ 'player1' => '', 'player2' => '', 'tiebreak' => '' ],
                        3 => [ 'player1' => '', 'player2' => '', 'tiebreak' => '' ],
                    ],
                    // Set 1 uncompleted, 0 sets won, 3 unplayed sets shared equally: 1.5 / 1.5.
                    'match_status' => 'abandoned',
                    'expected_home_points' => 1.5,
                    'expected_away_points' => 1.5,
                ],
                'walkover match player 1' => [
                    'sets' => [
                        1 => [ 'player1' => '', 'player2' => '', 'tiebreak' => '' ],
                        2 => [ 'player1' => '', 'player2' => '', 'tiebreak' => '' ],
                        3 => [ 'player1' => '', 'player2' => '', 'tiebreak' => '' ],
                    ],
                    // Walkover: home is awarded the match (num_sets_to_win = 2); away gets 0, as no forwalkover_rubber penalty is configured.
                    'match_status' => 'walkover_player1',
                    'expected_home_points' => 2,
                    'expected_away_points' => 0,
                ],
            ];
        }

        #[DataProvider( 'error_scoring_scenarios_provider' )]
        public function test_validate_error_scoring_scenarios(
            array $sets,
            string $prefix,
            string $expected_err_fld,
            ?string $expected_err_msg = null
        ): void {
            $context = $this->create_scoring_context();

            $this->validator->validate( $context, $sets, null, $prefix );

            $this->assertTrue( $this->validator->get_error() );
            $this->assertContains( $expected_err_fld, $this->validator->get_err_flds() );
            if ( $expected_err_msg !== null ) {
                $this->assertContains( $expected_err_msg, $this->validator->get_err_msgs() );
            }
        }

        public static function error_scoring_scenarios_provider(): array {
            return [
                'invalid tied score in match' => [
                    'sets' => [
                        1 => [ 'player1' => '6', 'player2' => '6', 'tiebreak' => '' ],
                        2 => [ 'player1' => '6', 'player2' => '2', 'tiebreak' => '' ],
                        3 => [ 'player1' => '', 'player2' => '', 'tiebreak' => '' ],
                    ],
                    'prefix' => 'set_',
                    'expected_err_fld' => 'set_1_player1',
                    'expected_err_msg' => null,
                ],
                'too many sets entered' => [
                    'sets' => [
                        1 => [ 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ],
                        2 => [ 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ],
                        3 => [ 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ],
                    ],
                    'prefix' => 'set_',
                    'expected_err_fld' => 'set_3_player1',
                    'expected_err_msg' => 'Set score should be empty',
                ],
                'tiebreak required' => [
                    'sets' => [
                        1 => [ 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ],
                        2 => [ 'player1' => '4', 'player2' => '6', 'tiebreak' => '' ],
                        3 => [ 'player1' => '7', 'player2' => '6', 'tiebreak' => '' ],
                    ],
                    'prefix' => 'set_1_',
                    'expected_err_fld' => 'set_1_3_tiebreak',
                    'expected_err_msg' => 'Tie break score required',
                ],
            ];
        }

        public function test_validate_mtb_set_score_no_tiebreak_required(): void {
            // Simulating MTB set with 9-11 score.
            // According to Set_Type_Rules::info('MTB'):
            // min_win = 10, tiebreak_allowed = false, tiebreak_set = null

            // We use standard context but we need to ensure the set_type is MTB for the 3rd set.
            // Score_Validation_Service::validate calls Set_Type_Rules::type
            // and Set_Type_Rules::info.
            // We set up the context so Set_Type_Rules::type returns 'MTB'.

            $context = $this->create_scoring_context(
                [
                    'scoring_type' => 'MTB',
                    'num_sets' => 3,
                ]
            );

            $sets = [
                1 => [ 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ],
                2 => [ 'player1' => '4', 'player2' => '6', 'tiebreak' => '' ],
                3 => [ 'player1' => '9', 'player2' => '11', 'tiebreak' => '' ],
            ];

            $this->validator->validate( $context, $sets, null, 'set_1_' );

            // MTB should not require a tiebreak score
            $this->assertNotContains( 'set_1_3_tiebreak', $this->validator->get_err_flds(), 'MTB should not require a tiebreak score' );
        }
    }
}
