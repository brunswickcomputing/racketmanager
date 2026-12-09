<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use WP_Role;
use wpdb;

/**
 * Tests for plugin uninstallation (uninstall.php).
 */
final class Uninstall_Test extends TestCase {

    #[RunInSeparateProcess]
    #[PreserveGlobalState( false )]
    public function test_uninstall_removes_tables_options_transients_crons_and_capabilities(): void {
        if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
            define( 'WP_UNINSTALL_PLUGIN', true );
        }

        $admin_role = new WP_Role(
            'administrator',
            [
                'racketmanager_settings' => true,
                'view_leagues'           => true,
                'edit_leagues'           => true,
                'edit_league_settings'   => true,
                'del_leagues'            => true,
                'edit_seasons'           => true,
                'del_seasons'            => true,
                'edit_teams'             => true,
                'del_teams'              => true,
                'edit_matches'           => true,
                'del_matches'            => true,
                'update_results'         => true,
                'export_leagues'         => true,
                'import_leagues'         => true,
                'manage_racketmanager'   => true,
                'racketmanager'          => true,
                'racket_manager'         => true,
                'manage_options'         => true,
            ]
        );

        $editor_role = new WP_Role(
            'editor',
            [
                'view_leagues'   => true,
                'racketmanager'  => true,
                'racket_manager' => true,
                'edit_posts'     => true,
            ]
        );

        $GLOBALS['wp_stubs_roles'] = [
            'administrator' => $admin_role,
            'editor'        => $editor_role,
        ];

        $recording_wpdb = new class() extends wpdb {
            /** @var list<array{query: string, args: array}> */
            public array $prepares = [];
            /** @var list<string> */
            public array $queries = [];

            public function __construct() {
                $this->prefix  = 'wp_';
                $this->options = 'wp_options';
            }

            public function prepare( $query, ...$args ) {
                $this->prepares[] = [
                    'query' => $query,
                    'args'  => ( 1 === count( $args ) && is_array( $args[0] ) ) ? $args[0] : $args,
                ];
                return parent::prepare( $query, ...$args );
            }

            public function get_col( $query = null, $x = 0 ) {
                $this->queries[] = (string) $query;
                if ( is_string( $query ) && str_contains( $query, 'SHOW TABLES LIKE' ) ) {
                    return [
                        'wp_racketmanager_leagues',
                        'wp_racketmanager_teams',
                        'wp_racketmanager_matches',
                    ];
                }
                if ( is_string( $query ) && str_contains( $query, 'option_name LIKE' ) ) {
                    return [
                        'racketmanager_page_tournaments-archive_id',
                        'racketmanager_page_login_id',
                    ];
                }
                return [];
            }

            public function query( $query ) {
                $this->queries[] = (string) $query;
                return true;
            }
        };

        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['wpdb']                       = $recording_wpdb;
        $GLOBALS['wp_stubs_deleted_options']   = [];
        $GLOBALS['wp_unscheduled_hooks']       = [];

        require dirname( __DIR__, 2 ) . '/uninstall.php';

        // 1. Verify SHOW TABLES query escaped literal underscore in prefix
        $show_tables_prepares = array_values(
            array_filter(
                $recording_wpdb->prepares,
                static fn( array $p ): bool => str_contains( $p['query'], 'SHOW TABLES LIKE' )
            )
        );
        self::assertCount( 1, $show_tables_prepares );
        self::assertSame( 'SHOW TABLES LIKE %s', $show_tables_prepares[0]['query'] );
        self::assertSame( [ 'wp\_racketmanager%' ], $show_tables_prepares[0]['args'] );

        // 2. Verify DROP TABLE queries with %i for each returned table
        $drop_prepares = array_values(
            array_filter(
                $recording_wpdb->prepares,
                static fn( array $p ): bool => str_contains( $p['query'], 'DROP TABLE IF EXISTS' )
            )
        );
        self::assertCount( 3, $drop_prepares );
        self::assertSame( 'DROP TABLE IF EXISTS %i', $drop_prepares[0]['query'] );
        self::assertSame( [ 'wp_racketmanager_leagues' ], $drop_prepares[0]['args'] );
        self::assertSame( [ 'wp_racketmanager_teams' ], $drop_prepares[1]['args'] );
        self::assertSame( [ 'wp_racketmanager_matches' ], $drop_prepares[2]['args'] );

