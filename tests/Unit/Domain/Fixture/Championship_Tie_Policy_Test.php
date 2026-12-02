<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Championship_Tie_Policy;
use Racketmanager\Domain\Fixture\Fixture;

final class Championship_Tie_Policy_Test extends TestCase {

    private function make_fixture(
        string|int|null $home_team,
        string|int|null $away_team,
        string|float $home_points,
        string|float $away_points,
        ?int $leg = null,
        ?int $linked_fixture = null
    ): Fixture {
        $fixture = new Fixture();
        $fixture->set_home_team( $home_team );
        $fixture->set_away_team( $away_team );
        $fixture->set_home_points( (string) $home_points );
        $fixture->set_away_points( (string) $away_points );
        if ( null !== $leg ) {
            $fixture->set_leg( $leg );
        }
        if ( null !== $linked_fixture ) {
            $fixture->set_linked_fixture( $linked_fixture );
        }

        return $fixture;
    }

    public function test_calculate_aggregate_points(): void {
        $points = Championship_Tie_Policy::calculate_aggregate_points(
            current_home_points: 3.5,
            current_away_points: 1.5,
            linked_home_points: 4.0,
            linked_away_points: 2.0
        );

        // Home aggregate: Leg 2 Home (3.5) + Leg 1 Away (2.0) = 5.5
        // Away aggregate: Leg 2 Away (1.5) + Leg 1 Home (4.0) = 5.5
        $this->assertSame( 5.5, $points['home_points_tie'] );
        $this->assertSame( 5.5, $points['away_points_tie'] );
    }

    public function test_determine_tie_winner_and_loser_home_wins(): void {
        $result = Championship_Tie_Policy::determine_tie_winner_and_loser( 6.0, 4.0, 101, 102 );
        $this->assertSame( 101, $result['winner_id_tie'] );
        $this->assertSame( 102, $result['loser_id_tie'] );
    }

    public function test_determine_tie_winner_and_loser_away_wins(): void {
        $result = Championship_Tie_Policy::determine_tie_winner_and_loser( 3.0, 5.0, '101', '102' );
        $this->assertSame( '102', $result['winner_id_tie'] );
        $this->assertSame( '101', $result['loser_id_tie'] );
    }

    public function test_determine_tie_winner_and_loser_draw(): void {
        $result = Championship_Tie_Policy::determine_tie_winner_and_loser( 4.0, 4.0, 101, 102 );
        $this->assertSame( -1, $result['winner_id_tie'] );
        $this->assertSame( -1, $result['loser_id_tie'] );
    }

    public function test_determine_tie_winner_and_loser_bye_home_is_bye(): void {
        $result = Championship_Tie_Policy::determine_tie_winner_and_loser( 0.0, 0.0, -1, 102 );
        $this->assertSame( 102, $result['winner_id_tie'] );
        $this->assertSame( 0, $result['loser_id_tie'] );

        $result_string = Championship_Tie_Policy::determine_tie_winner_and_loser( 0.0, 0.0, '-1', '102' );
        $this->assertSame( '102', $result_string['winner_id_tie'] );
        $this->assertSame( 0, $result_string['loser_id_tie'] );
    }

    public function test_determine_tie_winner_and_loser_bye_away_is_bye(): void {
        $result = Championship_Tie_Policy::determine_tie_winner_and_loser( 0.0, 0.0, 101, -1 );
        $this->assertSame( 101, $result['winner_id_tie'] );
        $this->assertSame( 0, $result['loser_id_tie'] );

        $result_string = Championship_Tie_Policy::determine_tie_winner_and_loser( 0.0, 0.0, '101', '-1' );
        $this->assertSame( '101', $result_string['winner_id_tie'] );
        $this->assertSame( 0, $result_string['loser_id_tie'] );
    }

    public function test_determine_tie_winner_and_loser_placeholders(): void {
        // Placeholders resolved by points comparison
        $result_home_wins = Championship_Tie_Policy::determine_tie_winner_and_loser( 5.0, 2.0, '1_semi_1', '1_semi_2' );
        $this->assertSame( '1_semi_1', $result_home_wins['winner_id_tie'] );
        $this->assertSame( '1_semi_2', $result_home_wins['loser_id_tie'] );

        $result_away_wins = Championship_Tie_Policy::determine_tie_winner_and_loser( 1.0, 4.0, '1_semi_1', '1_semi_2' );
        $this->assertSame( '1_semi_2', $result_away_wins['winner_id_tie'] );
        $this->assertSame( '1_semi_1', $result_away_wins['loser_id_tie'] );

        $result_draw = Championship_Tie_Policy::determine_tie_winner_and_loser( 3.0, 3.0, '1_semi_1', '1_semi_2' );
        $this->assertSame( -1, $result_draw['winner_id_tie'] );
        $this->assertSame( -1, $result_draw['loser_id_tie'] );
    }

