<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.20.
 *
 * Comprehensive migration of legacy PHP serialized columns to JSON format across all tables.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_20 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.20';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $tables_and_columns = array(
            'racketmanager_competitions' => array( 'settings', 'seasons' ),
            'racketmanager_events'       => array( 'settings', 'seasons' ),
            'racketmanager_leagues'      => array( 'settings', 'seasons' ),
            'racketmanager_tournaments'  => array( 'information' ),
        );

        foreach ( $tables_and_columns as $table_suffix => $columns ) {
            $table = ( 'racketmanager_leagues' === $table_suffix && isset( $this->wpdb->racketmanager ) ) ? $this->wpdb->racketmanager : $this->wpdb->prefix . $table_suffix;
            $this->migrate_table_columns_to_json( $table, $columns );
        }
    }
}
