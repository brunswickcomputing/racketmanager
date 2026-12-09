<?php
/**
 * Function to uninstall plugin
 *
 * @package Racketmananger
 */

namespace Racketmanager;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit();
}

racketmanager_uninstall_plugin();

/**
 * Uninstall plugin function
 *
 * @return void
 */
function racketmanager_uninstall_plugin(): void {
    global $wpdb;

    $table_like = $wpdb->esc_like( $wpdb->prefix . 'racketmanager' ) . '%';
    $tables     = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->prepare(
            'SHOW TABLES LIKE %s',
            $table_like
        )
    );
    if ( is_array( $tables ) ) {
        foreach ( $tables as $table ) {
            if ( is_string( $table ) && '' !== $table ) {
                $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->prepare(
                        'DROP TABLE IF EXISTS %i', // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
                        $table
                    )
                );
            }
        }
    }

    delete_option( 'racketmanager' );
    delete_option( 'racketmanager_billing' );

    $page_options_like = $wpdb->esc_like( 'racketmanager_page_' ) . '%' . $wpdb->esc_like( '_id' );
    $page_options      = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->prepare(
            "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s",
            $page_options_like
        )
    );
    if ( is_array( $page_options ) ) {
        foreach ( $page_options as $option_name ) {
            delete_option( $option_name );
        }
    }

    $transient_like         = $wpdb->esc_like( '_transient_racketmanager_' ) . '%';
    $transient_timeout_like = $wpdb->esc_like( '_transient_timeout_racketmanager_' ) . '%';
    $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->prepare(
            "DELETE FROM $wpdb->options WHERE option_name LIKE %s OR option_name LIKE %s",
            $transient_like,
            $transient_timeout_like
        )
    );

    foreach ( racketmanager_uninstall_cron_hooks() as $cron_hook ) {
        wp_unschedule_hook( $cron_hook );
    }

    /*
     * Remove Capabilities
     */
    $role = get_role( 'administrator' );
    if ( null !== $role ) {
        $role->remove_cap( 'racketmanager_settings' );
        $role->remove_cap( 'view_leagues' );
        $role->remove_cap( 'edit_leagues' );
        $role->remove_cap( 'edit_league_settings' );
        $role->remove_cap( 'del_leagues' );
        $role->remove_cap( 'edit_seasons' );
        $role->remove_cap( 'del_seasons' );
        $role->remove_cap( 'edit_teams' );
        $role->remove_cap( 'del_teams' );
        $role->remove_cap( 'edit_matches' );
        $role->remove_cap( 'del_matches' );
        $role->remove_cap( 'update_results' );
        $role->remove_cap( 'export_leagues' );
        $role->remove_cap( 'import_leagues' );
        $role->remove_cap( 'manage_racketmanager' );

        // old rules.
        $role->remove_cap( 'racketmanager' );
        $role->remove_cap( 'racket_manager' ); // temporary rule.
    }

    $role = get_role( 'editor' );
    if ( null !== $role ) {
        $role->remove_cap( 'view_leagues' );
        // old rules.
        $role->remove_cap( 'racketmanager' );
        $role->remove_cap( 'racket_manager' );
    }
}

/**
 * Cron hook names registered by the plugin.
 *
 * @return list<string>
 */
function racketmanager_uninstall_cron_hooks(): array {
    return array(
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
    );
}
