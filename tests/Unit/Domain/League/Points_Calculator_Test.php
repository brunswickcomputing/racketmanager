<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\League;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\League\Points_Calculator;

final class Points_Calculator_Test extends TestCase {
    private function data(): array {
        return array(
            'sets_won'       => 5,
            'sets_allowed'   => 2,
            'sets_shared'    => 1,
            'straight_set'   => array( 'win' => 2, 'lost' => 1 ),
            'split_set'      => array( 'win' => 1, 'lost' => 1 ),
            'no_player'      => 1,
            'no_team'        => 0,
            'matches_won'    => 3,
            'matches_shared' => 1,
            'rubbers_won'    => 4,
            'rubbers_shared' => 2,
            'games_won'      => 37,
        );
    }

    public function test_from_matches_sums_for_home_and_away(): void {
        $matches = array(
            array( 'home_team' => 1, 'away_team' => 2, 'home_points' => 3, 'away_points' => 1 ),
            array( 'home_team' => '3', 'away_team' => '1', 'home_points' => 2, 'away_points' => 4 ),
            array( 'home_team' => 5, 'away_team' => 6, 'home_points' => 9, 'away_points' => 9 ),
        );
        $this->assertSame( array( 'plus' => 7, 'minus' => 3 ), Points_Calculator::from_matches( '1', $matches ) );
    }

    public function test_from_standings_default_rule(): void {
        $rule = array( 'forwin' => 2, 'forwin_split' => 1, 'forloss_split' => 1, 'forshare' => 1, 'forwalkover_rubber' => 1, 'matches_win' => 1, 'matches_draw' => 1 );
        // plus: 5 + 4 + 1 + 1 + 1 - 1 - 0 + 3 + 1 = 15; minus: 2 + 2 + 1 + 1 + 1 = 7.
        $this->assertSame( array( 'plus' => 15, 'minus' => 7 ), Points_Calculator::from_standings( $rule, $this->data() ) );
    }

    public function test_from_standings_rubber_count_and_games(): void {
        $rule = array( 'match_result' => 'rubber_count', 'rubber_win' => 2, 'rubber_draw' => 1, 'forwalkover_rubber' => 1, 'shared_match' => 1 );
        // 4*2 + 2*1 - 1 - 0 + 1*1 = 10.
        $this->assertSame( array( 'plus' => 10, 'minus' => 0 ), Points_Calculator::from_standings( $rule, $this->data() ) );
        $this->assertSame( array( 'plus' => 37, 'minus' => 0 ), Points_Calculator::from_standings( array( 'match_result' => 'games' ), $this->data() ) );
    }
}
