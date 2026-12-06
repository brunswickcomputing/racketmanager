<?php
declare( strict_types=1 );
/**
 * Tournament_Entry_Repository class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Repositories
 */

namespace Racketmanager\Repositories;

use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Domain\Tournament\Tournament_Entry_Factory;
use Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface;
use Racketmanager\Repositories\Concerns\Dispatches_Recorded_Events;
use Racketmanager\Repositories\Support\Query_Builder;
use wpdb;

/**
 * Class to implement the Tournament Entry repository
 */
class Tournament_Entry_Repository implements Tournament_Entry_Repository_Interface {
    use Dispatches_Recorded_Events;

    private wpdb $wpdb;
    private string $table_name;

    /**
     * Initialises the tournament entries database handler.
     *
     * @param Domain_Event_Dispatcher_Interface|null $dispatcher Optional domain event dispatcher.
     * @return void
     */
    public function __construct( ?Domain_Event_Dispatcher_Interface $dispatcher = null ) {
        global $wpdb;
        $this->wpdb       = $wpdb;
        $this->table_name = $this->wpdb->prefix . 'racketmanager_tournament_entries';
        $this->dispatcher = $dispatcher;
    }

    /**
     * Finds a tournament entry by its ID.
     *
     * @param int|string|null $id Tournament entry ID.
     *
     * @return Tournament_Entry|null Tournament entry instance if found, otherwise null.
     */
    public function find_by_id( int|string|null $id ): ?Tournament_Entry {
        if ( ! $id ) {
            return null;
        }
        $tournament_entry = wp_cache_get( $id, 'tournament_entries' );

        if ( ! $tournament_entry ) {
            $tournament_entry = $this->wpdb->get_row(
                $this->wpdb->prepare(
                    "SELECT * FROM `$this->table_name` WHERE `id` = %d LIMIT 1",
                    $id
                )
            );

            if ( ! $tournament_entry ) {
                return null;
            }

            $tournament_entry = Tournament_Entry_Factory::from_object( $tournament_entry );

            wp_cache_set( $id, $tournament_entry, 'tournament_entries' );
        }

        return $tournament_entry;
    }

    /**
     * Finds a tournament entry by tournament and player identifiers.
     *
     * @param int $tournament_id Tournament identifier.
     * @param int $player_id Player identifier.
     *
     * @return Tournament_Entry|null Tournament entry if found, otherwise null.
     */
    public function find_by_tournament_and_player( int $tournament_id, int $player_id ): ?Tournament_Entry {
        $tournament_entry_key = $tournament_id . '_' . $player_id;
        $tournament_entry     = wp_cache_get( $tournament_entry_key, 'tournament_entries' );

        if ( ! $tournament_entry ) {
            $tournament_entry = $this->wpdb->get_row(
                $this->wpdb->prepare(
                    "SELECT * FROM `$this->table_name` WHERE `tournament_id` = %d AND `player_id` = %d LIMIT 1",
                    $tournament_id,
                    $player_id
                )
            );

            if ( ! $tournament_entry ) {
                return null;
            }

            $tournament_entry = Tournament_Entry_Factory::from_object( $tournament_entry );

            wp_cache_set( $tournament_entry_key, $tournament_entry, 'tournament_entries' );
        }

        return $tournament_entry;
    }

    /**
     * Saves a tournament entry entity to the database.
     *
     * Creates a new record when the entity has no ID, or updates the existing
     * record when an ID is present. The entity cache is updated after a successful
     * insert or before an update.
     *
     * @param object $entity Tournament entry entity to save.
     *
     * @return int|bool Inserted record ID on creation, number of affected rows on update, or false on failure.
     */
    public function save( object $entity ): int|bool {
        /** @var Tournament_Entry $entity */
        $fee_value = $entity->get_fee_money()?->get_amount_string();

        $data        = array(
            'tournament_id' => $entity->get_tournament_id(),
            'player_id'     => $entity->get_player_id(),
            'status'        => $entity->get_status(),
            'fee'           => $fee_value,
            'club_id'       => $entity->get_club_id(),
        );
        $data_format = array(
            '%d',
            '%d',
            '%d',
            null !== $fee_value ? '%s' : '%d',
            '%d',
        );
        if ( empty( $entity->get_id() ) ) {
            $result = $this->wpdb->insert(
                $this->table_name,
                $data,
                $data_format,
            );
            if ( false === $result ) {
                return false;
            }
            $insert_id = $this->wpdb->insert_id;
            $entity->set_id( $insert_id );
            wp_cache_set( $insert_id, $entity, 'tournament_entries' );

            $this->dispatch_events( $entity );

            return $insert_id;
        } else {
            wp_cache_set( $entity->get_id(), $entity, 'tournament_entries' );

            $result = $this->wpdb->update(
                $this->table_name,
                $data, // Data to update.
                array(
                    'id' => $entity->get_id(),
                ), // Where clause.
                $data_format,
                array(
                    '%d',
                ) // Where format.
            );

            if ( false !== $result ) {
                $this->dispatch_events( $entity );
            }

            return $result;
        }
    }

