<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;
use Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service;

/**
 * Upgrade to 10.0.9.
 *
 * Convert racketmanager_competitions.settings from serialized PHP/array to JSON string
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_9 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.9';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $table = $this->wpdb->prefix . 'racketmanager_competitions';
        // Fetch id and settings for all rows.
        $rows              = $this->db->get_results( "SELECT id, settings FROM $table" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $migration_service = new Serialized_Data_Migration_Service( $this->wpdb );
        foreach ( $rows as $row ) {
            $id           = (int) $row->id;
            $settings     = $row->settings;
            $needs_update = false;
            $json         = '';
            if ( is_string( $settings ) && '' !== $settings ) {
                // Check if already valid JSON.
                $decoded = json_decode( $settings, true );
                if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
                    $json = $settings; // already JSON.
                } else {
                    // Try safe migration of legacy PHP serialized array.
                    $res = $migration_service->migrate_value( $settings );
                    if ( $res['migrated'] && null !== $res['value'] ) {
                        $parsed = json_decode( $res['value'], true );
                        if ( is_array( $parsed ) ) {
                            $json         = wp_json_encode( $parsed );
                            $needs_update = true;
                        }
                    }
                }
            } elseif ( is_array( $settings ) ) {
                $json         = wp_json_encode( $settings );
                $needs_update = true;
            } else {
                // Empty or unknown; normalise to an empty object.
                $json         = '{}';
                $needs_update = true;
            }
            if ( $needs_update && '' !== $json ) {
                $this->db->update(
                    $table,
                    array( 'settings' => $json ),
                    array( 'id' => $id ),
                    array( '%s' ),
                    array( '%d' )
                );
            }
        }
    }
}
