<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.22.
 *
 * Clear legacy serialized entity cache entries.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_22 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.22';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        if ( wp_cache_supports( 'flush_group' ) ) {
            foreach ( array( 'tournaments', 'clubs', 'players', 'competitions', 'leagues' ) as $group ) {
                wp_cache_flush_group( $group );
            }
        } else {
            wp_cache_flush();
        }
    }
}
