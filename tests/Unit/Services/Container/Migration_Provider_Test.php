<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Ports\Club_Role_Service_Interface;
use Racketmanager\Domain\Club\Club_Role;
use Racketmanager\Domain\DTO\Club\Club_Role_Hydration_DTO;
use Racketmanager\Infrastructure\Migration\Abstract_Migration;
use Racketmanager\Infrastructure\Migration\Migration_Runner;
use Racketmanager\Infrastructure\Migration\Versions\Migration_9_7_0;
use Racketmanager\Services\Container\Providers\Core_Service_Provider;
use Racketmanager\Services\Container\Simple_Container;
use ReflectionProperty;
use wpdb;

final class Migration_Provider_Test extends TestCase {
    public function test_production_migration_list_matches_classes_on_disk_in_order(): void {
        $container = new Simple_Container();
        ( new Core_Service_Provider() )->register( $container );
        $container->set( wpdb::class, fn(): wpdb => $this->createStub( wpdb::class ) );
        $container->set( Club_Role_Service_Interface::class, fn(): Club_Role_Service_Interface => $this->createStub( Club_Role_Service_Interface::class ) );

        $runner     = $container->get( Migration_Runner::class );
        $registered = ( new ReflectionProperty( Migration_Runner::class, 'migrations' ) )->getValue( $runner );
        $actual     = array_map( static fn( Abstract_Migration $m ): string => $m::class, $registered );

        $expected = array();
        foreach ( glob( dirname( __DIR__, 4 ) . '/src/php/Infrastructure/Migration/Versions/Migration_*.php' ) as $file ) {
            $expected[ str_replace( '_', '.', substr( basename( $file, '.php' ), 10 ) ) ] = 'Racketmanager\\Infrastructure\\Migration\\Versions\\' . basename( $file, '.php' );
        }
        uksort( $expected, 'version_compare' );

        $this->assertCount( 25, $actual );
        $this->assertSame( array_values( $expected ), $actual );
        $versions = array_map( static fn( Abstract_Migration $m ): string => $m->version(), $registered );
        $this->assertSame( array_keys( $expected ), $versions );
    }

    public function test_registered_9_7_0_resolves_club_service_from_container_when_it_runs(): void {
        $db             = $this->createStub( wpdb::class );
        $db->prefix     = 'wp_';
        $db->last_error = '';
        $db->method( 'query' )->willReturn( true );
        $db->method( 'get_results' )->willReturn( array( (object) array( 'id' => '3', 'matchsecretary' => '7' ) ) );

        $club_service = $this->createMock( Club_Role_Service_Interface::class );
        $club_service->expects( $this->once() )->method( 'set_club_role' )->with( 3, 1, 7 )
            ->willReturn( new Club_Role( new Club_Role_Hydration_DTO( id: 9, user_id: 7, club_id: 3, role_id: 1 ) ) );

        $container = new Simple_Container();
        ( new Core_Service_Provider() )->register( $container );
        $container->set( wpdb::class, fn(): wpdb => $db );
        $container->set( Club_Role_Service_Interface::class, fn(): Club_Role_Service_Interface => $club_service );

        $registered = ( new ReflectionProperty( Migration_Runner::class, 'migrations' ) )->getValue( $container->get( Migration_Runner::class ) );
        $migration  = null;
        foreach ( $registered as $candidate ) {
            if ( $candidate instanceof Migration_9_7_0 ) {
                $migration = $candidate;
            }
        }
        $this->assertInstanceOf( Migration_9_7_0::class, $migration );

        $migration->up();

        $this->assertContains( 'Club 3 match secretary role set to 7', $migration->drain_log() );
    }
}