    public function test_calculate_and_apply_aggregate_result_with_leg2_status_variations(): void {
        // Team 10 leads 6-2 on aggregate (4-1 in leg 2, 2-1 in leg 1).
        // Leg 2 has status RETIRED, but the aggregate points decide the tie winner (Team 10).
        $fixture = $this->make_fixture( '10', '20', '4', '1', 2, 99 );
        $fixture->set_status( Fixture_Status::RETIRED->value );
        $linked = $this->make_fixture( '20', '10', '1', '2', 1, 100 );

        $aggregate = Championship_Tie_Policy::calculate_and_apply_aggregate_result( $fixture, $linked );

        $this->assertSame( 6.0, $aggregate['home_points_tie'] );
        $this->assertSame( 2.0, $aggregate['away_points_tie'] );
        $this->assertSame( 10, $aggregate['winner_id_tie'] );
        $this->assertSame( 20, $aggregate['loser_id_tie'] );
        $this->assertSame( 10, $fixture->get_winner_id_tie() );
        $this->assertSame( 20, $fixture->get_loser_id_tie() );

        // Leg 2 has status SHARED, aggregate still decides tie winner
        $fixture_shared = $this->make_fixture( '10', '20', '4', '1', 2, 99 );
        $fixture_shared->set_status( Fixture_Status::SHARED->value );
        $aggregate_shared = Championship_Tie_Policy::calculate_and_apply_aggregate_result( $fixture_shared, $linked );
        $this->assertSame( 10, $aggregate_shared['winner_id_tie'] );
        $this->assertSame( 10, $fixture_shared->get_winner_id_tie() );

        // Leg 2 has status WALKOVER with custom direction 'away', aggregate still decides tie winner
        $fixture_walkover = $this->make_fixture( '10', '20', '4', '1', 2, 99 );
        $fixture_walkover->set_status( Fixture_Status::WALKOVER->value );
        $fixture_walkover->set_custom( [ 'walkover' => 'away' ] );
        $aggregate_walkover = Championship_Tie_Policy::calculate_and_apply_aggregate_result( $fixture_walkover, $linked );
        $this->assertSame( 10, $aggregate_walkover['winner_id_tie'] );
        $this->assertSame( 10, $fixture_walkover->get_winner_id_tie() );

        // Leg 2 has status WITHDRAWN, aggregate still decides tie winner
        $fixture_withdrawn = $this->make_fixture( '10', '20', '4', '1', 2, 99 );
        $fixture_withdrawn->set_status( Fixture_Status::WITHDRAWN->value );
        $aggregate_withdrawn = Championship_Tie_Policy::calculate_and_apply_aggregate_result( $fixture_withdrawn, $linked );
        $this->assertSame( 10, $aggregate_withdrawn['winner_id_tie'] );
        $this->assertSame( 10, $fixture_withdrawn->get_winner_id_tie() );
    }

