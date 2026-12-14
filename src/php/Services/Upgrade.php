<?php
declare( strict_types=1 );

namespace Racketmanager\Services;

use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;
use Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service;
use Racketmanager\Infrastructure\Wordpress\Page_Installer;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Random\RandomException;
use wpdb;

/**
 * Handles database and content migrations for RacketManager.
 *
 * Coordinates versioned upgrade steps for plugin installations, applying schema
 * changes, migrating stored data, creating required pages, and updating plugin
 * options to the current database version after all pending migrations complete.
 *
 * @package RacketManager
 * @subpackage Services
 */
class Upgrade {
    /**
     * @var mixed|null current db version
     */
    private mixed $installed;
    /**
     * @var array racketmanager options
     */
    private array $options;
    private Club_Service $club_service;
    private wpdb $wpdb;
    private Option_Service $option_service;

    /**
     * Initialise the upgrade handler with plugin and database dependencies.
     *
     * @param Option_Service $option_service Option service.
     * @param Club_Service   $club_service   Club service.
     * @param wpdb           $database       WordPress database instance.
     *
     * @return void
     */
    public function __construct( Option_Service $option_service, Club_Service $club_service, wpdb $database ) {
        $this->wpdb           = $database;
        $this->option_service = $option_service;
        $this->options        = $option_service->get_options();
        $this->installed      = $this->options['dbversion'] ?? null;
        $this->club_service   = $club_service;
    }

    /**
     * Run the upgrade
     *
     * @return void
     * @throws RandomException When migration fails.
     */
    public function run(): void {
        $this->wpdb->show_errors();
        $this->v9_7_0();
        $this->v10_0_0();
        $this->v10_0_1();
        $this->v10_0_2();
        $this->v10_0_3();
        $this->v10_0_4();
        $this->v10_0_5();
        $this->v10_0_6();
        $this->v10_0_7();
        $this->v10_0_8();
        $this->v10_0_9();
        $this->v10_0_10();
        $this->v10_0_11();
        $this->v10_0_12();
        $this->v10_0_13();
        $this->v10_0_14();
        $this->v10_0_15();
        $this->v10_0_16();
        $this->v10_0_17();
        $this->v10_0_18();
        $this->v10_0_19();
        $this->v10_0_20();
        $this->v10_0_21();
        $this->v10_0_22();
        $this->v10_0_23();

        /*
        * Update version and dbversion
        */
        $this->options['dbversion'] = RACKETMANAGER_DBVERSION;
        $this->option_service->update_plugin_options( $this->options );
    }

