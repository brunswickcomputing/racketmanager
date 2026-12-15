<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;
use Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service;

/**
 * Upgrade to 10.0.7.
 *
 * Make competition season a JSON object, not array
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_7 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.7';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $table_name = $this->wpdb->prefix . 'racketmanager_competitions';
        $this->db->query( "ALTER TABLE `$table_name` CHANGE `seasons` `seasons` JSON NULL DEFAULT NULL" );
        $updated = 0;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = $this->db->get_results( "SELECT `id`, `seasons` FROM `$table_name`" );
        if ( empty( $rows ) ) {
            return;
        }
        $migration_service = new Serialized_Data_Migration_Service( $this->wpdb );
        foreach ( $rows as $row ) {
            $raw     = $row->seasons;
            $decoded = null;
            if ( is_string( $raw ) && '' !== $raw ) {
                // Try JSON first.
                $json = json_decode( $raw, true );
                if ( json_last_error() === JSON_ERROR_NONE && is_array( $json ) ) {
                    // Already JSON array; skip.
                    continue;
                }
                // Try safe migration of legacy PHP serialized array.
                $res = $migration_service->migrate_value( $raw );
                if ( $res['migrated'] && null !== $res['value'] ) {
                    $parsed = json_decode( $res['value'], true );
                    if ( is_array( $parsed ) ) {
                        $decoded = $parsed;
                    }
                }
            } elseif ( is_array( $raw ) ) {
                $decoded = $raw;
            }

            if ( is_array( $decoded ) ) {
                $json_value = wp_json_encode( $decoded );
                $result     = $this->db->update(
                    $table_name,
                    array( 'seasons' => $json_value ),
                    array( 'id' => (int) $row->id ),
                    array( '%s' ),
                    array( '%d' )
                );
                if ( false !== $result ) {
                    $updated += (int) $result;
                }
            }
            $this->log( sprintf( 'Updated %d competition row(s) to JSON seasons.', $updated ) );
        }
    }
}
