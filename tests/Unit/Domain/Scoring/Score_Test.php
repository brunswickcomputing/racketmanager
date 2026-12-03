<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Scoring;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Enums\Match_Outcome;
use Racketmanager\Domain\Scoring\Score;
use Racketmanager\Domain\Scoring\Set_Score;

/**
 * @covers \Racketmanager\Domain\Scoring\Score
 */
final class Score_Test extends TestCase {

    public function test_from_sets_calculates_points_and_outcome(): void {
        $set1 = new Set_Score( 6, 4 );
        $set2 = new Set_Score( 3, 6 );
        $set3 = new Set_Score( 10, 8 );

        $score = Score::from_sets( $set1, $set2, $set3 );

        self::assertCount( 3, $score->get_sets() );
        self::assertSame( 2.0, $score->get_home_points() );
        self::assertSame( 1.0, $score->get_away_points() );
        self::assertSame( Match_Outcome::HOME, $score->winner_outcome() );
        self::assertSame( '6-4, 3-6, 10-8', $score->formatted() );
        self::assertSame( '6-4, 3-6, 10-8', (string) $score );
        self::assertFalse( $score->is_walkover() );
        self::assertFalse( $score->is_retired() );
    }

    public function test_from_string_multi_sets_comma_separated(): void {
        $score = Score::from_string( '6-4, 3-6, 10-8' );

        self::assertCount( 3, $score->get_sets() );
        self::assertSame( 2.0, $score->get_home_points() );
        self::assertSame( 1.0, $score->get_away_points() );
        self::assertSame( Match_Outcome::HOME, $score->winner_outcome() );
        self::assertSame( '6-4, 3-6, 10-8', $score->formatted() );
    }

    public function test_from_string_multi_sets_space_separated(): void {
        $score = Score::from_string( '6-4 3-6 10-8' );

        self::assertCount( 3, $score->get_sets() );
        self::assertSame( '6-4, 3-6, 10-8', $score->formatted() );
    }

    public function test_from_string_with_tiebreaks(): void {
        $score = Score::from_string( '7-6(5), 4-6, 7-6(8)' );

        self::assertCount( 3, $score->get_sets() );
        self::assertSame( Match_Outcome::HOME, $score->winner_outcome() );
        self::assertSame( '7-6(5), 4-6, 7-6(8)', $score->formatted() );
    }

    public function test_from_points(): void {
        $score = Score::from_points( 2.0, 1.0 );

        self::assertEmpty( $score->get_sets() );
        self::assertSame( 2.0, $score->get_home_points() );
        self::assertSame( 1.0, $score->get_away_points() );
        self::assertSame( Match_Outcome::HOME, $score->winner_outcome() );
        self::assertSame( '2 - 1', $score->formatted() );
    }

    public function test_from_string_points_formats(): void {
        $s1 = Score::from_string( '2 - 1' );
        self::assertSame( 2.0, $s1->get_home_points() );
        self::assertSame( 1.0, $s1->get_away_points() );
        self::assertSame( Match_Outcome::HOME, $s1->winner_outcome() );

        $s2 = Score::from_string( '1 - 3' );
        self::assertSame( Match_Outcome::AWAY, $s2->winner_outcome() );

        $s3 = Score::from_string( '2 - 2' );
        self::assertNull( $s3->winner_outcome() );

        $s4 = Score::from_string( '3.5 - 1.5' );
        self::assertSame( 3.5, $s4->get_home_points() );
        self::assertSame( 1.5, $s4->get_away_points() );
        self::assertSame( '3.5 - 1.5', $s4->formatted() );

        $s5 = Score::from_string( '2 : 1' );
        self::assertSame( 2.0, $s5->get_home_points() );
        self::assertSame( 1.0, $s5->get_away_points() );
    }

    public function test_single_set_parsing_is_deterministic(): void {
        $s1 = Score::from_string( '6-4' );
        $s2 = Score::from_string( '6:4' );

        self::assertCount( 1, $s1->get_sets() );
        self::assertCount( 1, $s2->get_sets() );
        self::assertSame( '6-4', $s1->formatted() );
        self::assertSame( '6-4', $s2->formatted() );
        self::assertTrue( $s1->equals( $s2 ) );
    }