    /**
     * Upgrade to 9.7.0
     * Create club roles
     * Populate club roles for match secretary from the club table
     * Drop match secretary column
     *
     * @return void
     */
    private function v9_7_0(): void {
        $version = '9.7.0';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $charset_collate = '';
            if ( $this->wpdb->has_cap( 'collation' ) ) {
                if ( ! empty( $this->wpdb->charset ) ) {
                    $charset_collate = 'DEFAULT CHARACTER SET ' . $this->wpdb->charset;
                }
                if ( ! empty( $this->wpdb->collate ) ) {
                    $charset_collate .= ' COLLATE ' . $this->wpdb->collate;
                }
            }
            $this->wpdb->query( "CREATE TABLE {$this->wpdb->prefix}racketmanager_club_roles ( `id` int( 11 ) NOT NULL AUTO_INCREMENT, `club_id` int( 11 ) NOT NULL, `role_id` int( 11 ) NOT NULL, `user_id` int( 11 ) NOT NULL, PRIMARY KEY ( `id` )) $charset_collate;" );
            $clubs = $this->wpdb->get_results( "SELECT `id`, `matchsecretary` FROM {$this->wpdb->prefix}racketmanager_clubs" );
            foreach ( $clubs as $club ) {
                $club_role = $this->club_service->set_club_role( $club->id, 1, $club->matchsecretary );
                if ( $club_role ) {
                    // Translators: %1$s is the club ID, %2$s is the user ID.
                    $msg = sprintf( esc_html__( 'Club %1$s match secretary role set to %2$s', 'racketmanager' ), $club->id, $club_role->user_id );
                } else {
                    // Translators: %s is the club ID.
                    $msg = sprintf( esc_html__( 'Club %s match secretary role not set', 'racketmanager' ), $club->id );
                }
                echo '<p>' . esc_html( $msg ) . '</p>';
            }
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_clubs DROP `matchsecretary`" );
        }
    }

    /**
     * Upgrade to 10.0.0
     * Fake entry to trigger upgrade
     *
     * @return void
     */
    private function v10_0_0(): void {
        $version = '10.0.0';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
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
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_clubs DROP `latitude`" );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_clubs DROP `longitude`" );
        }
    }

    /**
     * Upgrade to 10.0.1
     * Change system `meta_key` to 'racketmanager_type'
     *
     * @return void
     */
    private function v10_0_1(): void {
        $version = '10.0.1';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "UPDATE {$this->wpdb->prefix}usermeta SET `meta_key` = 'racketmanager_type' WHERE `meta_key` = 'leaguemanager_type'" );
        }
    }

    /**
     * Upgrade to 10.0.2
     * Drop redundant columns
     *
     * @return void
     */
    private function v10_0_2(): void {
        $version = '10.0.2';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_player_errors DROP `status`" );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_player_errors DROP `updated_user`" );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_player_errors DROP `updated_date`" );
        }
    }

    /**
     * Upgrade to 10.0.3
     * Add `status` to `racketmanager_club_player` table and set
     *
     * @return void
     */
    private function v10_0_3(): void {
        $version = '10.0.3';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_club_players ADD `status` VARCHAR(20) NULL AFTER `player_id`" );
            $this->wpdb->query( "UPDATE {$this->wpdb->prefix}racketmanager_club_players SET `status` = 'pending' WHERE `created_date` IS NULL AND `removed_date` IS NULL" );
            $this->wpdb->query( "UPDATE {$this->wpdb->prefix}racketmanager_club_players SET `status` = 'approved' WHERE `created_date` IS NOT NULL AND `removed_date` IS NULL" );
            $this->wpdb->query( "UPDATE {$this->wpdb->prefix}racketmanager_club_players SET `status` = 'removed' WHERE `removed_date` IS NOT NULL" );
        }
    }

    /**
     * Upgrade to 10.0.4
     * Drop redundant columns
     *
     * @return void
     */
    private function v10_0_4(): void {
        $version = '10.0.4';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_teams DROP `custom`" );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_teams DROP `logo`" );
        }
    }

    /**
     * Upgrade to 10.0.5
     * Move the event specific team details (captain/match day/match time) to tables
     *
     * @return void
     */
    private function v10_0_5(): void {
        $version = '10.0.5';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_table ADD `captain` INT NULL AFTER `season`" );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_table ADD `match_day` VARCHAR( 25 ) NULL AFTER `captain`" );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_table ADD `match_time` TIME NULL AFTER `match_day`" );
            // Migrate captain/match_day/match_time from team_events to table rows if missing
            // captain.
            $this->wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
                "UPDATE {$this->wpdb->prefix}racketmanager_table tbl
             JOIN {$this->wpdb->prefix}racketmanager_leagues l ON l.id = tbl.league_id
             JOIN {$this->wpdb->prefix}racketmanager_team_events tc ON tc.team_id = tbl.team_id AND tc.event_id = l.event_id
             SET tbl.captain = IF((tbl.captain IS NULL OR tbl.captain = 0), tc.captain, tbl.captain)"
            );
            // match_day.
            $this->wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
                "UPDATE {$this->wpdb->prefix}racketmanager_table tbl
             JOIN {$this->wpdb->prefix}racketmanager_leagues l ON l.id = tbl.league_id
             JOIN {$this->wpdb->prefix}racketmanager_team_events tc ON tc.team_id = tbl.team_id AND tc.event_id = l.event_id
             SET tbl.match_day = IF((tbl.match_day IS NULL OR tbl.match_day = ''), tc.match_day, tbl.match_day)"
            );
            // match_time.
            $this->wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
                "UPDATE {$this->wpdb->prefix}racketmanager_table tbl
             JOIN {$this->wpdb->prefix}racketmanager_leagues l ON l.id = tbl.league_id
             JOIN {$this->wpdb->prefix}racketmanager_team_events tc ON tc.team_id = tbl.team_id AND tc.event_id = l.event_id
             SET tbl.match_time = IF((tbl.match_time IS NULL), tc.match_time, tbl.match_time)"
            );
        }
    }

    /**
     * Upgrade to 10.0.6
     * Rename racketmanager_table to racketmanager_league_teams
     *
     * @return void
     */
    private function v10_0_6(): void {
        $version = '10.0.6';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "RENAME TABLE {$this->wpdb->prefix}racketmanager_table TO {$this->wpdb->prefix}racketmanager_league_teams" );
        }
    }

    /**
     * Upgrade to 10.0.7
     * Make competition season a JSON object, not array
     *
     * @return void
     * @throws RandomException When migration fails.
     */
    private function v10_0_7(): void {
        $version = '10.0.7';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $table_name = $this->wpdb->prefix . 'racketmanager_competitions';
            $this->wpdb->query( "ALTER TABLE `$table_name` CHANGE `seasons` `seasons` JSON NULL DEFAULT NULL" );
            $updated = 0;
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows = $this->wpdb->get_results( "SELECT `id`, `seasons` FROM `$table_name`" );
            if ( empty( $rows ) ) {
                return;
            }
            $migration_service = new Serialized_Data_Migration_Service( $this->wpdb );
            foreach ( $rows as $row ) {
                $raw     = $row->seasons;
                $decoded = null;
                if ( is_string( $raw ) && '' !== $raw ) {
                    // Try JSON first.
                    $json = json_decode( $raw, true );
                    if ( json_last_error() === JSON_ERROR_NONE && is_array( $json ) ) {
                        // Already JSON array; skip.
                        continue;
                    }
                    // Try safe migration of legacy PHP serialized array.
                    $res = $migration_service->migrate_value( $raw );
                    if ( $res['migrated'] && null !== $res['value'] ) {
                        $parsed = json_decode( $res['value'], true );
                        if ( is_array( $parsed ) ) {
                            $decoded = $parsed;
                        }
                    }
                } elseif ( is_array( $raw ) ) {
                    $decoded = $raw;
                }

                if ( is_array( $decoded ) ) {
                    $json_value = wp_json_encode( $decoded );
                    $result     = $this->wpdb->update(
                        $table_name,
                        array( 'seasons' => $json_value ),
                        array( 'id' => (int) $row->id ),
                        array( '%s' ),
                        array( '%d' )
                    );
                    if ( false !== $result ) {
                        $updated += (int) $result;
                    }
                }
                echo '<p>' . esc_html( sprintf( 'Updated %d competition row(s) to JSON seasons.', $updated ) ) . '</p>';
            }
        }
    }

    /**
     * Upgrade to 10.0.8
     * Migrate racketmanager_events.seasons from serialized PHP to JSON strings
     *
     * @throws RandomException When migration fails.
     */
    private function v10_0_8(): void {
        $version = '10.0.8';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $table = $this->wpdb->prefix . 'racketmanager_events';
            $this->wpdb->query( "ALTER TABLE `$table` CHANGE `seasons` `seasons` JSON NULL DEFAULT NULL" );
            // Fetch id and seasons for migration.
            $rows              = $this->wpdb->get_results( "SELECT id, seasons FROM `$table`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
            $migration_service = new Serialized_Data_Migration_Service( $this->wpdb );
            foreach ( $rows as $row ) {
                $raw = $row->seasons;
                if ( is_null( $raw ) || '' === $raw ) {
                    $json         = '[]';
                    $needs_update = true;
                } else {
                    // If already valid JSON array/object, keep as-is.
                    $decoded = json_decode( $raw, true );
                    if ( json_last_error() === JSON_ERROR_NONE && ( is_array( $decoded ) || is_object( $decoded ) ) ) {
                        // normalise to array json.
                        if ( is_object( $decoded ) ) {
                            $decoded = (array) $decoded;
                        }
                        $json = wp_json_encode( $decoded );
                        // Only update if normalised differs.
                        $needs_update = ( $json !== $raw );
                    } else {
                        // Try safe migration of legacy PHP serialized array or object.
                        $res = $migration_service->migrate_value( $raw );
                        if ( $res['migrated'] && null !== $res['value'] ) {
                            $parsed = json_decode( $res['value'], true );
                            if ( is_array( $parsed ) || is_object( $parsed ) ) {
                                $json = wp_json_encode( (array) $parsed );
                            } else {
                                $json = '[]';
                            }
                        } else {
                            // Fallback: treat as string but wrap to a valid JSON array.
                            $json = '[]';
                        }
                        $needs_update = true;
                    }
                }
                if ( $needs_update ) {
                    $this->wpdb->update(
                        $table,
                        array( 'seasons' => $json ),
                        array( 'id' => $row->id ),
                        array( '%s' ),
                        array( '%d' )
                    );
                }
            }
        }
    }

    /**
     * Upgrade to 10.0.9
     * Convert racketmanager_competitions.settings from serialized PHP/array to JSON string
     *
     * @throws RandomException When migration fails.
     */
    private function v10_0_9(): void {
        $version = '10.0.9';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $table = $this->wpdb->prefix . 'racketmanager_competitions';
            // Fetch id and settings for all rows.
            $rows              = $this->wpdb->get_results( "SELECT id, settings FROM $table" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            $migration_service = new Serialized_Data_Migration_Service( $this->wpdb );
            foreach ( $rows as $row ) {
                $id           = (int) $row->id;
                $settings     = $row->settings;
                $needs_update = false;
                $json         = '';
                if ( is_string( $settings ) && '' !== $settings ) {
                    // Check if already valid JSON.
                    $decoded = json_decode( $settings, true );
                    if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) {
                        $json = $settings; // already JSON.
                    } else {
                        // Try safe migration of legacy PHP serialized array.
                        $res = $migration_service->migrate_value( $settings );
                        if ( $res['migrated'] && null !== $res['value'] ) {
                            $parsed = json_decode( $res['value'], true );
                            if ( is_array( $parsed ) ) {
                                $json         = wp_json_encode( $parsed );
                                $needs_update = true;
                            }
                        }
                    }
                } elseif ( is_array( $settings ) ) {
                    $json         = wp_json_encode( $settings );
                    $needs_update = true;
                } else {
                    // Empty or unknown; normalise to an empty object.
                    $json         = '{}';
                    $needs_update = true;
                }
                if ( $needs_update && '' !== $json ) {
                    $this->wpdb->update(
                        $table,
                        array( 'settings' => $json ),
                        array( 'id' => $id ),
                        array( '%s' ),
                        array( '%d' )
                    );
                }
            }
        }
    }

    /**
     * Upgrade to 10.0.10
     * Rename invoiceNumber to invoice_number in racketmanager_invoices
     *
     * @return void
     */
    private function v10_0_10(): void {
        $version = '10.0.10';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_invoices CHANGE `invoiceNumber` `invoice_number` INT NOT NULL;" );
        }
    }

    /**
     * Upgrade to 10.0.11
     * Convert invoice table to polymorphic association
     *
     * @return void
     */
    private function v10_0_11(): void {
        $version = '10.0.11';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $table = $this->wpdb->prefix . 'racketmanager_invoices';

            // 1. Add new columns
            $this->wpdb->query( "ALTER TABLE $table ADD `billable_id` BIGINT(20) UNSIGNED NULL AFTER `charge_id`;" );
            $this->wpdb->query( "ALTER TABLE $table ADD `billable_type` VARCHAR(50) NULL AFTER `billable_id`;" );

            // 2. Migrate existing data
            $this->wpdb->query( "UPDATE $table SET `billable_id` = `club_id`, `billable_type` = 'club' WHERE `club_id` IS NOT NULL AND `club_id` != 0;" );
            $this->wpdb->query( "UPDATE $table SET `billable_id` = `player_id`, `billable_type` = 'player' WHERE `player_id` IS NOT NULL AND `player_id` != 0;" );

            // 3. Add index for performance
            $this->wpdb->query( "CREATE INDEX `billable` ON $table (`billable_id`, `billable_type`);" );

            // 5. Drop old columns
            $this->wpdb->query( "ALTER TABLE $table DROP `club_id`, DROP `player_id`;" );
        }
    }

    /**
     * Upgrade to 10.0.12
     * Drop unused tables
     *
     * @return void
     */
    private function v10_0_12(): void {
        $version = '10.0.12';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "DROP TABLE {$this->wpdb->prefix}racketmanager_team_competition;" );
            $this->wpdb->query( "DROP TABLE {$this->wpdb->prefix}racketmanager_team_events;" );
            $this->wpdb->query( "DROP TABLE {$this->wpdb->prefix}racketmanager_club_player_requests;" );
        }
    }

    /**
     * Upgrade to 10.0.13
     * Change the date column to date_end
     *
     * @return void
     */
    private function v10_0_13(): void {
        $version = '10.0.13';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_tournaments CHANGE `date` `date_end` DATE NULL DEFAULT NULL;" );
        }
    }

    /**
     * Upgrade to 10.0.14
     * Change match_day column to allow null
     *
     * @return void
     */
    private function v10_0_14(): void {
        $version = '10.0.14';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_matches CHANGE `match_day` `match_day` TINYINT NULL DEFAULT NULL;" );
        }
    }

    /**
     * Upgrade to 10.0.15
     * Change winner_id and loser_id column to allow null
     *
     * @return void
     */
    private function v10_0_15(): void {
        $version = '10.0.15';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_matches CHANGE `winner_id` `winner_id` INT NULL DEFAULT NULL, CHANGE `loser_id` `loser_id` INT NULL DEFAULT NULL;" );
        }
    }

    /**
     * Upgrade to 10.0.16
     * Change post_id column to allow null
     *
     * @return void
     */
    private function v10_0_16(): void {
        $version = '10.0.16';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_matches CHANGE `post_id` `post_id` INT NULL DEFAULT NULL;" );
        }
    }

    /**
     * Upgrade to 10.0.17
     * Change columns to allow null
     *
     * @return void
     */
    private function v10_0_17(): void {
        $version = '10.0.17';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $this->wpdb->query( "ALTER TABLE {$this->wpdb->prefix}racketmanager_league_teams CHANGE `group` `group` VARCHAR(30) NULL DEFAULT NULL, CHANGE `rank` `rank` INT NULL DEFAULT '0', CHANGE `status` `status` VARCHAR(50) NULL;" );
        }
    }

    /**
     * Upgrade to 10.0.18
     * Migrate legacy page template slugs in postmeta
     *
     * @return void
     */
    private function v10_0_18(): void {
        $version = '10.0.18';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $mappings = [
                'templates/template_notitle.php'        => 'templates/page_template/template_notitle.php',
                'templates/template_member_account.php' => 'templates/page_template/template-member-account.php',
                'templates/page_template/template_no_title.php' => 'templates/page_template/template_notitle.php',
                'templates/page_template/template_member_account.php' => 'templates/page_template/template-member-account.php',
            ];
            foreach ( $mappings as $old_slug => $new_slug ) {
                $this->wpdb->query(
                    $this->wpdb->prepare(
                        "UPDATE {$this->wpdb->postmeta} SET `meta_value` = %s WHERE `meta_key` = '_wp_page_template' AND `meta_value` = %s",
                        $new_slug,
                        $old_slug
                    )
                );
            }
        }
    }

    /**
     * Upgrade to 10.0.19
     * Add result confirmation timestamp to matches
     *
     * @return void
     */
    private function v10_0_19(): void {
        $version = '10.0.19';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $table  = $this->wpdb->prefix . 'racketmanager_matches';
            $exists = $this->wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE 'date_result_confirmed'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
            if ( empty( $exists ) ) {
                $this->wpdb->query( "ALTER TABLE `$table` ADD `date_result_confirmed` DATETIME NULL DEFAULT NULL AFTER `date_result_entered`;" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
            }
        }
    }

    /**
     * Upgrade to 10.0.20
     * Comprehensive migration of legacy PHP serialized columns to JSON format across all tables.
     *
     * @return void
     * @throws RandomException When migration fails.
     */
    private function v10_0_20(): void {
        $version = '10.0.20';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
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

    /**
     * Upgrade to 10.0.21
     * Migrate orderofplay column in racketmanager_tournaments from serialized PHP to JSON format.
     *
     * @return void
     * @throws RandomException When migration fails.
     */
    private function v10_0_21(): void {
        $version = '10.0.21';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $table = $this->wpdb->prefix . 'racketmanager_tournaments';
            $this->migrate_table_columns_to_json( $table, array( 'orderofplay' ) );
        }
    }

    /**
     * Upgrade to 10.0.22: clear legacy serialized entity cache entries.
     *
     * @return void
     */
    private function v10_0_22(): void {
        $version = '10.0.22';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            if ( wp_cache_supports( 'flush_group' ) ) {
                foreach ( array( 'tournaments', 'clubs', 'players', 'competitions', 'leagues' ) as $group ) {
                    wp_cache_flush_group( $group );
                }
            } else {
                wp_cache_flush();
            }
        }
    }

    /**
     * Upgrade to 10.0.23: migrate all remaining serialized columns across custom tables to strict JSON.
     *
     * @return void
     * @throws Plugin_Exception | RandomException When database migration encounters errors.
     */
    private function v10_0_23(): void {
        $version = '10.0.23';
        if ( version_compare( $this->installed, $version, '<' ) ) {
            $this->show_upgrade_step( $version );
            $migration_service = new Serialized_Data_Migration_Service( $this->wpdb );
            $summary           = $migration_service->migrate_all( 500, false );

            if ( ! empty( $summary->errors ) ) {
                $error_count  = count( $summary->errors );
                $sample_count = min( 3, $error_count );
                $sample_msgs  = array_slice( $summary->errors, 0, $sample_count );
                $sample_text  = implode( '; ', $sample_msgs );

                throw new Plugin_Exception(
                    sprintf(
                        'Migration to JSON encountered %d error(s) (sample: %s). Please inspect and repair using "wp racketmanager migrate-serialized-data".',
                        esc_html( $error_count ),
                        esc_html( $sample_text )
                    )
                );
            }
        }
    }

    /**
     * Migrate specified columns in a database table from serialized PHP to JSON strings.
     *
     * @param string   $table Table name.
     * @param string[] $columns Columns to migrate.
     *
     * @return void
     * @throws Plugin_Exception|RandomException When migration fails.
     */
    private function migrate_table_columns_to_json( string $table, array $columns ): void {
        $table_exists = $this->wpdb->get_var( $this->wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        if ( ! $table_exists ) {
            return;
        }

        $valid_columns = array();
        foreach ( $columns as $column ) {
            $column_exists = $this->wpdb->get_var( "SHOW COLUMNS FROM `$table` LIKE '$column'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            if ( ! empty( $column_exists ) ) {
                $valid_columns[] = $column;
            }
        }

        if ( empty( $valid_columns ) ) {
            return;
        }

        $column_select = implode( ', ', array_map( static fn( string $col ) => "`$col`", $valid_columns ) );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
        $rows = $this->wpdb->get_results( "SELECT `id`, $column_select FROM `$table`" );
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
                $this->wpdb->update(
                    $table,
                    $update_data,
                    array( 'id' => $row->id )
                );
            }
        }
    }

    /**
     * Displays a message indicating that the specified upgrade version is starting.
     *
     * @param string $version Version number being upgraded.
     *
     * @return void
     */
    private function show_upgrade_step( string $version ): void {
        // Translators: %s is the version number being upgraded.
        echo '<p>' . sprintf( esc_html__( 'starting %s upgrade', 'racketmanager' ), esc_attr( $version ) ) . '</p>';
    }
}