    /**
     * Deletes a record from the database by its identifier.
     *
     * @param int $id Record identifier to delete.
     *
     * @return bool True if a record was deleted, false otherwise.
     */
    public function delete( int $id ): bool {
        return (bool) $this->wpdb->delete( $this->table_name, array( 'id' => $id ), array( '%d' ) );
    }

    /**
     * Finds tournament entries for a tournament, optionally filtered by entry or payment status.
     *
     * @param int         $tournament_id Tournament identifier.
     * @param string|null $status Optional status filter. Accepts active, pending, unpaid, refund, confirmed, or withdrawn.
     *
     * @return array List of matching tournament entry records.
     */
    public function find_by_tournament( int $tournament_id, ?string $status = null ): array {
        $players_table            = $this->wpdb->prefix . 'users';
        $clubs_table              = $this->wpdb->prefix . 'racketmanager_clubs';
        $tournament_entries_table = $this->wpdb->prefix . 'racketmanager_tournament_entries';
        $usermeta_table           = $this->wpdb->prefix . 'usermeta';
        $invoice_table            = $this->wpdb->prefix . 'racketmanager_invoices';
        $charge_table             = $this->wpdb->prefix . 'racketmanager_charges';
        $tournament_table         = $this->wpdb->prefix . 'racketmanager_tournaments';
        $search_terms             = array();

        $invoice_status_subquery = $this->wpdb->prepare(
            "SELECT CASE
                WHEN COUNT(i.`id`) = 0 THEN NULL
                WHEN SUM(IF(i.`status` <> 'paid', 1, 0)) = 0 THEN 'paid'
                ELSE 'unpaid'
             END
             FROM `$invoice_table` i
             JOIN `$charge_table` c ON i.charge_id = c.id
             JOIN `$tournament_table` t ON t.competition_id = c.competition_id AND t.season = c.season
             WHERE t.`id` = %d AND i.`billable_id` = te.`player_id`
               AND i.`billable_type` = 'player'",
            $tournament_id
        );

        $invoice_amount_subquery = $this->wpdb->prepare(
            "SELECT SUM(IF(i.`status` <> 'paid', i.`amount`, 0))
             FROM `$invoice_table` i
             JOIN `$charge_table` c ON i.charge_id = c.id
             JOIN `$tournament_table` t ON t.competition_id = c.competition_id AND t.season = c.season
             WHERE t.`id` = %d AND i.`billable_id` = te.`player_id`
               AND i.`billable_type` = 'player'",
            $tournament_id
        );

        if ( $status ) {
            if ( 'active' === $status ) {
                $search_terms[] = 'te.`status` != 3';
            } elseif ( 'pending' === $status ) {
                $search_terms[] = 'te.`status` = 0';
            } elseif ( 'unpaid' === $status ) {
                $search_terms[] = 'te.`status` = 2';
                $search_terms[] = "($invoice_amount_subquery) > 0";
            } elseif ( 'refund' === $status ) {
                $search_terms[] = 'te.`status` IN (2, 3)';
                $search_terms[] = "($invoice_amount_subquery) < 0";
            } elseif ( 'confirmed' === $status ) {
                $search_terms[] = 'te.`status` = 2';
                $search_terms[] = "COALESCE(($invoice_amount_subquery), 0) = 0";
            } elseif ( 'withdrawn' === $status ) {
                $search_terms[] = 'te.`status` = 3';
            }
        }
        $search = Query_Builder::search_string( $search_terms );
        $query  = $this->wpdb->prepare(
            "SELECT
            p.ID as id,
            te.player_id AS player_id,
            p.display_name AS player_name,
            p.display_name AS display_name,
            p.user_email AS email,
            um_first.meta_value AS firstname,
            um_last.meta_value AS surname,
            te.club_id AS club_id,
            c.shortcode AS club_name,
            te.status,
            ($invoice_status_subquery) AS invoice_status,
            ($invoice_amount_subquery) AS invoice_amount
         FROM `$tournament_entries_table` te
             JOIN `$players_table` p ON p.ID = te.player_id
             JOIN `$usermeta_table` um_first ON p.ID = um_first.user_id
             JOIN `$usermeta_table` um_last ON p.ID = um_last.user_id
             LEFT JOIN `$clubs_table` c ON c.id = te.club_id
         WHERE te.tournament_id = %d
           AND um_first.meta_key = 'first_name'
           AND um_last.meta_key = 'last_name'
         $search
         ORDER BY p.display_name",
            $tournament_id
        );

        return $this->wpdb->get_results( $query );
    }
}
