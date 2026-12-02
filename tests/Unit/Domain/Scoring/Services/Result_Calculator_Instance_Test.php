<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Scoring\Services;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Scoring\Services\Result_Calculator;

final class Result_Calculator_Instance_Test extends TestCase {

    private function make_fixture( string|int|null $home_team, string|int|null $away_team, string $home_points, string $away_points ): Fixture {
        $fixture = new Fixture();
        $fixture->set_home_team( $home_team );
        $fixture->set_away_team( $away_team );
        $fixture->set_home_points( $home_points );
        $fixture->set_away_points( $away_points );

        return $fixture;
    }

    public function test_determine_and_apply_winner_and_loser_applies_outcome_to_fixture(): void {
        $fixture = $this->make_fixture( '10', '20', '2', '0' );

        $outcome = ( new Result_Calculator() )->determine_and_apply_winner_and_loser( $fixture, 2.0, 0.0 );

        $this->assertSame( 10, $outcome['winner_id'] );
        $this->assertSame( 20, $outcome['loser_id'] );
        $this->assertSame( 10, $fixture->get_winner_id() );
        $this->assertSame( 20, $fixture->get_loser_id() );
    }

    public function test_determine_and_apply_winner_and_loser_handles_unassigned_home_team(): void {
        $fixture = $this->make_fixture( null, '20', '0', '3' );

        $outcome = ( new Result_Calculator() )->determine_and_apply_winner_and_loser( $fixture, 0.0, 3.0 );

        $this->assertSame( 20, $outcome['winner_id'] );
        $this->assertSame( 20, $fixture->get_winner_id() );
    }

    public function test_determine_and_apply_winner_and_loser_leaves_non_numeric_winner_unset(): void {
        $fixture = $this->make_fixture( 'abc', '20', '2', '0' );

        $outcome = ( new Result_Calculator() )->determine_and_apply_winner_and_loser( $fixture, 2.0, 0.0 );

        $this->assertSame( 'abc', $outcome['winner_id'] );
        $this->assertNull( $fixture->get_winner_id() );
        $this->assertSame( 20, $fixture->get_loser_id() );
    }

    public function test_calculate_and_apply_aggregate_result_applies_tie_totals_to_fixture(): void {
        $fixture = $this->make_fixture( '10', '20', '4', '1' );
        $linked  = $this->make_fixture( '20', '10', '2', '3' );

        $aggregate = ( new Result_Calculator() )->calculate_and_apply_aggregate_result( $fixture, $linked );

        $this->assertSame( 7.0, $aggregate['home_points_tie'] );
        $this->assertSame( 3.0, $aggregate['away_points_tie'] );
        $this->assertSame( 7.0, $fixture->get_home_points_tie() );
        $this->assertSame( 3.0, $fixture->get_away_points_tie() );
        $this->assertSame( 10, $fixture->get_winner_id_tie() );
        $this->assertSame( 20, $fixture->get_loser_id_tie() );
    }

    public function test_calculate_and_apply_aggregate_result_handles_unassigned_team(): void {
        $fixture = $this->make_fixture( null, '20', '1', '1' );
        $linked  = $this->make_fixture( '20', null, '1', '1' );

        $aggregate = ( new Result_Calculator() )->calculate_and_apply_aggregate_result( $fixture, $linked );

        $this->assertSame( 2.0, $aggregate['home_points_tie'] );
        $this->assertSame( 2.0, $aggregate['away_points_tie'] );
        $this->assertSame( 2.0, $fixture->get_home_points_tie() );
        $this->assertSame( 2.0, $fixture->get_away_points_tie() );
    }
}