    public function test_calculate_aggregate_result_parity(): void {
        // Current Leg (Leg 2): Home (101) = 4, Away (102) = 1.
        // Linked Leg (Leg 1): Home (102) = 4, Away (101) = 2.
        // Home (101): 4 + 2 = 6. Away (102): 1 + 4 = 5.
        $res = Championship_Tie_Policy::calculate_aggregate_result(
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

    public function test_calculate_and_apply_aggregate_result_numeric_teams(): void {
        $fixture = $this->make_fixture( '10', '20', '4', '1', 2, 99 );
        $linked  = $this->make_fixture( '20', '10', '2', '3', 1, 100 );

        $aggregate = Championship_Tie_Policy::calculate_and_apply_aggregate_result( $fixture, $linked );

        $this->assertSame( 7.0, $aggregate['home_points_tie'] );
        $this->assertSame( 3.0, $aggregate['away_points_tie'] );
        $this->assertSame( 10, $aggregate['winner_id_tie'] );
        $this->assertSame( 20, $aggregate['loser_id_tie'] );

        $this->assertSame( 7.0, $fixture->get_home_points_tie() );
        $this->assertSame( 3.0, $fixture->get_away_points_tie() );
        $this->assertSame( 10, $fixture->get_winner_id_tie() );
        $this->assertSame( 20, $fixture->get_loser_id_tie() );
    }

    public function test_calculate_and_apply_aggregate_result_with_placeholders(): void {
        $fixture = $this->make_fixture( '1_semi_1', '102', '5', '1', 2, 99 );
        $linked  = $this->make_fixture( '102', '1_semi_1', '2', '2', 1, 100 );

        $aggregate = Championship_Tie_Policy::calculate_and_apply_aggregate_result( $fixture, $linked );

        // Aggregate Home (1_semi_1): 5 + 2 = 7. Away (102): 1 + 2 = 3.
        $this->assertSame( 7.0, $aggregate['home_points_tie'] );
        $this->assertSame( 3.0, $aggregate['away_points_tie'] );
        $this->assertSame( '1_semi_1', $aggregate['winner_id_tie'] );
        $this->assertSame( 102, $aggregate['loser_id_tie'] );

        // Fixture entity sets integer winner if numeric, null for placeholders
        $this->assertNull( $fixture->get_winner_id_tie() );
        $this->assertSame( 102, $fixture->get_loser_id_tie() );
    }

    public function test_can_calculate_tie(): void {
        $fixture = $this->make_fixture( '10', '20', '3', '1', 2, 99 );
        $linked  = $this->make_fixture( '20', '10', '2', '2', 1, 100 );
        $linked->set_winner_id( 20 );

        $this->assertTrue( Championship_Tie_Policy::can_calculate_tie( $fixture, $linked ) );

        // Leg not 2
        $fixture_leg1 = $this->make_fixture( '10', '20', '3', '1', 1, 99 );
        $this->assertFalse( Championship_Tie_Policy::can_calculate_tie( $fixture_leg1, $linked ) );

        // Missing linked fixture ID
        $fixture_no_link = $this->make_fixture( '10', '20', '3', '1', 2, null );
        $this->assertFalse( Championship_Tie_Policy::can_calculate_tie( $fixture_no_link, $linked ) );

        // Linked fixture null
        $this->assertFalse( Championship_Tie_Policy::can_calculate_tie( $fixture, null ) );

        // Linked fixture has no winner yet
        $linked_unplayed = $this->make_fixture( '20', '10', '0', '0', 1, 100 );
        $this->assertFalse( Championship_Tie_Policy::can_calculate_tie( $fixture, $linked_unplayed ) );
    }

    public function test_reset_tie_result(): void {
        $fixture = $this->make_fixture( '10', '20', '3', '1', 2 );
        $fixture->set_home_points_tie( 6.0 );
        $fixture->set_away_points_tie( 4.0 );
        $fixture->set_winner_id_tie( 10 );
        $fixture->set_loser_id_tie( 20 );

        Championship_Tie_Policy::reset_tie_result( $fixture );

        $this->assertNull( $fixture->get_home_points_tie() );
        $this->assertNull( $fixture->get_away_points_tie() );
        $this->assertNull( $fixture->get_winner_id_tie() );
        $this->assertNull( $fixture->get_loser_id_tie() );

        // When leg is not 2, reset_tie_result does not touch fields
        $fixture_leg1 = $this->make_fixture( '10', '20', '3', '1', 1 );
        $fixture_leg1->set_home_points_tie( 5.0 );
        Championship_Tie_Policy::reset_tie_result( $fixture_leg1 );
        $this->assertSame( 5.0, $fixture_leg1->get_home_points_tie() );
    }

    public function test_requires_second_leg(): void {
        // Championship knockout with home_away and not final -> true
        $this->assertTrue( Championship_Tie_Policy::requires_second_leg( true, true, 'semi', null ) );
        $this->assertTrue( Championship_Tie_Policy::requires_second_leg( true, true, 'quarter', null ) );

        // Final round -> false (finals are single-legged)
        $this->assertFalse( Championship_Tie_Policy::requires_second_leg( true, true, 'final', null ) );
        $this->assertFalse( Championship_Tie_Policy::requires_second_leg( true, true, 'FINAL', null ) );

        // Leg already set -> false
        $this->assertFalse( Championship_Tie_Policy::requires_second_leg( true, true, 'semi', 1 ) );
        $this->assertFalse( Championship_Tie_Policy::requires_second_leg( true, true, 'semi', 2 ) );

        // Not championship -> false
        $this->assertFalse( Championship_Tie_Policy::requires_second_leg( false, true, 'semi', null ) );

        // No home_away -> false
        $this->assertFalse( Championship_Tie_Policy::requires_second_leg( true, false, 'semi', null ) );
    }

    public function test_invert_host(): void {
        $this->assertSame( 'away', Championship_Tie_Policy::invert_host( 'home' ) );
        $this->assertSame( 'home', Championship_Tie_Policy::invert_host( 'away' ) );
        $this->assertNull( Championship_Tie_Policy::invert_host( null ) );
        $this->assertSame( 'home', Championship_Tie_Policy::invert_host( 'neutral' ) );
    }

    public function test_requires_tiebreaker_rubber(): void {
        $this->assertTrue( Championship_Tie_Policy::requires_tiebreaker_rubber( true, true, 2, 'MPL' ) );
        $this->assertFalse( Championship_Tie_Policy::requires_tiebreaker_rubber( true, true, 1, 'MPL' ) );
        $this->assertFalse( Championship_Tie_Policy::requires_tiebreaker_rubber( true, true, 2, 'STANDARD' ) );
        $this->assertFalse( Championship_Tie_Policy::requires_tiebreaker_rubber( false, true, 2, 'MPL' ) );
    }

    public function test_requires_final_decider_rubber(): void {
        // Final with even rubbers (e.g. 4 or 6 rubbers) gets +1 decider
        $this->assertTrue( Championship_Tie_Policy::requires_final_decider_rubber( true, 'final', 4 ) );
        $this->assertTrue( Championship_Tie_Policy::requires_final_decider_rubber( true, 'FINAL', 6 ) );

        // Final with odd rubbers -> false
        $this->assertFalse( Championship_Tie_Policy::requires_final_decider_rubber( true, 'final', 5 ) );

        // Semi final -> false
        $this->assertFalse( Championship_Tie_Policy::requires_final_decider_rubber( true, 'semi', 4 ) );

        // Not championship -> false
        $this->assertFalse( Championship_Tie_Policy::requires_final_decider_rubber( false, 'final', 4 ) );
    }

    public function test_progression_column_and_getters(): void {
        // Two-legged
        $this->assertSame( 'winner_id_tie', Championship_Tie_Policy::get_progression_column( true, true ) );
        $this->assertSame( 'loser_id_tie', Championship_Tie_Policy::get_progression_column( true, false ) );

        // Single-legged
        $this->assertSame( 'winner_id', Championship_Tie_Policy::get_progression_column( false, true ) );
        $this->assertSame( 'loser_id', Championship_Tie_Policy::get_progression_column( false, false ) );

        $fixture = new Fixture();
        $fixture->set_winner_id( 10 );
        $fixture->set_loser_id( 20 );
        $fixture->set_winner_id_tie( 101 );
        $fixture->set_loser_id_tie( 102 );

        // Single-legged progression
        $this->assertSame( 10, Championship_Tie_Policy::get_progression_winner_id( $fixture, false ) );
        $this->assertSame( 20, Championship_Tie_Policy::get_progression_loser_id( $fixture, false ) );
        $this->assertSame( 10, Championship_Tie_Policy::get_progression_team_id( $fixture, false, true ) );
        $this->assertSame( 20, Championship_Tie_Policy::get_progression_team_id( $fixture, false, false ) );
        $this->assertTrue( Championship_Tie_Policy::is_progression_ready( $fixture, false, true ) );

        // Two-legged progression
        $this->assertSame( 101, Championship_Tie_Policy::get_progression_winner_id( $fixture, true ) );
        $this->assertSame( 102, Championship_Tie_Policy::get_progression_loser_id( $fixture, true ) );
        $this->assertSame( 101, Championship_Tie_Policy::get_progression_team_id( $fixture, true, true ) );
        $this->assertSame( 102, Championship_Tie_Policy::get_progression_team_id( $fixture, true, false ) );
        $this->assertTrue( Championship_Tie_Policy::is_progression_ready( $fixture, true, true ) );

        // Unresolved progression
        $unresolved = new Fixture();
        $this->assertNull( Championship_Tie_Policy::get_progression_winner_id( $unresolved, true ) );
        $this->assertFalse( Championship_Tie_Policy::is_progression_ready( $unresolved, true, true ) );
    }
}
