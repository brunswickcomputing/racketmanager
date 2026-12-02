<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Scoring;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Enums\Match_Outcome;
use Racketmanager\Domain\Scoring\Set_Score;

final class Set_Score_Test extends TestCase {
    public function test_getters(): void {
        $score = new Set_Score( 6, 4, 7, 5 );
        $this->assertSame( 6, $score->get_home_games() );
        $this->assertSame( 4, $score->get_away_games() );
        $this->assertSame( 7, $score->get_home_tiebreak() );
        $this->assertSame( 5, $score->get_away_tiebreak() );
    }

    public function test_array_access(): void {
        $score = new Set_Score( 6, 4, 7, 5 );

        // Test player1/player2 alias
        $this->assertSame( 6, $score['player1'] );
        $this->assertSame( 4, $score['player2'] );

        // Test home/away alias
        $this->assertSame( 6, $score['home'] );
        $this->assertSame( 4, $score['away'] );

        // Test tiebreak
        $this->assertSame( 7, $score['home_tb'] );
        $this->assertSame( 5, $score['away_tb'] );
        $this->assertSame( 7, $score['tiebreak'] );
    }

    public function test_tiebreak_alias_away(): void {
        $score = new Set_Score( 6, 7, null, 10 );
        $this->assertSame( 10, $score['tiebreak'] );
    }

    public function test_winner(): void {
        $this->assertSame( 'home', ( new Set_Score( 6, 4 ) )->winner() );
        $this->assertSame( 'away', ( new Set_Score( 4, 6 ) )->winner() );
        $this->assertSame( 'home', ( new Set_Score( 7, 6, 7, 5 ) )->winner() );
        $this->assertSame( 'away', ( new Set_Score( 6, 7, 5, 7 ) )->winner() );
        $this->assertNull( ( new Set_Score( 6, null ) )->winner() );
        $this->assertNull( ( new Set_Score( null, 6 ) )->winner() );
        $this->assertNull( ( new Set_Score( 6, 6 ) )->winner() );
    }

    public function test_winner_outcome(): void {
        $this->assertSame( Match_Outcome::HOME, ( new Set_Score( 6, 4 ) )->winner_outcome() );
        $this->assertSame( Match_Outcome::AWAY, ( new Set_Score( 4, 6 ) )->winner_outcome() );
        $this->assertSame( Match_Outcome::HOME, ( new Set_Score( 7, 6, 7, 5 ) )->winner_outcome() );
        $this->assertSame( Match_Outcome::AWAY, ( new Set_Score( 6, 7, 5, 7 ) )->winner_outcome() );
        $this->assertNull( ( new Set_Score( 6, null ) )->winner_outcome() );
        $this->assertNull( ( new Set_Score( null, 6 ) )->winner_outcome() );
        $this->assertNull( ( new Set_Score( 6, 6 ) )->winner_outcome() );
    }

    public function test_winner_outcome_preserves_tiebreak_precedence(): void {
        $this->assertSame( Match_Outcome::HOME, ( new Set_Score( null, null, 10, 8 ) )->winner_outcome() );
        $this->assertSame( Match_Outcome::HOME, ( new Set_Score( 6, 7, 10, 8 ) )->winner_outcome() );
        $this->assertSame( Match_Outcome::AWAY, ( new Set_Score( 6, 7, 10, null ) )->winner_outcome() );
    }

    public function test_immutable_set(): void {
        $this->expectException( \BadMethodCallException::class );
        $score = new Set_Score( 6, 4 );
        $score['home'] = 7;
    }

    public function test_immutable_unset(): void {
        $this->expectException( \BadMethodCallException::class );
        $score = new Set_Score( 6, 4 );
        unset( $score['home'] );
    }

