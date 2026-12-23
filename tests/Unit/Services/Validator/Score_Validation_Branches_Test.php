<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Validator;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;
use Racketmanager\Domain\Scoring\Scoring_Context;
use Racketmanager\Services\Validator\Score_Validation_Service;

class Score_Validation_Branches_Test extends TestCase {

    private Score_Validation_Service $validator;

    protected function setUp(): void {
        parent::setUp();
        $this->validator = new Score_Validation_Service();
    }

    private function create_context( int $num_sets_to_win = 2, int $num_sets = 3 ): Scoring_Context {
        return new Scoring_Context(
            num_sets_to_win: $num_sets_to_win,
            scoring_type: 'TB',
            point_rule: array( 'match_result' => 'sets' ),
            is_championship: false,
            final_round: null,
            num_rubbers: null,
            leg: null,
            num_sets: $num_sets
        );
    }

    public function test_sets_after_match_won_receive_null_set_type_and_error_if_scores_entered(): void {
        $context = $this->create_context( num_sets_to_win: 2, num_sets: 3 );
        $sets    = array(
            1 => array( 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ),
            2 => array( 'player1' => '6', 'player2' => '2', 'tiebreak' => '' ),
            3 => array( 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ),
        );

        $this->validator->validate( $context, $sets, null, 'set_' );

        $this->assertTrue( $this->validator->get_error() );
        $this->assertContains( 'set_3_player1', $this->validator->get_err_flds() );
        $this->assertContains( 'set_3_player2', $this->validator->get_err_flds() );
        $this->assertContains( 'Set score should be empty', $this->validator->get_err_msgs() );

        $validated_sets = $this->validator->get_sets();
        $this->assertSame( 'null', $validated_sets[3]['settype'] );
    }

    public function test_retired_match_sets_after_retired_set_get_null_set_type(): void {
        $context = $this->create_context( num_sets_to_win: 2, num_sets: 3 );
        $sets    = array(
            1 => array( 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ),
            2 => array( 'player1' => '2', 'player2' => '3', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $this->validator->validate( $context, $sets, Fixture_Result_Status::from_form_value( 'retired_player1' ), 'set_' );

        $this->assertFalse( $this->validator->get_error() );

        $validated_sets = $this->validator->get_sets();
        $this->assertSame( 'TB', $validated_sets[1]['settype'] );
        $this->assertSame( 'TB', $validated_sets[2]['settype'] );
        $this->assertSame( 'null', $validated_sets[3]['settype'] );
    }

    public function test_abandoned_match_sets_after_abandonment_index_get_null_set_type(): void {
        $context = $this->create_context( num_sets_to_win: 2, num_sets: 3 );
        $sets    = array(
            1 => array( 'player1' => '6', 'player2' => '4', 'tiebreak' => '' ),
            2 => array( 'player1' => '1', 'player2' => '1', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $this->validator->validate( $context, $sets, Fixture_Result_Status::from_form_value( 'abandoned' ), 'set_' );

        $this->assertFalse( $this->validator->get_error() );

        $validated_sets = $this->validator->get_sets();
        $this->assertSame( 'TB', $validated_sets[1]['settype'] );
        $this->assertSame( 'TB', $validated_sets[2]['settype'] );
        $this->assertSame( 'null', $validated_sets[3]['settype'] );
    }

    public function test_retired_match_with_no_scored_sets_passes_validation_and_sets_all_set_types_to_null(): void {
        $context = $this->create_context( num_sets_to_win: 2, num_sets: 3 );
        $sets    = array(
            1 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
            2 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $this->validator->validate( $context, $sets, Fixture_Result_Status::from_form_value( 'retired_player1' ), 'set_' );

        $this->assertFalse( $this->validator->get_error() );
        $this->assertEmpty( $this->validator->get_err_msgs() );

        $validated_sets = $this->validator->get_sets();
        $this->assertSame( 'null', $validated_sets[1]['settype'] );
        $this->assertSame( 'null', $validated_sets[2]['settype'] );
        $this->assertSame( 'null', $validated_sets[3]['settype'] );
    }

    public function test_abandoned_match_with_no_scored_sets_passes_validation_and_sets_all_set_types_to_null(): void {
        $context = $this->create_context( num_sets_to_win: 2, num_sets: 3 );
        $sets    = array(
            1 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
            2 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
            3 => array( 'player1' => '', 'player2' => '', 'tiebreak' => '' ),
        );

        $this->validator->validate( $context, $sets, Fixture_Result_Status::from_form_value( 'abandoned' ), 'set_' );

        $this->assertFalse( $this->validator->get_error() );
        $this->assertEmpty( $this->validator->get_err_msgs() );

        $validated_sets = $this->validator->get_sets();
        $this->assertSame( 'null', $validated_sets[1]['settype'] );
        $this->assertSame( 'null', $validated_sets[2]['settype'] );
        $this->assertSame( 'null', $validated_sets[3]['settype'] );
    }
}
