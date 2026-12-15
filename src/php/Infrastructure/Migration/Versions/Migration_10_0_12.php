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
        $this->db->query( "DROP TABLE {$this->wpdb->prefix}racketmanager_team_competition;" );
        $this->db->query( "DROP TABLE {$this->wpdb->prefix}racketmanager_team_events;" );
        $this->db->query( "DROP TABLE {$this->wpdb->prefix}racketmanager_club_player_requests;" );
    }
}
