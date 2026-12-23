<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;
use Racketmanager\Infrastructure\Wordpress\Page_Installer;

/**
 * Upgrade to 10.0.0.
 *
 * Fake entry to trigger upgrade
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_0 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.0';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        // Define the parent page details.
        $parent_page_slug    = 'clubs/club';
        $parent_page_content = '[club]';

        // Check if the parent page already exists to prevent duplicates.
        $parent_page = get_page_by_path( $parent_page_slug );

        if ( empty( $parent_page ) ) {
            // Create the parent page.
            $parent_args = array(
                'title'   => __( 'Club', 'racketmanager' ),
                'content' => $parent_page_content,
                'status'  => 'publish',
                'type'    => 'page',
                'name'    => $parent_page_slug,
            );

            // Insert the parent page into the database and get its ID.
            $parent_page_id = Page_Installer::add_page( $parent_page_slug, $parent_args );
        } else {
            // Get the existing parent page ID.
            $parent_page_id = $parent_page->ID;
        }

        // Define and create a child page if the parent page exists.
        if ( $parent_page_id ) {
            $child_page_slug = 'roles';

            // Check if the child page already exists.
            $child_page = get_page_by_path( $parent_page_slug . '/' . $child_page_slug );

            if ( empty( $child_page ) ) {
                // Create the child page and set its parent.
                $child_args = array(
                    'title'   => __( 'Roles', 'racketmanager' ),
                    'content' => '[club-roles]',
                    'status'  => 'publish',
                    'type'    => 'page',
                    'name'    => $child_page_slug,
                    'parent'  => $parent_page_id, // Set the parent ID here.
                );

                // Insert the child page.
                Page_Installer::add_page( $child_page_slug, $child_args );
            }
        }
        $table   = $this->wpdb->prefix . 'racketmanager_clubs';
        $columns = array( 'latitude', 'longitude' );
        if ( ! $this->db->get_var( $this->db->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
            return;
        }
        foreach ( $columns as $column ) {
            if ( $this->db->get_var( "SHOW COLUMNS FROM `$table` LIKE '$column'" ) ) {
                $this->db->query( "ALTER TABLE `$table` DROP `$column`" );
            }
        }
    }
}
