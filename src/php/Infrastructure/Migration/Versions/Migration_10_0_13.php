<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.13.
 *
 * Change the date column to date_end
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_13 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.13';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $table = $this->wpdb->prefix . 'racketmanager_tournaments';
        if ( ! $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
            return;
        }
        $exists = $this->db->get_var( "SHOW COLUMNS FROM `$table` LIKE 'date_end'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
        if ( empty( $exists ) ) {
            $this->db->query( "ALTER TABLE `$table` CHANGE `date` `date_end` DATE NULL DEFAULT NULL;" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
        }
    }
}
