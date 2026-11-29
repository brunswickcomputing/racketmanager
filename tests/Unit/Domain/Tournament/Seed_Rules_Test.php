<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Tournament;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Tournament\Seed_Rules;

final class Seed_Rules_Test extends TestCase {

    public function test_seed_count_for_teams_with_various_team_numbers(): void {
        // Null or zero team count yields 0.
        $this->assertSame( 0, Seed_Rules::seed_count_for_teams( null ) );
        $this->assertSame( 0, Seed_Rules::seed_count_for_teams( 0 ) );

        // Negative numbers match legacy threshold behavior (less than or equal to 10 yields 2).
        $this->assertSame( 2, Seed_Rules::seed_count_for_teams( -5 ) );

        // Threshold 1 to 10 teams yields 2 seeds.
        $this->assertSame( 2, Seed_Rules::seed_count_for_teams( 1 ) );
        $this->assertSame( 2, Seed_Rules::seed_count_for_teams( 8 ) );
        $this->assertSame( 2, Seed_Rules::seed_count_for_teams( 10 ) );

        // Threshold 11 to 20 teams yields 4 seeds.
        $this->assertSame( 4, Seed_Rules::seed_count_for_teams( 11 ) );
        $this->assertSame( 4, Seed_Rules::seed_count_for_teams( 16 ) );
        $this->assertSame( 4, Seed_Rules::seed_count_for_teams( 20 ) );

        // Threshold 21 to 40 teams yields 8 seeds.
        $this->assertSame( 8, Seed_Rules::seed_count_for_teams( 21 ) );
        $this->assertSame( 8, Seed_Rules::seed_count_for_teams( 32 ) );
        $this->assertSame( 8, Seed_Rules::seed_count_for_teams( 40 ) );

        // Threshold 41 to 80 teams yields 16 seeds.
        $this->assertSame( 16, Seed_Rules::seed_count_for_teams( 41 ) );
        $this->assertSame( 16, Seed_Rules::seed_count_for_teams( 64 ) );
        $this->assertSame( 16, Seed_Rules::seed_count_for_teams( 80 ) );

        // Threshold 81 to 132 teams yields 32 seeds.
        $this->assertSame( 32, Seed_Rules::seed_count_for_teams( 81 ) );
        $this->assertSame( 32, Seed_Rules::seed_count_for_teams( 128 ) );
        $this->assertSame( 32, Seed_Rules::seed_count_for_teams( 132 ) );

        // Over 132 teams yields 0 seeds.
        $this->assertSame( 0, Seed_Rules::seed_count_for_teams( 133 ) );
        $this->assertSame( 0, Seed_Rules::seed_count_for_teams( 200 ) );
    }
}
