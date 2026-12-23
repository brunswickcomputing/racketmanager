<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.6.
 *
 * Rename racketmanager_table to racketmanager_league_teams
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_6 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.6';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $old_table = $this->wpdb->prefix . 'racketmanager_table';
        $new_table = $this->wpdb->prefix . 'racketmanager_league_teams';
        if ( ! $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $old_table ) ) ) {
            return;
        }
        if ( $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $new_table ) ) ) {
            return;
        }
        $this->db->query( "RENAME TABLE `$old_table` TO `$new_table`" );
    }
}
