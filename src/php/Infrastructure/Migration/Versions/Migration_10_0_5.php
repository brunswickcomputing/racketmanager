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
        $this->db->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_table ADD `captain` INT NULL AFTER `season`" );
        $this->db->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_table ADD `match_day` VARCHAR( 25 ) NULL AFTER `captain`" );
        $this->db->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_table ADD `match_time` TIME NULL AFTER `match_day`" );
        // Migrate captain/match_day/match_time from team_events to table rows if missing
        // captain.
        $this->db->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
            "UPDATE {$this->wpdb->prefix}racketmanager_table tbl
         JOIN {$this->wpdb->prefix}racketmanager_leagues l ON l.id = tbl.league_id
         JOIN {$this->wpdb->prefix}racketmanager_team_events tc ON tc.team_id = tbl.team_id AND tc.event_id = l.event_id
         SET tbl.captain = IF((tbl.captain IS NULL OR tbl.captain = 0), tc.captain, tbl.captain)"
        );
        // match_day.
        $this->db->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
            "UPDATE {$this->wpdb->prefix}racketmanager_table tbl
         JOIN {$this->wpdb->prefix}racketmanager_leagues l ON l.id = tbl.league_id
         JOIN {$this->wpdb->prefix}racketmanager_team_events tc ON tc.team_id = tbl.team_id AND tc.event_id = l.event_id
         SET tbl.match_day = IF((tbl.match_day IS NULL OR tbl.match_day = ''), tc.match_day, tbl.match_day)"
        );
        // match_time.
        $this->db->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
            "UPDATE {$this->wpdb->prefix}racketmanager_table tbl
         JOIN {$this->wpdb->prefix}racketmanager_leagues l ON l.id = tbl.league_id
         JOIN {$this->wpdb->prefix}racketmanager_team_events tc ON tc.team_id = tbl.team_id AND tc.event_id = l.event_id
         SET tbl.match_time = IF((tbl.match_time IS NULL), tc.match_time, tbl.match_time)"
        );
    }
}
