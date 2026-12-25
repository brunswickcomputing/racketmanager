<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Admin_Upgrade;
use Racketmanager\Admin\Controllers\Upgrade_Admin_Controller;
use Racketmanager\Admin\Flash\Admin_Flash_Message_Store;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Flash_Error_Mapper;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Racketmanager\Services\Admin\Security\Wp_Action_Guard;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

require_once __DIR__ . '/../../wp-stubs.php';

if ( ! defined( 'RACKETMANAGER_DBVERSION' ) ) {
    define( 'RACKETMANAGER_DBVERSION', '10.0.26' );
}

final class Upgrade_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET     = array();
        $_POST    = array();
        $_REQUEST = array();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private Club_Query_Service_Interface $club_service;

    private Simple_Container $container;

    /**
     * Configure plugin options and a Club_Service stub on an Option_Service test double.
     */
    private function configure_plugin( Option_Service $plugin, string $dbversion ): Option_Service {
        $plugin->method( 'get_options' )->willReturn( [ 'dbversion' => $dbversion, 'keep' => 'me' ] );

        $this->club_service = $this->createStub( Club_Query_Service_Interface::class );
        $this->container    = new Simple_Container();
        $this->container->set( Club_Query_Service_Interface::class, $this->club_service );

        return $plugin;
    }

    /**
     * @param string $dbversion
     *
     * @return Option_Service|MockObject double with update_plugin_options() intercepted.
     * @throws Exception
     */
    private function make_plugin( string $dbversion ): Option_Service|MockObject {
        return $this->configure_plugin( $this->createMock( Option_Service::class ), $dbversion );
    }

    /**
     * Stub plugin for upgrade steps that never call update_plugin_options().
     */
    private function make_plugin_stub( string $dbversion ): Option_Service {
        return $this->configure_plugin( $this->createStub( Option_Service::class ), $dbversion );
    }

    public function test_run_at_current_dbversion_shows_errors_issues_no_ddl_and_persists_dbversion(): void {
        $db = $this->createMock( wpdb::class );
        $db->expects( self::never() )->method( 'query' );
        $db->expects( self::never() )->method( 'get_results' );

        $plugin = $this->make_plugin( RACKETMANAGER_DBVERSION );
        $plugin->expects( self::once() )
            ->method( 'update_plugin_options' )
            ->with( [ 'dbversion' => RACKETMANAGER_DBVERSION, 'keep' => 'me' ] );

        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $GLOBALS['wp_stubs_cache'] = [ 'tournaments' => [ 'cached' => 'keep' ] ];

        $result = \Racketmanager\Tests\Helpers\Migration_Runner_Factory::admin_runner( $plugin, $db, $this->club_service )->run();
        self::assertSame( array(), $result->log );
        self::assertSame( [ 'tournaments' => [ 'cached' => 'keep' ] ], $GLOBALS['wp_stubs_cache'] );
        self::assertSame( [], $GLOBALS['wp_stubs_cache_flushed_groups'] ?? [] );
        self::assertSame( 0, $GLOBALS['wp_stubs_cache_flush_calls'] ?? 0 );
    }

    public function test_v10_0_22_flushes_entity_groups_once_for_sites_at_10_0_21(): void {
        $db = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->expects( self::exactly( 3 ) )->method( 'query' )->with(
            self::logicalOr(
                self::stringContains( 'status_reason' ),
                self::stringContains( 'CREATE TABLE' ),
                self::stringContains( 'DROP `matchsecretary`' ),
                self::stringContains( 'racketmanager_league_teams CHANGE' )
            )
        );
        $db->method( 'get_results' )->willReturn( array() );

        $plugin = $this->make_plugin( '10.0.21' );
        $plugin->expects( self::once() )->method( 'update_plugin_options' )
            ->with( [ 'dbversion' => RACKETMANAGER_DBVERSION, 'keep' => 'me' ] );

        $GLOBALS['wp_stubs_cache_enabled']              = true;
        $GLOBALS['wp_stubs_cache_supports_flush_group'] = true;
        $GLOBALS['wp_stubs_cache'] = array_fill_keys(
            [ 'tournaments', 'clubs', 'players', 'competitions', 'leagues', 'unrelated' ],
            [ 'cached' => 'old' ]
        );

        $result = \Racketmanager\Tests\Helpers\Migration_Runner_Factory::admin_runner( $plugin, $db, $this->club_service )->run();
        self::assertSame( array( 'starting 10.0.22 upgrade', 'starting 10.0.23 upgrade', 'starting 10.0.24 upgrade', 'starting 10.0.25 upgrade', 'starting 10.0.26 upgrade' ), $result->log );

        self::assertSame( [ 'unrelated' => [ 'cached' => 'old' ] ], $GLOBALS['wp_stubs_cache'] );
        self::assertSame( [ 'tournaments', 'clubs', 'players', 'competitions', 'leagues' ], $GLOBALS['wp_stubs_cache_flushed_groups'] ?? [] );
        self::assertSame( 0, $GLOBALS['wp_stubs_cache_flush_calls'] ?? 0 );
    }

    public function test_v10_0_22_flushes_entire_cache_when_group_flush_is_unsupported(): void {
        $db = $this->createStub( wpdb::class );

        $plugin = $this->make_plugin( '10.0.21' );
        $plugin->expects( self::once() )->method( 'update_plugin_options' );

        $GLOBALS['wp_stubs_cache_enabled']              = true;
        $GLOBALS['wp_stubs_cache_supports_flush_group'] = false;
        $GLOBALS['wp_stubs_cache'] = [ 'tournaments' => [ 1 => 'old' ], 'unrelated' => [ 2 => 'other' ] ];

        $result = \Racketmanager\Tests\Helpers\Migration_Runner_Factory::admin_runner( $plugin, $db, $this->club_service )->run();
        self::assertSame( array( 'starting 10.0.22 upgrade', 'starting 10.0.23 upgrade', 'starting 10.0.24 upgrade', 'starting 10.0.25 upgrade', 'starting 10.0.26 upgrade' ), $result->log );

        self::assertSame( [], $GLOBALS['wp_stubs_cache'] );
        self::assertSame( [], $GLOBALS['wp_stubs_cache_flushed_groups'] ?? [] );
        self::assertSame( 1, $GLOBALS['wp_stubs_cache_flush_calls'] ?? 0 );
    }

    public function test_v10_0_19_adds_date_result_confirmed_column_when_missing(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturn( null );
        $db->expects( self::exactly( 4 ) )
            ->method( 'query' )
            ->with(
                self::logicalOr(
                    self::stringContains( 'CREATE TABLE' ),
                    self::stringContains( 'DROP `matchsecretary`' ),
                    self::stringContains( 'racketmanager_league_teams CHANGE' ),
                    self::stringContains( 'ALTER TABLE `wp_racketmanager_matches` ADD `date_result_confirmed` DATETIME NULL DEFAULT NULL AFTER `date_result_entered`' ),
                    self::stringContains( 'status_reason' )
                )
            );

        $plugin = $this->make_plugin( '10.0.18' );
        $plugin->expects( self::once() )
            ->method( 'update_plugin_options' )
            ->with( [ 'dbversion' => RACKETMANAGER_DBVERSION, 'keep' => 'me' ] );

        $result = \Racketmanager\Tests\Helpers\Migration_Runner_Factory::admin_runner( $plugin, $db, $this->club_service )->run();
        self::assertSame( array( 'starting 10.0.19 upgrade', 'starting 10.0.20 upgrade', 'starting 10.0.21 upgrade', 'starting 10.0.22 upgrade', 'starting 10.0.23 upgrade', 'starting 10.0.24 upgrade', 'starting 10.0.25 upgrade', 'starting 10.0.26 upgrade' ), $result->log );
    }

    public function test_v10_0_19_skips_alter_when_column_already_exists(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback( static fn( $sql ) => str_contains( (string) $sql, 'date_result_confirmed' ) ? 'date_result_confirmed' : null );
        $db->expects( self::exactly( 3 ) )->method( 'query' )->with(
            self::logicalOr(
                self::stringContains( 'status_reason' ),
                self::stringContains( 'CREATE TABLE' ),
                self::stringContains( 'DROP `matchsecretary`' ),
                self::stringContains( 'racketmanager_league_teams CHANGE' )
            )
        );
        $db->method( 'get_results' )->willReturn( array() );

        $plugin = $this->make_plugin( '10.0.18' );
        $plugin->expects( self::once() )->method( 'update_plugin_options' );

        $result = \Racketmanager\Tests\Helpers\Migration_Runner_Factory::admin_runner( $plugin, $db, $this->club_service )->run();
        self::assertSame( array( 'starting 10.0.19 upgrade', 'starting 10.0.20 upgrade', 'starting 10.0.21 upgrade', 'starting 10.0.22 upgrade', 'starting 10.0.23 upgrade', 'starting 10.0.24 upgrade', 'starting 10.0.25 upgrade', 'starting 10.0.26 upgrade' ), $result->log );
    }

    public function test_v10_0_21_migrates_orderofplay_column_to_json(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( '%s', "'%s'", (string) $sql ), $args ) );
        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback(
                static function ( $sql ) {
                    if ( str_contains( (string) $sql, 'SHOW TABLES LIKE' ) ) {
                        return 'wp_racketmanager_tournaments';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'orderofplay\'' ) ) {
                        return 'orderofplay';
                    }
                    return null;
                }
            );

        $serialized = 'a:1:{i:0;a:2:{s:5:"court";s:7:"Court 1";s:7:"matches";a:1:{i:0;s:6:"160142";}}}';
        $db->expects( self::exactly( 1 ) )
            ->method( 'get_results' )
            ->willReturnCallback(
                static function ( $sql ) use ( $serialized ) {
                    if ( 'SELECT `id`, `orderofplay` FROM `wp_racketmanager_tournaments`' === $sql ) {
                        return [
                            (object) [
                                'id'          => 20,
                                'orderofplay' => $serialized,
                            ],
                        ];
                    }
                    return [];
                }
            );

        $db->expects( self::once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_tournaments',
                [ 'orderofplay' => '[{"court":"Court 1","matches":["160142"]}]' ],
                [ 'id' => 20 ]
            );

        $plugin = $this->make_plugin( '10.0.20' );
        $plugin->expects( self::once() )
            ->method( 'update_plugin_options' )
            ->with( [ 'dbversion' => RACKETMANAGER_DBVERSION, 'keep' => 'me' ] );

        $result = \Racketmanager\Tests\Helpers\Migration_Runner_Factory::admin_runner( $plugin, $db, $this->club_service )->run();
        self::assertSame( array( 'starting 10.0.21 upgrade', 'starting 10.0.22 upgrade', 'starting 10.0.23 upgrade', 'starting 10.0.24 upgrade', 'starting 10.0.25 upgrade', 'starting 10.0.26 upgrade' ), $result->log );
    }

    public function test_admin_upgrade_page_runs_the_upgrade_with_the_global_connection_and_flashes_its_output(): void {
        $_POST['doUpgrade']             = '1';
        $_REQUEST['racketmanager_nonce'] = 'nonce';
        $GLOBALS['wp_stubs_current_user_can']       = true;
        $GLOBALS['wp_stubs_wp_verify_nonce_return'] = true;

        $db = $this->createStub( wpdb::class );
        $db->postmeta    = 'wp_postmeta';

        $plugin = $this->make_plugin( '10.0.17' );
        $plugin->expects( self::once() )
            ->method( 'update_plugin_options' )
            ->with( self::callback( static fn( array $options ): bool => RACKETMANAGER_DBVERSION === $options['dbversion'] ) );

        $redirector = $this->createMock( Admin_Redirector_Interface::class );
        $redirector->expects( self::once() )
            ->method( 'redirect' )
            ->with( self::stringContains( 'page=racketmanager' ) );

        $flash_store = $this->createMock( Admin_Flash_Message_Store::class );
        $flash_store->expects( self::once() )
            ->method( 'set' )
            ->with(
                self::logicalAnd(
                    self::stringStartsWith( 'Upgrade successful' ),
                    self::stringContains( '<p>starting 10.0.19 upgrade</p>' ),
                    self::stringContains( '<p>starting 10.0.20 upgrade</p>' ),
                    self::stringContains( '<p>starting 10.0.21 upgrade</p>' ),
                    self::stringContains( '<p>starting 10.0.22 upgrade</p>' ),
                    self::stringContains( '<p>starting 10.0.23 upgrade</p>' )
                ),
                false
            );

        $message_service = new Admin_Message_Service( $flash_store );
        $actions         = new Admin_Action_Adapter( $message_service, $redirector, new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );
        $guard           = new Wp_Action_Guard();

        $controller = new Upgrade_Admin_Controller( $plugin, $guard, \Racketmanager\Tests\Helpers\Migration_Runner_Factory::admin_runner( $plugin, $db, $this->club_service ) );
        $this->container->set( Upgrade_Admin_Controller::class, fn() => $controller );

        $screens = new Admin_Screen_Presenter(
            $this->createStub( View_Renderer_Interface::class ),
            $message_service
        );

        $admin = new Admin_Upgrade(
            new \Racketmanager\Infrastructure\Wordpress\Admin\Container_Controller_Locator( $this->container ),
            $message_service,
            $actions,
            $screens
        );

        $admin->handle_display();
    }

    public function test_v10_0_23_updates_serialized_rows_to_json_for_sites_at_10_0_22(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], (string) $sql ), $args ) );

        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback(
                static function ( $sql ) {
                    if ( str_contains( (string) $sql, 'SHOW TABLES LIKE \'wp_racketmanager_teams\'' ) ) {
                        return 'wp_racketmanager_teams';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'roster\'' ) ) {
                        return 'roster';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'id\'' ) ) {
                        return 'id';
                    }
                    if ( str_contains( (string) $sql, 'COUNT(*)' ) ) {
                        return '1';
                    }
                    return null;
                }
            );

        $serialized_roster = serialize( [ 101, 102, 103 ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy fixture data.
        $db->expects( self::atLeastOnce() )
            ->method( 'get_results' )
            ->willReturnCallback(
                static function ( $sql ) use ( $serialized_roster ) {
                    if ( str_contains( (string) $sql, 'wp_racketmanager_teams' ) ) {
                        return [
                            (object) [
                                'id'     => 5,
                                'roster' => $serialized_roster,
                            ],
                        ];
                    }
                    return [];
                }
            );

        $db->expects( self::once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_teams',
                [ 'roster' => '[101,102,103]' ],
                [ 'id' => 5 ]
            )
            ->willReturn( 1 );

        $plugin = $this->make_plugin( '10.0.22' );
        $plugin->expects( self::once() )
            ->method( 'update_plugin_options' )
            ->with( [ 'dbversion' => RACKETMANAGER_DBVERSION, 'keep' => 'me' ] );

        $result = \Racketmanager\Tests\Helpers\Migration_Runner_Factory::admin_runner( $plugin, $db, $this->club_service )->run();
        self::assertSame( array( 'starting 10.0.23 upgrade', 'starting 10.0.24 upgrade', 'starting 10.0.25 upgrade', 'starting 10.0.26 upgrade' ), $result->log );
    }

    public function test_v10_0_23_migration_error_prevents_dbversion_update(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], (string) $sql ), $args ) );

        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback(
                static function ( $sql ) {
                    if ( str_contains( (string) $sql, 'SHOW TABLES LIKE \'wp_racketmanager_teams\'' ) ) {
                        return 'wp_racketmanager_teams';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'roster\'' ) ) {
                        return 'roster';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'id\'' ) ) {
                        return 'id';
                    }
                    if ( str_contains( (string) $sql, 'COUNT(*)' ) ) {
                        return '1';
                    }
                    return null;
                }
            );

        // Corrupt serialized string that fails unserialization
        $corrupt_roster = 'a:2:{s:4:"test";i:1;}';
        $db->expects( self::atLeastOnce() )
            ->method( 'get_results' )
            ->willReturnCallback(
                static function ( $sql ) use ( $corrupt_roster ) {
                    if ( str_contains( (string) $sql, 'wp_racketmanager_teams' ) ) {
                        return [
                            (object) [
                                'id'     => 5,
                                'roster' => $corrupt_roster,
                            ],
                        ];
                    }
                    return [];
                }
            );

        $db->expects( self::never() )->method( 'update' );

        // update_plugin_options must NEVER be called with 10.0.23 when migration fails
        $plugin = $this->make_plugin( '10.0.22' );
        $plugin->expects( self::never() )->method( 'update_plugin_options' );

        try {
            \Racketmanager\Tests\Helpers\Migration_Runner_Factory::admin_runner( $plugin, $db, $this->club_service )->run();
            self::fail( 'Expected upgrade failure' );
        } catch ( \Racketmanager\Application\Admin\Exceptions\Database_Upgrade_Failed_Exception $e ) {
            self::assertSame( '10.0.23', $e->failed_version() );
            self::assertStringContainsString( 'Migration to JSON encountered 1 error(s)', $e->getMessage() );
            self::assertStringContainsString( 'wp racketmanager migrate-serialized-data', $e->getMessage() );
            self::assertSame( array( 'starting 10.0.23 upgrade' ), $e->log() );
        }
    }

    public function test_v10_0_23_failed_batch_select_is_typed_failure_and_dbversion_unchanged(): void {
        $db             = $this->createMock( wpdb::class );
        $db->prefix     = 'wp_';
        $db->last_error = '';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], (string) $sql ), $args ) );
        $db->method( 'get_var' )->willReturnCallback(
            static function ( $sql ) use ( $db ) {
                $db->last_error = '';
                if ( str_contains( (string) $sql, 'SHOW TABLES LIKE \'wp_racketmanager_teams\'' ) ) {
                    return 'wp_racketmanager_teams';
                }
                if ( str_contains( (string) $sql, 'LIKE \'roster\'' ) ) {
                    return 'roster';
                }
                if ( str_contains( (string) $sql, 'LIKE \'id\'' ) ) {
                    return 'id';
                }
                return str_contains( (string) $sql, 'COUNT(*)' ) ? '1' : null;
            }
        );
        $db->method( 'get_results' )->willReturnCallback(
            static function () use ( $db ) {
                $db->last_error = 'Lock wait timeout';
                return array();
            }
        );
        $db->expects( self::never() )->method( 'update' );

        $plugin = $this->make_plugin( '10.0.22' );
        $plugin->expects( self::never() )->method( 'update_plugin_options' );

        try {
            \Racketmanager\Tests\Helpers\Migration_Runner_Factory::admin_runner( $plugin, $db, $this->club_service )->run();
            self::fail( 'Expected upgrade failure' );
        } catch ( \Racketmanager\Application\Admin\Exceptions\Database_Upgrade_Failed_Exception $e ) {
            self::assertSame( '10.0.23', $e->failed_version() );
            self::assertStringContainsString( 'query failed', $e->getMessage() );
            self::assertStringContainsString( 'Lock wait timeout', $e->getMessage() );
            self::assertSame( array( 'starting 10.0.23 upgrade' ), $e->log() );
        }
    }

    public function test_v10_0_7_migrates_serialized_arrays_only(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';

        $db->expects( self::once() )
            ->method( 'query' )
            ->with( 'ALTER TABLE `wp_racketmanager_competitions` CHANGE `seasons` `seasons` JSON NULL DEFAULT NULL' );

        $serialized_array  = serialize( [ '2025' => [ 'name' => '2025' ] ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy fixture data.
        $serialized_scalar = serialize( 'not-an-array' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy fixture data.
        $serialized_null   = serialize( null ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy fixture data (N;).
        $corrupt           = 'a:2:{invalid';
        $already_json      = '{"2024":{"name":"2024"}}';

        $db->expects( self::once() )
            ->method( 'get_results' )
            ->willReturn(
                [
                    (object) [ 'id' => 1, 'seasons' => $serialized_array ],
                    (object) [ 'id' => 2, 'seasons' => $serialized_scalar ],
                    (object) [ 'id' => 3, 'seasons' => $serialized_null ],
                    (object) [ 'id' => 4, 'seasons' => $corrupt ],
                    (object) [ 'id' => 5, 'seasons' => $already_json ],
                ]
            );

        // Only row 1 (the serialized array) should be updated to JSON
        $db->expects( self::once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_competitions',
                [ 'seasons' => '{"2025":{"name":"2025"}}' ],
                [ 'id' => 1 ],
                [ '%s' ],
                [ '%d' ]
            )
            ->willReturn( 1 );

        $plugin = $this->make_plugin_stub( '10.0.6' );
        $migration = new \Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_7( new \Racketmanager\Infrastructure\Migration\Checked_Database( $db ) );

        $migration->up();
        $output = implode( "\n", $migration->drain_log() );

        self::assertStringContainsString( 'starting 10.0.7 upgrade', $output );
        self::assertStringContainsString( 'Updated 1 competition row(s) to JSON seasons.', $output );
    }

    public function test_v10_0_8_migrates_serialized_arrays_normalises_json_and_falls_back_to_empty_array(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';

        $db->expects( self::once() )
            ->method( 'query' )
            ->with( 'ALTER TABLE `wp_racketmanager_events` CHANGE `seasons` `seasons` JSON NULL DEFAULT NULL' );

        $serialized_array  = serialize( [ 'summer-2025' ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy fixture data.
        $serialized_scalar = serialize( 'single-string' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy fixture data.
        $serialized_null   = serialize( null ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy fixture data (N;).
        $corrupt           = 'a:2:{invalid';
        $already_json_arr  = '["summer-2024"]';
        $empty_string      = '';
        $null_value        = null;

        $db->expects( self::once() )
            ->method( 'get_results' )
            ->willReturn(
                [
                    (object) [ 'id' => 1, 'seasons' => $serialized_array ],
                    (object) [ 'id' => 2, 'seasons' => $serialized_scalar ],
                    (object) [ 'id' => 3, 'seasons' => $serialized_null ],
                    (object) [ 'id' => 4, 'seasons' => $corrupt ],
                    (object) [ 'id' => 5, 'seasons' => $already_json_arr ],
                    (object) [ 'id' => 6, 'seasons' => $empty_string ],
                    (object) [ 'id' => 7, 'seasons' => $null_value ],
                ]
            );

        $updates = [];
        $db->expects( self::exactly( 6 ) )
            ->method( 'update' )
            ->willReturnCallback(
                function ( $table, $data, $where ) use ( &$updates ) {
                    $updates[ $where['id'] ] = [
                        'table' => $table,
                        'data'  => $data,
                    ];
                    return 1;
                }
            );

        $plugin = $this->make_plugin_stub( '10.0.7' );
        $migration = new \Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_8( new \Racketmanager\Infrastructure\Migration\Checked_Database( $db ) );

        $migration->up();
        $output = implode( "\n", $migration->drain_log() );

        self::assertStringContainsString( 'starting 10.0.8 upgrade', $output );

        // Row 1: serialized array -> valid JSON array
        self::assertSame( [ 'seasons' => '["summer-2025"]' ], $updates[1]['data'] );
        // Row 2: serialized scalar -> historical fallback '[]'
        self::assertSame( [ 'seasons' => '[]' ], $updates[2]['data'] );
        // Row 3: serialized null (N;) -> historical fallback '[]'
        self::assertSame( [ 'seasons' => '[]' ], $updates[3]['data'] );
        // Row 4: corrupt serialized -> historical fallback '[]'
        self::assertSame( [ 'seasons' => '[]' ], $updates[4]['data'] );
        // Row 5: already identical JSON array -> NOT updated (no update recorded for id 5)
        self::assertArrayNotHasKey( 5, $updates );
        // Row 6: empty string -> '[]'
        self::assertSame( [ 'seasons' => '[]' ], $updates[6]['data'] );
        // Row 7: null -> '[]'
        self::assertSame( [ 'seasons' => '[]' ], $updates[7]['data'] );
    }

    public function test_v10_0_9_migrates_serialized_arrays_only(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';

        $serialized_array  = serialize( [ 'rule' => 'standard', 'max' => 5 ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy fixture data.
        $serialized_scalar = serialize( 'simple_string' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy fixture data.
        $serialized_null   = serialize( null ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Legacy fixture data (N;).
        $corrupt           = 'a:2:{invalid';
        $already_json      = '{"rule":"standard","max":5}';
        $empty_string      = '';

        $db->expects( self::once() )
            ->method( 'get_results' )
            ->willReturn(
                [
                    (object) [ 'id' => 1, 'settings' => $serialized_array ],
                    (object) [ 'id' => 2, 'settings' => $serialized_scalar ],
                    (object) [ 'id' => 3, 'settings' => $serialized_null ],
                    (object) [ 'id' => 4, 'settings' => $corrupt ],
                    (object) [ 'id' => 5, 'settings' => $already_json ],
                    (object) [ 'id' => 6, 'settings' => $empty_string ],
                ]
            );

        $updates = [];
        $db->expects( self::exactly( 2 ) )
            ->method( 'update' )
            ->willReturnCallback(
                function ( $table, $data, $where ) use ( &$updates ) {
                    $updates[ $where['id'] ] = [
                        'table' => $table,
                        'data'  => $data,
                    ];
                    return 1;
                }
            );

        $plugin = $this->make_plugin_stub( '10.0.8' );
        $migration = new \Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_9( new \Racketmanager\Infrastructure\Migration\Checked_Database( $db ) );

        $migration->up();
        $output = implode( "\n", $migration->drain_log() );

        self::assertStringContainsString( 'starting 10.0.9 upgrade', $output );

        // Row 1: serialized array -> valid JSON object/array
        self::assertSame( [ 'settings' => '{"rule":"standard","max":5}' ], $updates[1]['data'] );
        // Row 2: serialized scalar -> NOT updated (historical semantics only migrated arrays)
        self::assertArrayNotHasKey( 2, $updates );
        // Row 3: serialized null -> NOT updated
        self::assertArrayNotHasKey( 3, $updates );
        // Row 4: corrupt -> NOT updated
        self::assertArrayNotHasKey( 4, $updates );
        // Row 5: already JSON -> NOT updated
        self::assertArrayNotHasKey( 5, $updates );
        // Row 6: empty string -> normalized to '{}'
        self::assertSame( [ 'settings' => '{}' ], $updates[6]['data'] );
    }
}
