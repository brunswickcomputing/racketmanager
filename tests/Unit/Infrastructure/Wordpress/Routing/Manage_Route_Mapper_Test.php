<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Routing;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;

final class Manage_Route_Mapper_Test extends TestCase {

    private Manage_Route_Mapper $mapper;

    protected function setUp(): void {
        parent::setUp();
        $this->mapper = new Manage_Route_Mapper();
    }

    public function test_normalizes_section_and_aliases(): void {
        $this->assertSame( 'documentation', $this->mapper->normalize_section( 'doc' ) );
        $this->assertSame( 'documentation', $this->mapper->normalize_section( 'DOCUMENTATION' ) );
        $this->assertSame( 'clubs', $this->mapper->normalize_section( ' clubs ' ) );
    }

    public function test_maps_section_to_admin_page(): void {
        $this->assertSame( 'racketmanager-overview', $this->mapper->section_to_admin_page( 'overview' ) );
        $this->assertSame( 'racketmanager', $this->mapper->section_to_admin_page( 'competitions' ) );
        $this->assertSame( 'racketmanager-clubs', $this->mapper->section_to_admin_page( 'clubs' ) );
        $this->assertSame( 'racketmanager-leagues', $this->mapper->section_to_admin_page( 'leagues' ) );
        $this->assertSame( 'racketmanager-doc', $this->mapper->section_to_admin_page( 'documentation' ) );
        $this->assertSame( 'racketmanager-doc', $this->mapper->section_to_admin_page( 'doc' ) );
        $this->assertSame( 'racketmanager', $this->mapper->section_to_admin_page( 'unknown' ) );
    }
}
