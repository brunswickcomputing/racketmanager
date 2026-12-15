<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.4.
 *
 * Drop redundant columns
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_4 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.4';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $this->db->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_teams DROP `custom`" );
        $this->db->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_teams DROP `logo`" );
    }
}
