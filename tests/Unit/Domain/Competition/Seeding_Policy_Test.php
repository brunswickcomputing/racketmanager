<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Competition;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Seeding_Policy;

final class Seeding_Policy_Test extends TestCase {
    public function test_num_seeds_tiers(): void {
        $this->assertSame( 2, Seeding_Policy::num_seeds( 0, false ) );
        $this->assertSame( 2, Seeding_Policy::num_seeds( -1, false ) );
        $this->assertSame( 2, Seeding_Policy::num_seeds( 10, false ) );
        $this->assertSame( 4, Seeding_Policy::num_seeds( 11, false ) );
        $this->assertSame( 4, Seeding_Policy::num_seeds( 20, false ) );
        $this->assertSame( 8, Seeding_Policy::num_seeds( 40, false ) );
        $this->assertSame( 16, Seeding_Policy::num_seeds( 80, false ) );
        $this->assertSame( 32, Seeding_Policy::num_seeds( 132, false ) );
        $this->assertSame( 0, Seeding_Policy::num_seeds( 133, false ) );
        $this->assertSame( 0, Seeding_Policy::num_seeds( 8, true ) );
    }

    public function test_current_final_precedence(): void {
        $keys = array( 1 => 'final' );
        $this->assertSame( 'semi', Seeding_Policy::current_final( $keys, 'semi', 'quarter' ) );
        $this->assertSame( 'quarter', Seeding_Policy::current_final( $keys, '', 'quarter' ) );
        $this->assertSame( 'final', Seeding_Policy::current_final( $keys, null, null ) );
        $this->assertSame( '', Seeding_Policy::current_final( array(), null, '' ) );
    }
}
