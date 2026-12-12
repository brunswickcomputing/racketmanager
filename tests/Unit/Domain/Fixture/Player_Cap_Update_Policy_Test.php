<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Player_Cap_Update_Policy;

final class Player_Cap_Update_Policy_Test extends TestCase {
    public function test_home_needs_approval_when_away_approved(): void {
        $this->assertSame( 'approval', Player_Cap_Update_Policy::mode( 'home', null, 5 ) );
        $this->assertSame( '', Player_Cap_Update_Policy::mode( 'home', 4, 5 ) );
        $this->assertSame( '', Player_Cap_Update_Policy::mode( 'home', null, null ) );
    }

    public function test_away_needs_approval_when_home_approved(): void {
        $this->assertSame( 'approval', Player_Cap_Update_Policy::mode( 'away', 4, 0 ) );
        $this->assertSame( '', Player_Cap_Update_Policy::mode( 'away', 4, 5 ) );
        $this->assertSame( '', Player_Cap_Update_Policy::mode( 'away', null, 5 ) );
    }

    public function test_other_team_gives_empty(): void {
        $this->assertSame( '', Player_Cap_Update_Policy::mode( 'both', 4, null ) );
    }
}
