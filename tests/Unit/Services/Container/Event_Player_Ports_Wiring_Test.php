<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use PHPUnit\Framework\TestCase;
use Racketmanager\RacketManager;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

final class Event_Player_Ports_Wiring_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private RacketManager $app;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $wpdb_mock         = $this->createStub( wpdb::class );
        $wpdb_mock->prefix = 'wp_';
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['wpdb'] = $wpdb_mock;

        $this->app = $this->createStub( RacketManager::class );
        $this->app->method( 'get_options' )->willReturn( array() );
        $this->app->site_url  = 'https://example.com';
        $this->app->site_name = 'Test Site';
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private static function ports(): array {
        $rows = array();
        foreach ( glob( dirname( __DIR__, 4 ) . '/src/php/Application/Competition/Ports/Event_*_Interface.php' ) as $file ) {
            $name          = basename( $file, '.php' );
            $rows[ $name ] = array( 'Racketmanager\\Application\\Competition\\Ports\\' . $name, Event_Query_Service::class );
        }
        foreach ( array( 'Lookup', 'Registration', 'Rating_Scheduler', 'Error_Reader', 'Club_Association', 'Competition_Roster', 'Reader', 'Directory' ) as $n ) {
            $rows[ "Player_{$n}_Interface" ] = array( "Racketmanager\\Application\\Player\\Ports\\Player_{$n}_Interface", Player_Service::class );
        }
        return $rows;
    }

    public function test_container_binds_event_and_player_ports_to_service_singletons(): void {
        $container = Container_Bootstrap::boot( $this->app );
        $ports     = self::ports();

        $this->assertGreaterThanOrEqual( 26, count( $ports ) );

        foreach ( $ports as $label => $wiring ) {
            [ $port, $service ] = $wiring;
            $this->assertTrue( $container->has( $port ), "$label is not bound" );
            $instance = $container->get( $port );
            $this->assertInstanceOf( $service, $instance, "$label resolved to wrong service" );
            $this->assertInstanceOf( $port, $instance, "Instance does not implement $label" );
            $this->assertSame( $container->get( $service ), $instance, "$label does not resolve to the service singleton" );
        }
    }
}