    public function test_from_string(): void {
        $s1 = Set_Score::from_string( '6-4' );
        $this->assertSame( 6, $s1->get_home_games() );
        $this->assertSame( 4, $s1->get_away_games() );
        $this->assertSame( '6-4', $s1->format() );

        $s2 = Set_Score::from_string( '7-6(5)' );
        $this->assertSame( 7, $s2->get_home_games() );
        $this->assertSame( 6, $s2->get_away_games() );
        $this->assertSame( 5, $s2->get_home_tiebreak() );
        $this->assertNull( $s2->get_away_tiebreak() );
        $this->assertSame( '7-6(5)', $s2->format() );

        $s3 = Set_Score::from_string( '6-7(4)' );
        $this->assertSame( 6, $s3->get_home_games() );
        $this->assertSame( 7, $s3->get_away_games() );
        $this->assertNull( $s3->get_home_tiebreak() );
        $this->assertSame( 4, $s3->get_away_tiebreak() );
        $this->assertSame( '6-7(4)', $s3->format() );

        $s4 = Set_Score::from_string( '7-6[10-8]' );
        $this->assertSame( 7, $s4->get_home_games() );
        $this->assertSame( 6, $s4->get_away_games() );
        $this->assertSame( 10, $s4->get_home_tiebreak() );
        $this->assertSame( 8, $s4->get_away_tiebreak() );
        $this->assertSame( '7-6[10-8]', $s4->format() );

        $s5 = Set_Score::from_string( '[10-8]' );
        $this->assertNull( $s5->get_home_games() );
        $this->assertNull( $s5->get_away_games() );
        $this->assertSame( 10, $s5->get_home_tiebreak() );
        $this->assertSame( 8, $s5->get_away_tiebreak() );
        $this->assertSame( '[10-8]', $s5->format() );
        $this->assertSame( Match_Outcome::HOME, $s5->winner_outcome() );

        $s6 = Set_Score::from_string( '6-6(5)' );
        $this->assertSame( '6-6(5)', $s6->format() );
    }

    public function test_result_factory_from_array_with_sets(): void {
        $result = \Racketmanager\Domain\Result\Result_Factory::from_array(
            [
                'sets' => [
                    [
                        'player1'  => 7,
                        'player2'  => 6,
                        'tiebreak' => 5,
                    ],
                    [
                        'player1'  => 4,
                        'player2'  => 6,
                    ],
                    [
                        'player1'  => 6,
                        'player2'  => 7,
                        'tiebreak' => 8,
                    ],
                ],
            ]
        );

        $sets = $result->get_sets();
        $this->assertCount( 3, $sets );

        $set1 = $sets[1];
        $this->assertSame( 7, $set1->get_home_games() );
        $this->assertSame( 6, $set1->get_away_games() );
        $this->assertSame( 5, $set1->get_home_tiebreak() );
        $this->assertNull( $set1->get_away_tiebreak() );
        $this->assertSame( 5, $set1['tiebreak'] );
        $this->assertSame( 5, $set1['home_tb'] );
        $this->assertNull( $set1['away_tb'] );
        $this->assertSame( '7-6(5)', $set1->format() );
        $this->assertTrue( $set1->equals( Set_Score::from_string( '7-6(5)' ) ) );

        $set3 = $sets[3];
        $this->assertSame( 6, $set3->get_home_games() );
        $this->assertSame( 7, $set3->get_away_games() );
        $this->assertNull( $set3->get_home_tiebreak() );
        $this->assertSame( 8, $set3->get_away_tiebreak() );
        $this->assertSame( 8, $set3['tiebreak'] );
        $this->assertSame( '6-7(8)', $set3->format() );
        $this->assertTrue( $set3->equals( Set_Score::from_string( '6-7(8)' ) ) );
    }

    public function test_from_string_rejects_empty(): void {
        $this->expectException( \InvalidArgumentException::class );
        Set_Score::from_string( '   ' );
    }

    public function test_from_string_rejects_invalid(): void {
        $this->expectException( \InvalidArgumentException::class );
        Set_Score::from_string( 'invalid' );
    }

