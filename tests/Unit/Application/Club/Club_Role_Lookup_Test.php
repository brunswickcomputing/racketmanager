<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Club;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Club_Role_Lookup;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

final class Club_Role_Lookup_Test extends TestCase {

    public function test_roles_returns_expected_roles_with_desc_and_limit(): void {
        $roles = Club_Role_Lookup::roles();

        $this->assertArrayHasKey( '1', $roles );
        $this->assertArrayHasKey( '2', $roles );
        $this->assertArrayHasKey( '3', $roles );

        $this->assertSame( 'Match secretary', $roles['1']->desc );
        $this->assertSame( 1, $roles['1']->limit );

        $this->assertSame( 'Coach', $roles['2']->desc );
        $this->assertNull( $roles['2']->limit );

        $this->assertSame( 'Treasurer', $roles['3']->desc );
        $this->assertSame( 1, $roles['3']->limit );
    }
}