    public function test_points_round_trip_and_grammar_invertibility(): void {
        $points_score = Score::from_points( 6.0, 3.0 );
        self::assertSame( '6 - 3', $points_score->formatted() );

        $parsed_back = Score::from_string( (string) $points_score );
        self::assertTrue( $parsed_back->equals( $points_score ) );
        self::assertSame( 6.0, $parsed_back->get_home_points() );
        self::assertSame( 3.0, $parsed_back->get_away_points() );
        self::assertEmpty( $parsed_back->get_sets() );

        $points_score_2 = Score::from_points( 4.0, 2.0 );
        self::assertSame( '4 - 2', $points_score_2->formatted() );
        self::assertTrue( Score::from_string( (string) $points_score_2 )->equals( $points_score_2 ) );

        $set_score = Score::from_sets( new Set_Score( 6, 4 ) );
        self::assertSame( '6-4', $set_score->formatted() );
        self::assertTrue( Score::from_string( (string) $set_score )->equals( $set_score ) );
    }

    public function test_walkover(): void {
        $w1 = Score::walkover();
        self::assertTrue( $w1->is_walkover() );
        self::assertNull( $w1->winner_outcome() );
        self::assertSame( 'W/O', $w1->formatted() );
        self::assertSame( 'W/O', (string) $w1 );

        $w2 = Score::walkover( Match_Outcome::HOME );
        self::assertSame( Match_Outcome::HOME, $w2->winner_outcome() );
        self::assertSame( 'W/O (home)', $w2->formatted() );

        $w_away = Score::walkover( Match_Outcome::AWAY );
        self::assertSame( Match_Outcome::AWAY, $w_away->winner_outcome() );
        self::assertSame( 'W/O (away)', $w_away->formatted() );

        $w3 = Score::from_string( 'Walkover' );
        self::assertTrue( $w3->is_walkover() );
        self::assertNull( $w3->winner_outcome() );

        $w4 = Score::from_string( 'W/O' );
        self::assertTrue( $w4->is_walkover() );

        $w5 = Score::from_string( 'w.o.' );
        self::assertTrue( $w5->is_walkover() );

        $round_trip_away = Score::from_string( (string) Score::walkover( Match_Outcome::AWAY ) );
        self::assertTrue( $round_trip_away->is_walkover() );
        self::assertSame( Match_Outcome::AWAY, $round_trip_away->winner_outcome() );

        $round_trip_home = Score::from_string( (string) Score::walkover( Match_Outcome::HOME ) );
        self::assertTrue( $round_trip_home->is_walkover() );
        self::assertSame( Match_Outcome::HOME, $round_trip_home->winner_outcome() );

        $w6 = Score::from_string( 'Walkover (away)' );
        self::assertTrue( $w6->is_walkover() );
        self::assertSame( Match_Outcome::AWAY, $w6->winner_outcome() );

        $w7 = Score::from_string( 'Walkover [home]' );
        self::assertTrue( $w7->is_walkover() );
        self::assertSame( Match_Outcome::HOME, $w7->winner_outcome() );

        $w8 = Score::from_string( 'wo' );
        self::assertTrue( $w8->is_walkover() );
        self::assertNull( $w8->winner_outcome() );

        $w_points_home = new Score( [], 1.0, 0.0, true );
        self::assertSame( Match_Outcome::HOME, $w_points_home->winner_outcome() );

        $w_points_away = new Score( [], 0.0, 1.0, true );
        self::assertSame( Match_Outcome::AWAY, $w_points_away->winner_outcome() );
    }

