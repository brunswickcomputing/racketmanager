<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Played_Fixtures_Policy;
use Racketmanager\Tests\Helpers\Fixture_Test_Factory;

final class Played_Fixtures_Policy_Test extends TestCase {
    public function test_no_fixtures_means_not_played(): void {
        $this->assertFalse( Played_Fixtures_Policy::any_played( array() ) );
    }

    public function test_unplayed_fixture_is_not_played(): void {
        $fixture = Fixture_Test_Factory::create( status: 0, home_points: '', away_points: '', date_result_entered: '' );
        $this->assertFalse( Played_Fixtures_Policy::any_played( array( $fixture ) ) );
    }

    public function test_winner_marks_played(): void {
        $this->assertTrue( Played_Fixtures_Policy::any_played( array( Fixture_Test_Factory::create( winner_id: 5 ) ) ) );
    }

    public function test_points_or_status_mark_played(): void {
        $this->assertTrue( Played_Fixtures_Policy::is_played( Fixture_Test_Factory::create( home_points: '0' ) ) );
        $this->assertTrue( Played_Fixtures_Policy::is_played( Fixture_Test_Factory::create( away_points: '0' ) ) );
        $this->assertTrue( Played_Fixtures_Policy::is_played( Fixture_Test_Factory::create( status: 2 ) ) );
        $this->assertTrue( Played_Fixtures_Policy::is_played( Fixture_Test_Factory::create( date_result_entered: '2026-01-01' ) ) );
    }
}
