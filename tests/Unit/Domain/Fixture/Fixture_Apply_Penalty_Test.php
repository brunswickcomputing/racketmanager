<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Fixture;

final class Fixture_Apply_Penalty_Test extends TestCase {
    public function test_zero_penalty_is_a_state_preserving_no_op(): void {
        $fixture = new Fixture();
        $fixture->set_home_points( '3.0' );
        $fixture->set_away_points( '1.0' );

        $this->assertSame( array( 'home' => 3.0, 'away' => 1.0 ), $fixture->apply_penalty( 'home', 0 ) );
        $this->assertSame( '3.0', $fixture->get_home_points() );
        $this->assertSame( '1.0', $fixture->get_away_points() );
    }

    public function test_negative_penalty_is_rejected_without_changing_scores(): void {
        $fixture = new Fixture();
        $fixture->set_home_points( '3.0' );
        $fixture->set_away_points( '1.0' );

        try {
            $fixture->apply_penalty( 'home', -1 );
            $this->fail( 'Expected a negative penalty to be rejected.' );
        } catch ( InvalidArgumentException ) {
            $this->assertSame( '3.0', $fixture->get_home_points() );
            $this->assertSame( '1.0', $fixture->get_away_points() );
        }
    }
}
