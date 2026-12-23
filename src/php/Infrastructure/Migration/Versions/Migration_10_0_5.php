<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.5.
 *
 * Move the event specific team details (captain/match day/match time) to tables
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_5 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.5';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $table = $this->wpdb->prefix . 'racketmanager_table';
        if ( ! $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
            return;
        }

        $columns = array(
            'captain'    => array(
                'definition' => 'INT NULL AFTER `season`',
                'missing'    => 'tbl.captain IS NULL OR tbl.captain = 0',
            ),
            'match_day'  => array(
                'definition' => 'VARCHAR( 25 ) NULL AFTER `captain`',
                'missing'    => "tbl.match_day IS NULL OR tbl.match_day = ''",
            ),
            'match_time' => array(
                'definition' => 'TIME NULL AFTER `match_day`',
                'missing'    => 'tbl.match_time IS NULL',
            ),
        );

        $this->add_missing_columns( $columns, $this->get_table_columns( $table ) );
        // Migrate captain/match_day/match_time from team_events to table rows if missing.
        $this->backfill_from_team_events( $columns );
    }

    /**
     * Get the column names of a table using a single metadata query.
     *
     * @param string $table full table name.
     *
     * @return string[]
     */
    private function get_table_columns( string $table ): array {
        return $this->db->get_col( "SHOW COLUMNS FROM `$table`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
    }

    /**
     * Add any columns not already present on racketmanager_table in a single ALTER statement.
     *
     * @param array    $columns column specs keyed by column name, each with a 'definition'.
     * @param string[] $existing existing column names.
     */
    private function add_missing_columns( array $columns, array $existing ): void {
        $additions = array();
        foreach ( $columns as $column => $spec ) {
            if ( ! in_array( $column, $existing, true ) ) {
                $additions[] = "ADD `$column` {$spec['definition']}";
            }
        }
        if ( empty( $additions ) ) {
            return;
        }
        $this->db->query( "ALTER TABLE `{$this->wpdb->prefix}racketmanager_table` " . implode( ', ', $additions ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
    }

    /**
     * Copy missing column values from the matching team_events rows in a single UPDATE.
     *
     * @param array $columns column specs keyed by column name, each with a 'missing' condition on tbl.
     */
    private function backfill_from_team_events( array $columns ): void {
        $team_events = $this->wpdb->prefix . 'racketmanager_team_events';
        $source      = $this->get_table_columns( $team_events );
        $columns     = array_filter( $columns, static fn( string $column ) => in_array( $column, $source, true ), ARRAY_FILTER_USE_KEY );
        if ( empty( $columns ) ) {
            return;
        }
        $sets   = array();
        $wheres = array();
        foreach ( $columns as $column => $spec ) {
            $sets[]   = "tbl.`$column` = IF(({$spec['missing']}), tc.`$column`, tbl.`$column`)";
            $wheres[] = "({$spec['missing']})";
        }
        $this->db->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
            "UPDATE `{$this->wpdb->prefix}racketmanager_table` tbl
             JOIN `{$this->wpdb->prefix}racketmanager_leagues` l ON l.id = tbl.league_id
             JOIN `$team_events` tc ON tc.team_id = tbl.team_id AND tc.event_id = l.event_id
             SET " . implode( ', ', $sets ) . '
             WHERE ' . implode( ' OR ', $wheres )
        );
    }
}
