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

    public function test_role_returns_role_object_or_false(): void {
        $role = Club_Role_Lookup::role( '1' );
        $this->assertIsObject( $role );
        $this->assertSame( 'Match secretary', $role->desc );
        $this->assertSame( 1, $role->limit );

        $this->assertFalse( Club_Role_Lookup::role( '999' ) );
        $this->assertFalse( Club_Role_Lookup::role( null ) );
    }

    public function test_ref_returns_role_id_or_legacy_last_role_id_for_unknown_description(): void {
        $this->assertSame( 1, Club_Role_Lookup::ref( 'Match secretary' ) );
        $this->assertSame( 2, Club_Role_Lookup::ref( 'Coach' ) );
        $this->assertSame( 3, Club_Role_Lookup::ref( 'Treasurer' ) );
        $this->assertSame( 3, Club_Role_Lookup::ref( 'Non-existent' ) );
    }
}
