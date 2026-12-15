<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.19.
 *
 * Add result confirmation timestamp to matches
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_19 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.19';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $table  = $this->wpdb->prefix . 'racketmanager_matches';
        $exists = $this->db->get_var( "SHOW COLUMNS FROM `$table` LIKE 'date_result_confirmed'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
        if ( empty( $exists ) ) {
            $this->db->query( "ALTER TABLE `$table` ADD `date_result_confirmed` DATETIME NULL DEFAULT NULL AFTER `date_result_entered`;" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
        }
    }
}