    public function test_retired_scores(): void {
        $set1 = new Set_Score( 6, 4 );
        $set2 = new Set_Score( 2, 1 );

        $ret_home = Score::retired( Match_Outcome::HOME, $set1, $set2 );
        self::assertTrue( $ret_home->is_retired() );
        self::assertSame( Match_Outcome::HOME, $ret_home->winner_outcome() );
        self::assertSame( '6-4, 2-1 ret (home)', $ret_home->formatted() );

        $parsed_ret = Score::from_string( '6-4, 2-1 ret' );
        self::assertTrue( $parsed_ret->is_retired() );
        self::assertNull( $parsed_ret->winner_outcome() );
        self::assertNull( $parsed_ret->get_home_points() );
        self::assertNull( $parsed_ret->get_away_points() );
        self::assertSame( '6-4, 2-1 ret', $parsed_ret->formatted() );
        self::assertCount( 2, $parsed_ret->get_sets() );

        $parsed_ret_away = Score::from_string( '6-4, 2-1 ret (away)' );
        self::assertTrue( $parsed_ret_away->is_retired() );
        self::assertSame( Match_Outcome::AWAY, $parsed_ret_away->winner_outcome() );
        self::assertSame( '6-4, 2-1 ret (away)', $parsed_ret_away->formatted() );

        $bare_ret = Score::from_string( 'ret' );
        self::assertTrue( $bare_ret->is_retired() );
        self::assertNull( $bare_ret->winner_outcome() );
        self::assertEmpty( $bare_ret->get_sets() );
        self::assertSame( 'ret', $bare_ret->formatted() );

        $retired = Score::from_string( 'retired' );
        self::assertTrue( $retired->is_retired() );
        self::assertNull( $retired->winner_outcome() );
        self::assertSame( 'ret', $retired->formatted() );

        $retired_home = Score::from_string( 'retired (home)' );
        self::assertTrue( $retired_home->is_retired() );
        self::assertSame( Match_Outcome::HOME, $retired_home->winner_outcome() );
        self::assertSame( 'ret (home)', $retired_home->formatted() );

        $retired_away_with_sets = Score::from_string( '6-4, 2-1 retired (away)' );
        self::assertTrue( $retired_away_with_sets->is_retired() );
        self::assertSame( Match_Outcome::AWAY, $retired_away_with_sets->winner_outcome() );
        self::assertSame( '6-4, 2-1 ret (away)', $retired_away_with_sets->formatted() );
    }

    public function test_winner_outcome_fallback_to_set_counting(): void {
        $set1 = new Set_Score( 6, 4 );
        $set2 = new Set_Score( 4, 6 );
        $set3 = new Set_Score( 7, 5 );

        // Force equal points in constructor to exercise fallback set-tally branch.
        $score = new Score( [ $set1, $set2, $set3 ], 1.0, 1.0 );
        self::assertSame( Match_Outcome::HOME, $score->winner_outcome() );

        $away_set3 = new Set_Score( 5, 7 );
        $score_away = new Score( [ $set1, $set2, $away_set3 ], 1.0, 1.0 );
        self::assertSame( Match_Outcome::AWAY, $score_away->winner_outcome() );

        $score_draw = new Score( [ $set1, $set2 ], 1.0, 1.0 );
        self::assertNull( $score_draw->winner_outcome() );
    }

    public function test_large_numbers_avoid_scientific_notation(): void {
        $score = Score::from_points( 1000000.0, 2.0 );
        self::assertSame( '1000000 - 2', $score->formatted() );
    }

    public function test_quarter_points_preserve_precision(): void {
        $score = Score::from_points( 1.25, 0.75 );
        self::assertSame( '1.25 - 0.75', $score->formatted() );
        self::assertTrue( Score::from_string( (string) $score )->equals( $score ) );
    }

