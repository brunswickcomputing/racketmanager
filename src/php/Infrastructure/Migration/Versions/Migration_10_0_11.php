<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;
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
    private const TABLE       = 'racketmanager_invoices';
    private const TYPE_CLUB   = 'club';
    private const TYPE_PLAYER = 'player';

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
        $table = $this->wpdb->prefix . self::TABLE;
        if ( ! $this->table_exists( $table ) ) {
            return;
        }

        $this->add_billable_columns( $table );
        $this->migrate_billable_data( $table );
        $this->add_billable_index( $table );
        $this->assert_fully_migrated( $table );
        $this->drop_legacy_columns( $table );
    }

    /**
     * Whether the table exists.
     *
     * @param string $table Table name.
     *
     * @return bool
     */
    private function table_exists( string $table ): bool {
        return null !== $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $table ) );
    }

    /**
     * Whether a column exists on the table.
     *
     * @param string $table  Table name.
     * @param string $column Column name.
     *
     * @return bool
     */
    private function column_exists( string $table, string $column ): bool {
        return array() !== $this->db->get_results( $this->db->prepare( "SHOW COLUMNS FROM $table LIKE %s", $column ) );
    }

    /**
     * Whether an index exists on the table.
     *
     * @param string $table Table name.
     * @param string $index Index name.
     *
     * @return bool
     */
    private function index_exists( string $table, string $index ): bool {
        return array() !== $this->db->get_results( $this->db->prepare( "SHOW INDEX FROM $table WHERE Key_name = %s", $index ) );
    }

    /**
     * Add the polymorphic columns if missing.
     *
     * @param string $table Table name.
     *
     * @return void
     */
    private function add_billable_columns( string $table ): void {
        if ( ! $this->column_exists( $table, 'billable_id' ) ) {
            $this->db->query( "ALTER TABLE $table ADD `billable_id` BIGINT(20) UNSIGNED NULL AFTER `charge_id`;" );
        }
        if ( ! $this->column_exists( $table, 'billable_type' ) ) {
            $this->db->query( "ALTER TABLE $table ADD `billable_type` VARCHAR(50) NULL AFTER `billable_id`;" );
        }
    }

    /**
     * Add the polymorphic index if missing.
     *
     * @param string $table Table name.
     *
     * @return void
     */
    private function add_billable_index( string $table ): void {
        if ( ! $this->index_exists( $table, 'billable' ) ) {
            $this->db->query( "CREATE INDEX `billable` ON $table (`billable_id`, `billable_type`);" );
        }
    }

    /**
     * Copy legacy owner columns into the polymorphic columns (player takes precedence).
     *
     * @param string $table Table name.
     *
     * @return void
     */
    private function migrate_billable_data( string $table ): void {
        $this->copy_to_billable( $table, 'player_id', self::TYPE_PLAYER );
        $this->copy_to_billable( $table, 'club_id', self::TYPE_CLUB );
    }

    /**
     * Copy one legacy column into rows not yet migrated.
     *
     * @param string $table         Table name.
     * @param string $source_column Legacy column (fixed value from this class).
     * @param string $type          Billable type.
     *
     * @return void
     */
    private function copy_to_billable( string $table, string $source_column, string $type ): void {
        if ( ! $this->column_exists( $table, $source_column ) ) {
            return;
        }
        $this->db->query(
            $this->db->prepare(
                "UPDATE $table SET `billable_id` = `$source_column`, `billable_type` = %s WHERE `billable_id` IS NULL AND `$source_column` IS NOT NULL AND `$source_column` != 0;",
                $type
            )
        );
    }

    /**
     * Ensure no legacy data would be lost by dropping the old columns.
     *
     * @param string $table Table name.
     *
     * @return void
     * @throws Plugin_Exception When rows remain unmigrated.
     */
    private function assert_fully_migrated( string $table ): void {
        foreach ( array( 'club_id', 'player_id' ) as $column ) {
            if ( ! $this->column_exists( $table, $column ) ) {
                continue;
            }
            $remaining = (int) $this->db->get_var( "SELECT COUNT(*) FROM $table WHERE `billable_id` IS NULL AND `$column` IS NOT NULL AND `$column` != 0;" );
            if ( $remaining > 0 ) {
                throw new Plugin_Exception( sprintf( '%d invoice rows not migrated from %s; legacy columns kept.', $remaining, $column ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
        }
    }

    /**
     * Drop the legacy owner columns that still exist.
     *
     * @param string $table Table name.
     *
     * @return void
     */
    private function drop_legacy_columns( string $table ): void {
        foreach ( array( 'club_id', 'player_id' ) as $column ) {
            if ( $this->column_exists( $table, $column ) ) {
                $this->db->query( "ALTER TABLE $table DROP `$column`;" );
            }
        }
    }
}