        $drop_queries = array_filter(
            $recording_wpdb->queries,
            static fn( string $q ): bool => str_contains( $q, 'DROP TABLE IF EXISTS' )
        );
        self::assertCount( 3, $drop_queries );
        self::assertContains( 'DROP TABLE IF EXISTS `wp_racketmanager_leagues`', $drop_queries );
        self::assertContains( 'DROP TABLE IF EXISTS `wp_racketmanager_teams`', $drop_queries );
        self::assertContains( 'DROP TABLE IF EXISTS `wp_racketmanager_matches`', $drop_queries );

        // 3. Verify options deletion (core options and dynamically discovered page options)
        self::assertContains( 'racketmanager', $GLOBALS['wp_stubs_deleted_options'] );
        self::assertContains( 'racketmanager_billing', $GLOBALS['wp_stubs_deleted_options'] );
        self::assertContains( 'racketmanager_page_tournaments-archive_id', $GLOBALS['wp_stubs_deleted_options'] );
        self::assertContains( 'racketmanager_page_login_id', $GLOBALS['wp_stubs_deleted_options'] );

        $page_opt_prepares = array_values(
            array_filter(
                $recording_wpdb->prepares,
                static fn( array $p ): bool => str_contains( $p['query'], 'SELECT option_name FROM' )
            )
        );
        self::assertCount( 1, $page_opt_prepares );
        self::assertSame( 'SELECT option_name FROM wp_options WHERE option_name LIKE %s', $page_opt_prepares[0]['query'] );
        self::assertSame( [ 'racketmanager\_page\_%\_id' ], $page_opt_prepares[0]['args'] );

        // 4. Verify transients deletion with literal underscores escaped
        $transient_prepares = array_values(
            array_filter(
                $recording_wpdb->prepares,
                static fn( array $p ): bool => str_contains( $p['query'], 'DELETE FROM' )
            )
        );
        self::assertCount( 1, $transient_prepares );
        self::assertSame(
            'DELETE FROM wp_options WHERE option_name LIKE %s OR option_name LIKE %s',
            $transient_prepares[0]['query']
        );
        self::assertSame(
            [ '\_transient\_racketmanager\_%', '\_transient\_timeout\_racketmanager\_%' ],
            $transient_prepares[0]['args']
        );

        // 5. Verify cron hooks unscheduled (all 13 hooks)
        self::assertCount( 13, $GLOBALS['wp_unscheduled_hooks'] );
        $expected_cron_hooks = [
            'rm_resultPending',
            'rm_confirmationPending',
            'rm_calculate_player_ratings',
            'racketmanager_report_fixture_result',
            'rm_calculate_tournament_ratings',
            'rm_calculate_team_ratings',
            'rm_notify_team_entry_open',
            'rm_notify_team_entry_reminder',
            'rm_notify_tournament_entry_open',
            'rm_notify_tournament_entry_reminder',
            'rm_notify_tournament_finalists',
            'rm_send_invoices',
            'racketmanager_async_domain_event',
        ];
        self::assertSame( $expected_cron_hooks, $GLOBALS['wp_unscheduled_hooks'] );

        // 6. Verify capabilities removed from administrator and editor
        self::assertFalse( $admin_role->has_cap( 'racketmanager_settings' ) );
        self::assertFalse( $admin_role->has_cap( 'view_leagues' ) );
        self::assertFalse( $admin_role->has_cap( 'edit_leagues' ) );
        self::assertFalse( $admin_role->has_cap( 'edit_league_settings' ) );
        self::assertFalse( $admin_role->has_cap( 'del_leagues' ) );
        self::assertFalse( $admin_role->has_cap( 'edit_seasons' ) );
        self::assertFalse( $admin_role->has_cap( 'del_seasons' ) );
        self::assertFalse( $admin_role->has_cap( 'edit_teams' ) );
        self::assertFalse( $admin_role->has_cap( 'del_teams' ) );
        self::assertFalse( $admin_role->has_cap( 'edit_matches' ) );
        self::assertFalse( $admin_role->has_cap( 'del_matches' ) );
        self::assertFalse( $admin_role->has_cap( 'update_results' ) );
        self::assertFalse( $admin_role->has_cap( 'export_leagues' ) );
        self::assertFalse( $admin_role->has_cap( 'import_leagues' ) );
        self::assertFalse( $admin_role->has_cap( 'manage_racketmanager' ) );
        self::assertFalse( $admin_role->has_cap( 'racketmanager' ) );
        self::assertFalse( $admin_role->has_cap( 'racket_manager' ) );
        self::assertTrue( $admin_role->has_cap( 'manage_options' ) );

