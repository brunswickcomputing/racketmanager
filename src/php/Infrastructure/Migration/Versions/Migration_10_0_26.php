<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.26.
 *
 * Make league team group, rank and status nullable on installs created with the old DDL
 * (fresh installs skip Migration_10_0_17). Safe to repeat.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_26 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.26';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $this->db->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_league_teams CHANGE `group` `group` VARCHAR(30) NULL DEFAULT NULL, CHANGE `rank` `rank` INT NULL DEFAULT '0', CHANGE `status` `status` VARCHAR(50) NULL;" );
    }
}
