<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Competition;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\League_Rating;

final class League_Rating_Test extends TestCase {
    public function test_league_one_first_place_open(): void {
        // position = 1*10+1 = 11 -> 108; league_no-1 = 0 -> won bonus 42*3.
        $this->assertEquals( 108 + 126, League_Rating::points( true, 10, 'Men 1', 1, 'open', 3, 3 ) );
    }

    public function test_non_league_competition_has_no_position_points(): void {
        $this->assertEquals( 42 * 2, League_Rating::points( false, 10, 'Cup 1', 1, null, 3, 2 ) );
    }

    public function test_age_limit_weights_with_string_inputs(): void {
        $this->assertEquals( ceil( 108 * 0.25 ), League_Rating::points( true, 10, 'X 1', 1, '30', 3, 0 ) );
        $this->assertEquals( 108, League_Rating::points( true, 10, 'X 1', 1, '16', 3, 0 ) );
        $this->assertEquals( 108, League_Rating::points( true, 10, 'X 1', 1, '14', 3, 0 ) );
        $this->assertEquals( 108, League_Rating::points( true, 10, 'X 1', 1, '12', 3, 0 ) );
        $this->assertEquals( 108, League_Rating::points( true, 10, 'X 1', 1, 'open', 3, 0 ) );
    }

    public function test_null_rank_counts_as_zero(): void {
        $this->assertEquals( League_Rating::points( true, 10, 'X 1', 0, null, 3, 0 ), League_Rating::points( true, 10, 'X 1', null, null, 3, 0 ) );
    }

    public function test_malformed_title_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        League_Rating::points( true, 10, 'Men', 1, null, 3, 1 );
    }

    public function test_empty_title_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        League_Rating::points( true, 10, '', 1, null, 3, 1 );
    }

    public function test_lower_league_reduces_win_bonus(): void {
        // League 3, rank 1 gives position 31 and 20 base points; the win bonus is (42 - 12) x 2 = 60.
        $this->assertEquals( 20 + 60, League_Rating::points( true, 10, 'X 3', 1, null, 3, 2 ) );
    }
}
