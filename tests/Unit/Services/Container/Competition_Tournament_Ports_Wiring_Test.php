<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use PHPUnit\Framework\TestCase;
use Racketmanager\RacketManager;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

final class Competition_Tournament_Ports_Wiring_Test extends TestCase {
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
        $ns = 'Racketmanager\\Application\\';
        $rows = array();
        foreach ( array( 'Lookup', 'Finder', 'Event_Query', 'Overview_Query', 'Participant_Query', 'Event_Reader', 'Event_Removal', 'Rating', 'Event_Lookup', 'Config', 'Season_Command', 'League_Setup' ) as $n ) {
            $rows[ "Competition_{$n}_Interface" ] = array( $ns . "Competition\\Ports\\Competition_{$n}_Interface", Competition_Service::class );
        }
        foreach ( array( 'Lookup', 'Finder', 'Overview_Query', 'Event_Query', 'Draw_Query', 'Player_Query', 'Fixture_Query', 'Scheduled_Tasks', 'Plan', 'Setup', 'Listing' ) as $n ) {
            $rows[ "Tournament_{$n}_Interface" ] = array( $ns . "Tournament\\Ports\\Tournament_{$n}_Interface", Tournament_Service::class );
        }
        return $rows;
    }

    public function test_production_container_binds_all_ports_to_their_service_singleton(): void {
        $container = Container_Bootstrap::boot( $this->app );
        $ports     = self::ports();

        $this->assertCount( 23, $ports );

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
