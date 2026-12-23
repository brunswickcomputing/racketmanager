<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;
use Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service;

/**
 * Upgrade to 10.0.8.
 *
 * Migrate racketmanager_events.seasons from serialized PHP to JSON strings
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_8 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.8';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $table = $this->wpdb->prefix . 'racketmanager_events';
        // Fetch id and seasons for migration.
        $rows              = $this->db->get_results( "SELECT id, seasons FROM `$table`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
        $migration_service = new Serialized_Data_Migration_Service( $this->wpdb );
        foreach ( $rows as $row ) {
            $raw = $row->seasons;
            if ( is_null( $raw ) || '' === $raw ) {
                $json         = '[]';
                $needs_update = true;
            } else {
                // If already valid JSON array/object, keep as-is.
                $decoded = json_decode( $raw, true );
                if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
                    // normalise to array json.
                    $json = wp_json_encode( $decoded );
                    // Only update if normalised differs.
                    $needs_update = ( $json !== $raw );
                } else {
                    // Try safe migration of legacy PHP serialized array or object.
                    $res = $migration_service->migrate_value( $raw );
                    if ( $res['migrated'] && null !== $res['value'] ) {
                        $parsed = json_decode( $res['value'], true );
                        if ( is_array( $parsed ) ) {
                            $json = wp_json_encode( (array) $parsed );
                        } else {
                            $json = '[]';
                        }
                    } else {
                        // Fallback: treat as string but wrap to a valid JSON array.
                        $json = '[]';
                    }
                    $needs_update = true;
                }
            }
            if ( $needs_update ) {
                $this->db->update(
                    $table,
                    array( 'seasons' => $json ),
                    array( 'id' => $row->id ),
                    array( '%s' ),
                    array( '%d' )
                );
            }
        }
        $this->db->query( "ALTER TABLE `$table` CHANGE `seasons` `seasons` JSON NULL DEFAULT NULL" );
    }
}
