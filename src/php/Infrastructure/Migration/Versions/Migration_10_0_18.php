<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;

/**
 * Upgrade to 10.0.18.
 *
 * Migrate legacy page template slugs in postmeta
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_18 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.18';
    }

    /**
     * Apply the migration.
     *
     * @return void
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $mappings = [
            'templates/template_notitle.php'        => 'templates/page_template/template_notitle.php',
            'templates/template_member_account.php' => 'templates/page_template/template-member-account.php',
            'templates/page_template/template_no_title.php' => 'templates/page_template/template_notitle.php',
            'templates/page_template/template_member_account.php' => 'templates/page_template/template-member-account.php',
        ];
        foreach ( $mappings as $old_slug => $new_slug ) {
            $this->db->query(
                $this->db->prepare(
                    "UPDATE {$this->wpdb->postmeta} SET `meta_value` = %s WHERE `meta_key` = '_wp_page_template' AND `meta_value` = %s",
                    $new_slug,
                    $old_slug
                )
            );
        }
    }
}
