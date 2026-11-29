<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Common;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Common\Match_Day_Lookup;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

final class Match_Day_Lookup_Test extends TestCase {

    public function test_all_returns_seven_localized_days(): void {
        $days = Match_Day_Lookup::all();

        $this->assertCount( 7, $days );
        $this->assertSame( 'Monday', $days['0'] );
        $this->assertSame( 'Tuesday', $days['1'] );
        $this->assertSame( 'Wednesday', $days['2'] );
        $this->assertSame( 'Thursday', $days['3'] );
        $this->assertSame( 'Friday', $days['4'] );
        $this->assertSame( 'Saturday', $days['5'] );
        $this->assertSame( 'Sunday', $days['6'] );
    }
}