    public function test_equals(): void {
        $s1 = Set_Score::from_string( '6-4' );
        $s2 = new Set_Score( 6, 4 );
        $s3 = Set_Score::from_string( '6-3' );

        $this->assertTrue( $s1->equals( $s2 ) );
        $this->assertFalse( $s1->equals( $s3 ) );
    }

    public function test_json_and_stringable(): void {
        $score = new Set_Score( 6, 4 );
        $this->assertSame( '6-4', (string) $score );
        $this->assertSame( '6-4', $score->to_string() );

        $json = $score->jsonSerialize();
        $this->assertSame( 6, $json['home'] );
        $this->assertSame( 4, $json['away'] );
    }

    public function test_from_returns_same_instance(): void {
        $score = new Set_Score( 6, 4 );
        $this->assertSame( $score, Set_Score::from( $score ) );
    }

    public function test_from_handles_strings(): void {
        $score = Set_Score::from( '7-6(5)' );
        $this->assertInstanceOf( Set_Score::class, $score );
        $this->assertSame( 7, $score->get_home_games() );
        $this->assertSame( 6, $score->get_away_games() );
        $this->assertSame( 5, $score->get_home_tiebreak() );

        $this->assertNull( Set_Score::from( 'invalid-string' ) );
        $this->assertNull( Set_Score::from( '' ) );
    }

    public function test_from_handles_arrays(): void {
        $score1 = Set_Score::from( [ 'player1' => '6', 'player2' => '4' ] );
        $this->assertInstanceOf( Set_Score::class, $score1 );
        $this->assertSame( 6, $score1->get_home_games() );
        $this->assertSame( 4, $score1->get_away_games() );

        $score2 = Set_Score::from( [ 'home' => 7, 'away' => 6, 'tiebreak' => 5 ] );
        $this->assertInstanceOf( Set_Score::class, $score2 );
        $this->assertSame( 7, $score2->get_home_games() );
        $this->assertSame( 6, $score2->get_away_games() );
        $this->assertSame( 5, $score2->get_home_tiebreak() );

        $score3 = Set_Score::from( [ 'player1' => '6', 'player2' => '7', 'tiebreak' => 4 ] );
        $this->assertInstanceOf( Set_Score::class, $score3 );
        $this->assertSame( 6, $score3->get_home_games() );
        $this->assertSame( 7, $score3->get_away_games() );
        $this->assertSame( 4, $score3->get_away_tiebreak() );
    }

    public function test_from_handles_stdclass(): void {
        $obj          = new \stdClass();
        $obj->player1 = '6';
        $obj->player2 = '3';
        $score        = Set_Score::from( $obj );

        $this->assertInstanceOf( Set_Score::class, $score );
        $this->assertSame( 6, $score->get_home_games() );
        $this->assertSame( 3, $score->get_away_games() );
    }

    public function test_from_handles_php_incomplete_class(): void {
        $original = new Set_Score( 6, 4, 7, 5 );
        $serialized = serialize( $original );

        // Unserialize without allowing classes simulates __PHP_Incomplete_Class
        $incomplete = unserialize( $serialized, [ 'allowed_classes' => false ] );
        $this->assertInstanceOf( \__PHP_Incomplete_Class::class, $incomplete );

        $score = Set_Score::from( $incomplete );
        $this->assertInstanceOf( Set_Score::class, $score );
        $this->assertSame( 6, $score->get_home_games() );
        $this->assertSame( 4, $score->get_away_games() );
        $this->assertSame( 7, $score->get_home_tiebreak() );
        $this->assertSame( 5, $score->get_away_tiebreak() );
    }

    public function test_from_returns_null_for_empty_or_invalid_data(): void {
        $this->assertNull( Set_Score::from( [] ) );
        $this->assertNull( Set_Score::from( [ 'player1' => '', 'player2' => '' ] ) );
        $this->assertNull( Set_Score::from( 123 ) );
        $this->assertNull( Set_Score::from( null ) );
    }
}