    public function test_rejects_negative_points(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'cannot be negative' );
        Score::from_points( -3.0, 2.0 );
    }

    public function test_rejects_negative_away_points(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'cannot be negative' );
        Score::from_points( 3.0, -2.0 );
    }

    public function test_rejects_incomplete_points(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Both home points and away points must be provided' );
        new Score( [], 2.0, null );
    }

    public function test_rejects_incomplete_points_missing_home(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Both home points and away points must be provided' );
        new Score( [], null, 2.0 );
    }

    public function test_rejects_invalid_tokens(): void {
        $this->expectException( InvalidArgumentException::class );
        Score::from_string( 'abc' );
    }

    public function test_rejects_invalid_walkover_string(): void {
        $this->expectException( InvalidArgumentException::class );
        Score::from_string( 'walkover invalid' );
    }

    public function test_rejects_invalid_token_in_multi_set(): void {
        $this->expectException( InvalidArgumentException::class );
        Score::from_string( '6-4, x' );
    }

    public function test_empty_score_string_round_trips(): void {
        $empty_score = new Score();

        self::assertSame( '', $empty_score->formatted() );
        self::assertTrue( Score::from_string( '' )->equals( $empty_score ) );
        self::assertTrue( Score::from_string( '   ' )->equals( $empty_score ) );
    }

    public function test_unplayed_set_slots_are_omitted_and_normalized(): void {
        $unplayed_set = new Set_Score( null, null );
        $score        = Score::from_sets( new Set_Score( 6, 4 ), $unplayed_set );

        self::assertCount( 1, $score->get_sets() );
        self::assertSame( '6-4', $score->formatted() );
        self::assertTrue( Score::from_string( (string) $score )->equals( $score ) );

        $only_unplayed = Score::from_sets( $unplayed_set );
        self::assertEmpty( $only_unplayed->get_sets() );
        self::assertSame( '', $only_unplayed->formatted() );
        self::assertTrue( Score::from_string( (string) $only_unplayed )->equals( $only_unplayed ) );
    }

    public function test_rejects_invalid_sets_array(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'must be instances of Set_Score' );
        new Score( [ 'invalid' ] );
    }

    public function test_equals(): void {
        $s1 = Score::from_string( '6-4, 3-6, 10-8' );
        $s2 = Score::from_sets( new Set_Score( 6, 4 ), new Set_Score( 3, 6 ), new Set_Score( 10, 8 ) );
        $s3 = Score::from_string( '6-4, 3-6' );
        $s4 = Score::from_points( 2, 1 );

        self::assertTrue( $s1->equals( $s2 ) );
        self::assertFalse( $s1->equals( $s3 ) );
        self::assertFalse( $s1->equals( $s4 ) );
        self::assertFalse( $s1->equals( Score::walkover() ) );
        self::assertFalse( Score::walkover()->equals( Score::walkover( Match_Outcome::HOME ) ) );
        self::assertFalse( Score::walkover()->equals( Score::retired() ) );
        self::assertFalse( Score::from_points( 2, 1 )->equals( Score::from_points( 2, 2 ) ) );
        self::assertFalse( Score::from_points( 2, 1 )->equals( Score::from_points( 3, 1 ) ) );
        self::assertFalse( Score::from_sets( new Set_Score( 6, 4 ) )->equals( Score::from_sets( new Set_Score( 7, 5 ) ) ) );

        // Isolate flags and winner identity when all other fields match.
        $base             = new Score( [], 1.0, 0.0, false, false, Match_Outcome::HOME );
        $diff_walkover    = new Score( [], 1.0, 0.0, true, false, Match_Outcome::HOME );
        $diff_retired     = new Score( [], 1.0, 0.0, false, true, Match_Outcome::HOME );
        $diff_winner      = new Score( [], 1.0, 0.0, false, false, Match_Outcome::AWAY );
        $diff_winner_null = new Score( [], 1.0, 0.0, false, false, null );

        self::assertFalse( $base->equals( $diff_walkover ) );
        self::assertFalse( $base->equals( $diff_retired ) );
        self::assertFalse( $base->equals( $diff_winner ) );
        self::assertFalse( $base->equals( $diff_winner_null ) );
    }

    public function test_json_serialization(): void {
        $score = Score::from_string( '6-4, 3-6' );
        $json  = $score->jsonSerialize();

        self::assertSame( '6-4, 3-6', $json['formatted'] );
        self::assertSame( 1.0, $json['home_points'] );
        self::assertSame( 1.0, $json['away_points'] );
        self::assertFalse( $json['is_walkover'] );
        self::assertFalse( $json['is_retired'] );
        self::assertCount( 2, $json['sets'] );
        self::assertSame( 6, $json['sets'][0]['home'] );
        self::assertSame( 4, $json['sets'][0]['away'] );
    }

    public function test_boundary_parsing_and_outcome_edge_cases(): void {
        // Semicolon-delimited sets
        $semi_score = Score::from_string( '6-4; 3-6; 10-8' );
        self::assertCount( 3, $semi_score->get_sets() );
        self::assertSame( Match_Outcome::HOME, $semi_score->winner_outcome() );

        // Bracketed match tiebreak set
        $bracket_score = Score::from_string( '[10-8]' );
        self::assertCount( 1, $bracket_score->get_sets() );
        self::assertSame( 10, $bracket_score->get_sets()[0]->get_home_tiebreak() );
        self::assertSame( 8, $bracket_score->get_sets()[0]->get_away_tiebreak() );
        self::assertSame( Match_Outcome::HOME, $bracket_score->winner_outcome() );

        // Retirement without winner specified and no sets
        $ret_only = Score::from_string( 'ret' );
        self::assertTrue( $ret_only->is_retired() );
        self::assertNull( $ret_only->winner_outcome() );
        self::assertSame( 'ret', $ret_only->formatted() );

        // Walkover without explicit winner specified
        $wo_plain = Score::from_string( 'Walkover' );
        self::assertTrue( $wo_plain->is_walkover() );
        self::assertNull( $wo_plain->winner_outcome() );
        self::assertSame( 'W/O', $wo_plain->formatted() );

        // Decimal points boundary without spaces
        $dec_score = Score::from_string( '0.5-0.5' );
        self::assertSame( 0.5, $dec_score->get_home_points() );
        self::assertSame( 0.5, $dec_score->get_away_points() );
        self::assertNull( $dec_score->winner_outcome() );
        self::assertSame( '0.5 - 0.5', $dec_score->formatted() );
    }

    public function test_parse_sets_delimiters_and_tiebreak_edge_cases(): void {
        // Trailing comma and trailing semicolon
        $trailing_comma = Score::from_string( '6-4,' );
        self::assertCount( 1, $trailing_comma->get_sets() );
        self::assertSame( '6-4', $trailing_comma->formatted() );

        $trailing_semi = Score::from_string( '6-4;' );
        self::assertCount( 1, $trailing_semi->get_sets() );
        self::assertSame( '6-4', $trailing_semi->formatted() );

        // Empty delimiter strings yield an empty score
        $empty_comma = Score::from_string( ',' );
        self::assertEmpty( $empty_comma->get_sets() );
        self::assertSame( '', $empty_comma->formatted() );

        $empty_semi = Score::from_string( ';' );
        self::assertEmpty( $empty_semi->get_sets() );
        self::assertSame( '', $empty_semi->formatted() );

        $multi_empty_comma = Score::from_string( ',,' );
        self::assertEmpty( $multi_empty_comma->get_sets() );
        self::assertSame( '', $multi_empty_comma->formatted() );

        // Semicolon multi-set without spaces
        $semi_compact = Score::from_string( '6-4;3-6' );
        self::assertCount( 2, $semi_compact->get_sets() );
        self::assertSame( '6-4, 3-6', $semi_compact->formatted() );

        // Single tiebreak set
        $tiebreak_set = Score::from_string( '7-6(5)' );
        self::assertCount( 1, $tiebreak_set->get_sets() );
        self::assertSame( '7-6(5)', $tiebreak_set->formatted() );
        self::assertSame( Match_Outcome::HOME, $tiebreak_set->winner_outcome() );

        // Space-separated sets with extra whitespace
        $extra_whitespace = Score::from_string( '6-4  3-6' );
        self::assertCount( 2, $extra_whitespace->get_sets() );
        self::assertSame( '6-4, 3-6', $extra_whitespace->formatted() );
    }

    public function test_format_point_and_redundant_decimals(): void {
        self::assertSame( '6', Score::format_point( 6.0 ) );
        self::assertSame( '0', Score::format_point( 0.0 ) );
        self::assertSame( '3.5', Score::format_point( 3.5 ) );
        self::assertSame( '1.25', Score::format_point( 1.25 ) );
        self::assertSame( '4.123456', Score::format_point( 4.123456 ) );

        $score1 = Score::from_string( '6.00 - 3.00' );
        self::assertSame( 6.0, $score1->get_home_points() );
        self::assertSame( 3.0, $score1->get_away_points() );
        self::assertSame( '6 - 3', $score1->formatted() );

        $score2 = Score::from_string( '4.0-2.0' );
        self::assertSame( 4.0, $score2->get_home_points() );
        self::assertSame( 2.0, $score2->get_away_points() );
        self::assertSame( '4 - 2', $score2->formatted() );

        $score3 = Score::from_string( '3.50 - 1.50' );
        self::assertSame( 3.5, $score3->get_home_points() );
        self::assertSame( 1.5, $score3->get_away_points() );
        self::assertSame( '3.5 - 1.5', $score3->formatted() );

        $score4 = Score::from_string( '0.00 - 0.00' );
        self::assertSame( 0.0, $score4->get_home_points() );
        self::assertSame( 0.0, $score4->get_away_points() );
        self::assertSame( '0 - 0', $score4->formatted() );
    }
}