        self::assertFalse( $editor_role->has_cap( 'view_leagues' ) );
        self::assertFalse( $editor_role->has_cap( 'racketmanager' ) );
        self::assertFalse( $editor_role->has_cap( 'racket_manager' ) );
        self::assertTrue( $editor_role->has_cap( 'edit_posts' ) );
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState( false )]
    public function test_uninstall_handles_missing_roles_and_no_tables_gracefully(): void {
        if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
            define( 'WP_UNINSTALL_PLUGIN', true );
        }

        $role_lookups = [];
        $GLOBALS['wp_stubs_get_role_callback'] = static function ( $role ) use ( &$role_lookups ) {
            $role_lookups[] = $role;
            return null;
        };

        $recording_wpdb = new class() extends wpdb {
            public array $prepares = [];
            public array $queries = [];

            public function __construct() {
                $this->prefix  = 'wp_';
                $this->options = 'wp_options';
            }

            public function prepare( $query, ...$args ) {
                $this->prepares[] = [
                    'query' => $query,
                    'args'  => ( 1 === count( $args ) && is_array( $args[0] ) ) ? $args[0] : $args,
                ];
                return parent::prepare( $query, ...$args );
            }

            public function get_col( $query = null, $x = 0 ) {
                return [];
            }

            public function query( $query ) {
                $this->queries[] = (string) $query;
                return true;
            }
        };

        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['wpdb']                     = $recording_wpdb;
        $GLOBALS['wp_stubs_deleted_options'] = [];
        $GLOBALS['wp_unscheduled_hooks']     = [];

        require dirname( __DIR__, 2 ) . '/uninstall.php';

        // When no tables match, no DROP TABLE queries should be executed
        $drop_queries = array_filter(
            $recording_wpdb->queries,
            static fn( string $q ): bool => str_contains( $q, 'DROP TABLE' )
        );
        self::assertEmpty( $drop_queries );

        // Both role lookups happened and returned null, so the null guards must skip capability removal
        self::assertSame( [ 'administrator', 'editor' ], $role_lookups );

        // Standard options and transients queries still run safely
        self::assertContains( 'racketmanager', $GLOBALS['wp_stubs_deleted_options'] );
        self::assertContains( 'racketmanager_billing', $GLOBALS['wp_stubs_deleted_options'] );
        self::assertCount( 13, $GLOBALS['wp_unscheduled_hooks'] );
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState( false )]
    public function test_uninstall_cron_hooks_match_bootstrap_definitions_without_drift(): void {
        if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
            define( 'WP_UNINSTALL_PLUGIN', true );
        }

        require_once dirname( __DIR__, 2 ) . '/uninstall.php';

        $uninstall_hooks = \Racketmanager\racketmanager_uninstall_cron_hooks();
        self::assertCount( 13, $uninstall_hooks );

        $bootstrap_hooks = [];
        foreach ( Plugin_Bootstrap::APP_TASK_HOOKS as $task ) {
            $bootstrap_hooks[] = $task[0];
        }
        foreach ( Plugin_Bootstrap::SERVICE_TASK_HOOKS as $task ) {
            $bootstrap_hooks[] = $task[0];
        }

        sort( $uninstall_hooks );
        sort( $bootstrap_hooks );

        self::assertSame(
            $bootstrap_hooks,
            $uninstall_hooks,
            'racketmanager_uninstall_cron_hooks() has drifted from Plugin_Bootstrap task hook constants.'
        );
    }

    public function test_uninstall_file_exits_early_when_wp_uninstall_plugin_not_defined(): void {
        $uninstall_file = dirname( __DIR__, 2 ) . '/uninstall.php';
        $cmd            = sprintf( '%s %s', escapeshellarg( PHP_BINARY ), escapeshellarg( $uninstall_file ) );

        $output    = [];
        $exit_code = -1;
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec
        exec( $cmd, $output, $exit_code );

        self::assertSame( 0, $exit_code );
        self::assertEmpty( $output );
    }
}
