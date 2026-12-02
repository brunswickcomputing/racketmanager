<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Match_Outcome_Policy;

final class Match_Outcome_Policy_Test extends TestCase {

    public function test_determine_winner_and_loser_home_points_win(): void {
        $outcome = Match_Outcome_Policy::determine_winner_and_loser( 6.0, 4.0, 10, 20 );
        $this->assertSame( 10, $outcome['winner_id'] );
        $this->assertSame( 20, $outcome['loser_id'] );
    }

    public function test_determine_winner_and_loser_away_points_win(): void {
        $outcome = Match_Outcome_Policy::determine_winner_and_loser( 2.0, 5.0, 10, 20 );
        $this->assertSame( 20, $outcome['winner_id'] );
        $this->assertSame( 10, $outcome['loser_id'] );
    }

    public function test_determine_winner_and_loser_draw(): void {
        $outcome = Match_Outcome_Policy::determine_winner_and_loser( 3.0, 3.0, 10, 20 );
        $this->assertSame( -1, $outcome['winner_id'] );
        $this->assertSame( -1, $outcome['loser_id'] );
    }

    public function test_determine_winner_and_loser_withdrawn(): void {
        $via_status = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, 10, 20, Fixture_Status::WITHDRAWN->value );
        $this->assertSame( -1, $via_status['winner_id'] );
        $this->assertSame( -1, $via_status['loser_id'] );

        $via_custom = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'withdrawn' => true ] );
        $this->assertSame( -1, $via_custom['winner_id'] );
        $this->assertSame( -1, $via_custom['loser_id'] );
    }

    public function test_determine_winner_and_loser_walkover(): void {
        $home_win = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'walkover' => 'home' ] );
        $this->assertSame( 10, $home_win['winner_id'] );
        $this->assertSame( 20, $home_win['loser_id'] );

        $away_win = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'walkover' => 'away' ] );
        $this->assertSame( 20, $away_win['winner_id'] );
        $this->assertSame( 10, $away_win['loser_id'] );

        // Fallback to points if no direction specified
        $points_fallback = Match_Outcome_Policy::determine_winner_and_loser( 5.0, 1.0, 10, 20, Fixture_Status::WALKOVER->value, [] );
        $this->assertSame( 10, $points_fallback['winner_id'] );
        $this->assertSame( 20, $points_fallback['loser_id'] );
    }

    public function test_determine_winner_and_loser_retired(): void {
        $away_ret = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'retired' => 'away' ] );
        $this->assertSame( 10, $away_ret['winner_id'] );
        $this->assertSame( 20, $away_ret['loser_id'] );

        $home_ret = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'retired' => 'home' ] );
        $this->assertSame( 20, $home_ret['winner_id'] );
        $this->assertSame( 10, $home_ret['loser_id'] );

        $no_dir = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, 10, 20, Fixture_Status::RETIRED->value, [] );
        $this->assertSame( 0, $no_dir['winner_id'] );
        $this->assertSame( 0, $no_dir['loser_id'] );
    }

    public function test_determine_winner_and_loser_shared(): void {
        $via_status = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, 10, 20, Fixture_Status::SHARED->value );
        $this->assertSame( -1, $via_status['winner_id'] );
        $this->assertSame( -1, $via_status['loser_id'] );

        $via_custom = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, 10, 20, null, [ 'share' => true ] );
        $this->assertSame( -1, $via_custom['winner_id'] );
        $this->assertSame( -1, $via_custom['loser_id'] );
    }

    public function test_determine_winner_and_loser_byes(): void {
        $home_bye = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, -1, 20 );
        $this->assertSame( 20, $home_bye['winner_id'] );
        $this->assertSame( 0, $home_bye['loser_id'] );

        $away_bye = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, 10, -1 );
        $this->assertSame( 10, $away_bye['winner_id'] );
        $this->assertSame( 0, $away_bye['loser_id'] );

        $home_bye_string = Match_Outcome_Policy::determine_winner_and_loser( 0.0, 0.0, '-1', '20' );
        $this->assertSame( '20', $home_bye_string['winner_id'] );
        $this->assertSame( 0, $home_bye_string['loser_id'] );
    }

    public function test_determine_winner_and_loser_placeholders(): void {
        $outcome = Match_Outcome_Policy::determine_winner_and_loser( 4.0, 1.0, '1_semi_1', '1_semi_2' );
        $this->assertSame( '1_semi_1', $outcome['winner_id'] );
        $this->assertSame( '1_semi_2', $outcome['loser_id'] );
    }
}
