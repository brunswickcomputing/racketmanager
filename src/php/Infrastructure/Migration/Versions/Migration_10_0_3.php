<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.3.
 *
 * Add `status` to `racketmanager_club_player` table and set
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_3 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.3';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $this->db->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_club_players ADD `status` VARCHAR(20) NULL AFTER `player_id`" );
        $this->db->query( "UPDATE {$this->wpdb->prefix}racketmanager_club_players SET `status` = 'pending' WHERE `created_date` IS NULL AND `removed_date` IS NULL" );
        $this->db->query( "UPDATE {$this->wpdb->prefix}racketmanager_club_players SET `status` = 'approved' WHERE `created_date` IS NOT NULL AND `removed_date` IS NULL" );
        $this->db->query( "UPDATE {$this->wpdb->prefix}racketmanager_club_players SET `status` = 'removed' WHERE `removed_date` IS NOT NULL" );
    }
}
