<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;
use Racketmanager\Infrastructure\Migration\Checked_Database;
use Closure;

/**
 * Upgrade to 10.0.25.
 *
 * Create club roles
 * Populate club roles for match secretary from the club table
 * Drop match secretary column
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_25 extends Abstract_Database_Migration {
    /**
     * @param Checked_Database $db           Checked database access.
     * @param Closure          $club_service_factory Returns the club service when the step runs.
     */
    public function __construct( Checked_Database $db, private readonly Closure $club_service_factory ) {
        parent::__construct( $db );
    }

    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.25';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $table = $this->wpdb->prefix . 'racketmanager_club_roles';
        if ( $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
            return;
        }
        $charset_collate = '';
        if ( $this->wpdb->has_cap( 'collation' ) ) {
            if ( ! empty( $this->wpdb->charset ) ) {
                $charset_collate = 'DEFAULT CHARACTER SET ' . $this->wpdb->charset;
            }
            if ( ! empty( $this->wpdb->collate ) ) {
                $charset_collate .= ' COLLATE ' . $this->wpdb->collate;
            }
        }
        $this->db->query( "CREATE TABLE {$this->wpdb->prefix}racketmanager_club_roles ( `id` int( 11 ) NOT NULL AUTO_INCREMENT, `club_id` int( 11 ) NOT NULL, `role_id` int( 11 ) NOT NULL, `user_id` int( 11 ) NOT NULL, PRIMARY KEY ( `id` )) $charset_collate;" );
        $clubs = $this->db->get_results( "SELECT `id`, `matchsecretary` FROM {$this->wpdb->prefix}racketmanager_clubs" );
        foreach ( $clubs as $club ) {
            // Rows hold strings and the secretary may be NULL: cast ids, and treat no secretary as role not set.
            $club_role = null === $club->matchsecretary ? false : ( $this->club_service_factory )()->set_club_role( (int) $club->id, 1, (int) $club->matchsecretary );
            if ( $club_role ) {
                // Translators: %1$s is the club ID, %2$s is the user ID.
                $msg = sprintf( __( 'Club %1$s match secretary role set to %2$s', 'racketmanager' ), $club->id, $club_role->user_id );
            } else {
                // Translators: %s is the club ID.
                $msg = sprintf( __( 'Club %s match secretary role not set', 'racketmanager' ), $club->id );
            }
            $this->log( $msg );
        }
        $this->db->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_clubs DROP `matchsecretary`" );
    }
}
