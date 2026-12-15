<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration;

use Random\RandomException;
use wpdb;

/**
 * Base class for migrations that work on the database through Checked_Database.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
abstract class Abstract_Database_Migration extends Abstract_Migration {
    /**
     * Raw connection, for properties (prefix, charset) and collaborators only; run queries through $db.
     *
     * @var wpdb
     */
    protected wpdb $wpdb;

    /**
     * @param Checked_Database $db Checked database access.
     */
    public function __construct( protected Checked_Database $db ) {
        $this->wpdb = $db->connection();
    }

    /**
     * Record that the upgrade to a version is starting.
     *
     * @param string $version Version number being upgraded.
     *
     * @return void
     */
    final protected function show_upgrade_step( string $version ): void {
        // Translators: %s is the version number being upgraded.
        $this->log( sprintf( __( 'starting %s upgrade', 'racketmanager' ), $version ) );
    }

    /**
     * Migrate specified columns in a database table from serialized PHP to JSON strings.
     *
     * @param string   $table Table name.
     * @param string[] $columns Columns to migrate.
     *
     * @return void
     * @throws RandomException If an error occurs during the migration.
     */
    final protected function migrate_table_columns_to_json( string $table, array $columns ): void {
        $table_exists = $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( ! $table_exists ) {
            return;
        }

        $valid_columns = array();
        foreach ( $columns as $column ) {
            $column_exists = $this->db->get_var( "SHOW COLUMNS FROM `$table` LIKE '$column'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            if ( ! empty( $column_exists ) ) {
                $valid_columns[] = $column;
            }
        }

        if ( empty( $valid_columns ) ) {
            return;
        }

        $column_select = implode( ', ', array_map( static fn( string $col ) => "`$col`", $valid_columns ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
        $rows = $this->db->get_results( "SELECT `id`, $column_select FROM `$table`" );
        if ( empty( $rows ) ) {
            return;
        }

        $migration_service = new Serialized_Data_Migration_Service( $this->wpdb );

        foreach ( $rows as $row ) {
            $update_data = array();
            foreach ( $valid_columns as $column ) {
                $raw = $row->$column;
                $res = $migration_service->migrate_value( $raw );
                if ( $res['migrated'] && null !== $res['value'] ) {
                    $update_data[ $column ] = $res['value'];
                }
            }

            if ( ! empty( $update_data ) ) {
                $this->db->update(
                    $table,
                    $update_data,
                    array( 'id' => $row->id )
                );
            }
        }
    }
}
