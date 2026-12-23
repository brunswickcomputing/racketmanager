<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.12.
 *
 * Drop unused tables
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_12 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.12';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $tables = array( 'racketmanager_team_competition', 'racketmanager_team_events', 'racketmanager_club_player_requests' );
        foreach ( $tables as $table ) {
            $table = $this->wpdb->prefix . $table;
            if ( $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
                $this->db->query( "DROP TABLE `$table`;" );
            }
        }
    }
}
