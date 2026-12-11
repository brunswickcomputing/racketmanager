<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Repositories\Club_Repository;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

final class Club_Repository_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_find_by_id_returns_hydrated_club_entity(): void {
        $wpdb         = $this->createStub( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->method( 'prepare' )->willReturn( '`id` = 10' );
        $wpdb->method( 'get_row' )->willReturn(
            (object) array(
                'id'         => 10,
                'name'       => 'Leigh Road LTC',
                'shortcode'  => 'LRLTC',
                'type'       => 'affiliated',
                'website'    => 'https://leighroad.example',
                'contactno'  => '01702 000000',
                'founded'    => 1925,
                'facilities' => 'Clubhouse, floodlights',
                'address'    => 'Leigh Road, SS9',
            )
        );

        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Unit test setup of global wpdb mock.
        $GLOBALS['wpdb'] = $wpdb;

        $repository = new Club_Repository( $wpdb );
        $club       = $repository->find_by_id( 10 );

        $this->assertInstanceOf( Club::class, $club );
        $this->assertSame( 10, $club->id );
        $this->assertSame( 'Leigh Road LTC', $club->name );
        $this->assertSame( 'LRLTC', $club->shortcode );
        $this->assertSame( 1925, $club->founded );
    }

    public function test_find_all_returns_array_of_hydrated_clubs(): void {
        $wpdb         = $this->createStub( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->method( 'prepare' )->willReturnCallback(
            function ( $query, ...$args ) {
                return empty( $args ) ? $query : vsprintf( str_replace( '%s', "'%s'", $query ), $args );
            }
        );
        $wpdb->method( 'get_results' )->willReturn(
            array(
                (object) array(
                    'id'      => 1,
                    'name'    => 'Club 1',
                    'founded' => 1950,
                ),
                (object) array(
                    'id'      => 2,
                    'name'    => 'Club 2',
                    'founded' => 1960,
                ),
            )
        );
        $wpdb->method( 'get_row' )->willReturnCallback(
            function ( $query ) {
                if ( str_contains( (string) $query, '2' ) ) {
                    return (object) array(
                        'id'        => 2,
                        'name'      => 'Club 2',
                        'shortcode' => 'C2',
                        'type'      => 'affiliated',
                        'founded'   => 1960,
                    );
                }
                return (object) array(
                    'id'        => 1,
                    'name'      => 'Club 1',
                    'shortcode' => 'C1',
                    'type'      => 'affiliated',
                    'founded'   => 1950,
                );
            }
        );

        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Unit test setup of global wpdb mock.
        $GLOBALS['wpdb'] = $wpdb;

        $repository = new Club_Repository( $wpdb );
        $clubs      = $repository->find_all();

        $this->assertIsArray( $clubs );
        $this->assertCount( 2, $clubs );
        $this->assertInstanceOf( Club::class, $clubs[0] );
        $this->assertInstanceOf( Club::class, $clubs[1] );
        $this->assertSame( 'Club 1', $clubs[0]->name );
        $this->assertSame( 'Club 2', $clubs[1]->name );
    }

    public function test_is_player_in_club_queries_db_on_cache_miss_and_caches_result(): void {
        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $GLOBALS['wp_stubs_cache']         = array();

        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->method( 'prepare' )->willReturnCallback(
            function ( $query, ...$args ) {
                return vsprintf( str_replace( array( '%d', '%s' ), array( '%d', "'%s'" ), $query ), $args );
            }
        );
        $wpdb->expects( $this->once() )
            ->method( 'get_var' )
            ->willReturn( '1' );

        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Unit test setup of global wpdb mock.
        $GLOBALS['wpdb'] = $wpdb;

        $repository = new Club_Repository( $wpdb );
        $args       = array(
            'player' => 5,
            'team'   => 10,
            'active' => true,
        );

        // First call should query the database.
        $result_first = $repository->is_player_in_club( $args );
        $this->assertTrue( $result_first );

        // Second call with identical arguments should hit the cache without calling get_var again.
        $result_second = $repository->is_player_in_club( $args );
        $this->assertTrue( $result_second );
    }

    public function test_is_player_in_club_caches_false_result_when_count_is_zero(): void {
        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $GLOBALS['wp_stubs_cache']         = array();

        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->method( 'prepare' )->willReturnCallback(
            function ( $query, ...$args ) {
                return vsprintf( str_replace( array( '%d', '%s' ), array( '%d', "'%s'" ), $query ), $args );
            }
        );
        $wpdb->expects( $this->once() )
            ->method( 'get_var' )
            ->willReturn( '0' );

        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Unit test setup of global wpdb mock.
        $GLOBALS['wpdb'] = $wpdb;

        $repository = new Club_Repository( $wpdb );
        $args       = array(
            'player' => 99,
        );

        // First call queries the database and receives 0.
        $result_first = $repository->is_player_in_club( $args );
        $this->assertFalse( $result_first );

        // Second call should return cached false without querying database again.
        $result_second = $repository->is_player_in_club( $args );
        $this->assertFalse( $result_second );
    }

    public function test_is_player_in_club_queries_database_again_after_cache_flush(): void {
        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $GLOBALS['wp_stubs_cache']         = array();

        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->method( 'prepare' )->willReturnCallback(
            function ( $query, ...$args ) {
                return vsprintf( str_replace( array( '%d', '%s' ), array( '%d', "'%s'" ), $query ), $args );
            }
        );
        $wpdb->expects( $this->exactly( 2 ) )
            ->method( 'get_var' )
            ->willReturn( '1' );

        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Unit test setup of global wpdb mock.
        $GLOBALS['wpdb'] = $wpdb;

        $repository = new Club_Repository( $wpdb );
        $args       = array(
            'player' => 5,
        );

        $this->assertTrue( $repository->is_player_in_club( $args ) );

        // Flush cache group.
        wp_cache_flush_group( 'club_players' );

        // Calling after cache flush must query the database again.
        $this->assertTrue( $repository->is_player_in_club( $args ) );
    }

    public function test_delete_flushes_club_players_cache_group(): void {
        $GLOBALS['wp_stubs_cache_enabled']               = true;
        $GLOBALS['wp_stubs_cache']['clubs']              = array( 'c1' => 'v1' );
        $GLOBALS['wp_stubs_cache']['club_players']       = array( 'cp1' => 'v2' );

        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->method( 'prepare' )->willReturn( 'DELETE FROM wp_racketmanager_clubs WHERE id = 10' );
        $wpdb->expects( $this->once() )
            ->method( 'query' )
            ->willReturn( 1 );

        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Unit test setup of global wpdb mock.
        $GLOBALS['wpdb'] = $wpdb;

        $repository = new Club_Repository( $wpdb );
        $result     = $repository->delete( 10 );

        $this->assertTrue( $result );
        $this->assertArrayNotHasKey( 'clubs', $GLOBALS['wp_stubs_cache'] );
        $this->assertArrayNotHasKey( 'club_players', $GLOBALS['wp_stubs_cache'] );
    }
}
