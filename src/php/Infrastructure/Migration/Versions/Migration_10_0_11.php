<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.11.
 *
 * Convert invoice table to polymorphic association
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_11 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.11';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $table = $this->wpdb->prefix . 'racketmanager_invoices';

        // 1. Add new columns
        $this->db->query( "ALTER TABLE $table ADD `billable_id` BIGINT(20) UNSIGNED NULL AFTER `charge_id`;" );
        $this->db->query( "ALTER TABLE $table ADD `billable_type` VARCHAR(50) NULL AFTER `billable_id`;" );

        // 2. Migrate existing data
        $this->db->query( "UPDATE $table SET `billable_id` = `club_id`, `billable_type` = 'club' WHERE `club_id` IS NOT NULL AND `club_id` != 0;" );
        $this->db->query( "UPDATE $table SET `billable_id` = `player_id`, `billable_type` = 'player' WHERE `player_id` IS NOT NULL AND `player_id` != 0;" );

        // 3. Add index for performance
        $this->db->query( "CREATE INDEX `billable` ON $table (`billable_id`, `billable_type`);" );

        // 5. Drop old columns
        $this->db->query( "ALTER TABLE $table DROP `club_id`, DROP `player_id`;" );
    }
}
