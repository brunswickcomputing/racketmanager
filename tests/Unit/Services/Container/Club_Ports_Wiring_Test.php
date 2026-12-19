<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Ports\Club_Authorization_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Command_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Role_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use ReflectionClass;
use wpdb;

final class Club_Ports_Wiring_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $wpdb_mock         = $this->createStub( wpdb::class );
        $wpdb_mock->prefix = 'wp_';
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['wpdb'] = $wpdb_mock;
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private static function ports(): array {
        return array(
            Club_Query_Service_Interface::class,
            Club_Command_Service_Interface::class,
            Club_Role_Service_Interface::class,
            Club_Authorization_Service_Interface::class,
        );
    }

    public function test_container_binds_each_club_port_to_the_same_service_instance(): void {
        $container = Container_Bootstrap::boot();
        $concrete  = $container->get( Club_Service::class );

        $this->assertInstanceOf( Club_Service::class, $concrete );
        foreach ( self::ports() as $port ) {
            $this->assertTrue( $container->has( $port ), "$port is not bound" );
            $instance = $container->get( $port );
            $this->assertInstanceOf( $port, $instance );
            $this->assertSame( $concrete, $instance, "$port does not resolve to the shared service" );
        }
    }

    public function test_narrow_club_ports_have_at_most_ten_methods_and_cover_all_club_service_methods(): void {
        $covered = array();
        foreach ( self::ports() as $port ) {
            $methods = array_map( static fn( $m ) => $m->getName(), ( new ReflectionClass( $port ) )->getMethods() );
            $this->assertLessThanOrEqual( 10, count( $methods ), "$port has too many methods" );
            $covered = array_merge( $covered, $methods );
        }
        $legacy = array( 'get_club', 'get_club_by_shortcode', 'get_clubs', 'get_clubs_with_details', 'get_club_details', 'add_club', 'update_club', 'remove_club', 'create_team', 'set_club_role', 'reassign_role_user', 'add_club_role', 'remove_club_role', 'get_roles_for_club', 'get_role', 'is_user_match_secretary', 'can_user_update', 'can_user_update_as_captain', 'can_user_update_players', 'is_player_captain' );
        sort( $covered );
        sort( $legacy );
        $this->assertSame( $legacy, $covered );
    }
}
