<?php
declare( strict_types=1 );
/**
 * Charge_Repository class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Repositories
 */

namespace Racketmanager\Repositories;

use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Domain\Finance\Charge_Factory;
use Racketmanager\Repositories\Interfaces\Charge_Repository_Interface;
use Racketmanager\Domain\DTO\Finance\Charge_Details_DTO;
use Racketmanager\Domain\DTO\Finance\Charges_With_Totals_DTO;
use Racketmanager\Repositories\Support\Query_Builder;
use wpdb;

/**
 * Class to implement the Charge repository
 */
class Charge_Repository implements Charge_Repository_Interface {

    private wpdb $wpdb;
    private string $table_name;

    /**
     * Initialises the charges repository with the WordPress database connection and table name.
     *
     * @return void
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb       = $wpdb;
        $this->table_name = $this->wpdb->prefix . 'racketmanager_charges';
    }

    /**
     * Saves a charge entity to the database.
     *
     * @param object $entity Charge entity to insert or update.
     *
     * @return int|bool True when a new charge is inserted, number of rows updated when an existing charge is updated, or false on failure.
     */
    public function save( object $entity ): int|bool {
        /** @var Charge $entity */
        $data        = array(
            'competition_id'  => $entity->get_competition_id(),
            'season'          => $entity->get_season(),
            'date'            => $entity->get_date(),
            'status'          => $entity->get_status(),
            'fee_competition' => $entity->get_fee_competition(),
            'fee_event'       => $entity->get_fee_event(),
        );
        $data_format = array(
            '%d',
            '%s',
            '%s',
            '%s',
            '%d',
            '%d',
        );
        if ( empty( $entity->get_id() ) ) {
            $result = $this->wpdb->insert(
                $this->table_name,
                $data,
                $data_format,
            );
            $entity->set_id( $this->wpdb->insert_id );
            wp_cache_set( $entity->get_id(), $entity, 'charges' );

            return false !== $result;
        } else {
            wp_cache_set( $entity->get_id(), $entity, 'charges' );

            return $this->wpdb->update(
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
        }
    }

    /**
     * Finds a charge by its numeric ID or composite competition and season identifier.
     *
     * @param int|string|null $id Charge ID, or composite identifier in the format competition_id_season.
     *
     * @return Charge|null Charge instance if found, or null when no matching charge exists.
     */
    public function find_by_id( int|string|null $id ): ?Charge {
        if ( ! $id ) {
            return null;
        }
        if ( is_numeric( $id ) ) {
            $search = $this->wpdb->prepare(
                '`id` = %d',
                intval( $id )
            );
        } else {
            $search_terms   = explode( '_', $id );
            $competition_id = $search_terms[0];
            $season         = $search_terms[1];
            $search         = $this->wpdb->prepare(
                '`competition_id` = %d AND `season` = %s',
                intval( $competition_id ),
                $season,
            );
        }
        $charge = wp_cache_get( $id, 'charges' );

        if ( ! $charge ) {
            $charge = $this->wpdb->get_row(
                "SELECT * FROM `$this->table_name` WHERE $search LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            );

            if ( ! $charge ) {
                return null;
            }

            $charge = Charge_Factory::from_object( $charge );

            wp_cache_set( $charge->id, $charge, 'charges' );
        }

        return $charge;
    }

    /**
     * Finds a charge by ID with related competition details.
     *
     * @param int $charge_id Charge ID to retrieve.
     *
     * @return Charge_Details_DTO|null Charge details, or null if not found.
     */
    public function find_by_id_with_details( int $charge_id ): ?Charge_Details_DTO {
        if ( ! $charge_id ) {
            return null;
        }
        $competition_table = $this->wpdb->prefix . 'racketmanager_competitions';
        $charge            = $this->wpdb->get_row(
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $this->wpdb->prepare(
                "
                SELECT c.*,
                       ct.`name` as `competition_name`,
                       ct.`type` as `competition_type`
                FROM `$this->table_name` c
                    INNER JOIN `$competition_table` ct ON c.competition_id = ct.id
                WHERE c.`id` = %d
                LIMIT 1",
                $charge_id
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            )
        );
        if ( $charge ) {
            return new Charge_Details_DTO( $charge );
        } else {
            return null;
        }
    }

    /**
     * Finds charges matching the specified criteria.
     *
     * @param array $criteria Search criteria used to filter and order charges.
     *
     * @return array List of charges with invoice totals.
     */
    public function find_by( array $criteria ): array {
        $competitions_table = $this->wpdb->prefix . 'racketmanager_competitions';
        $invoices_table     = $this->wpdb->prefix . 'racketmanager_invoices';
        $defaults           = array(
            'competition' => false,
            'season'      => false,
            'status'      => false,
            'entry'       => false,
            'orderby'     => array(
                'season'         => 'ASC',
                'competition_id' => 'ASC',
            ),
        );
        $args               = array_merge( $defaults, $criteria );
        $competition        = $args['competition'];
        $season             = $args['season'];
        $status             = $args['status'];
        $entry              = $args['entry'];
        $orderby            = $args['orderby'];
        $search_terms       = array();
        if ( $competition ) {
            $search_terms[] = $this->wpdb->prepare( '`competition_id` = %d', $competition );
        }
        if ( $season ) {
            $search_terms[] = $this->wpdb->prepare( '`season` = %d', $season );
        }
        if ( $status ) {
            $search_terms[] = $this->wpdb->prepare( '`status` = %s', $status );
        }
        switch ( $entry ) {
            case 'team':
                $search_terms[] = "`competition_id` IN (SELECT `id` FROM `$competitions_table` WHERE type IN ('league','cup'))";
                break;
            case 'player':
                $search_terms[] = "`competition_id` IN (SELECT `id` FROM `$competitions_table` WHERE type IN ('tournament'))";
                break;
            default:
                break;
        }
        $search  = Query_Builder::search_string( $search_terms, true );
        $order   = Query_Builder::order_by_string( $orderby );
        $results = $this->wpdb->get_results(
            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "
            SELECT c.`id`, ct.`name`, c.`season`, c.`status`, c.`fee_competition`, c.`fee_event`, COALESCE( inv_totals.`total_value`, 0 ) AS total_invoice_value
            FROM `$this->table_name` c
            INNER JOIN `$competitions_table` ct ON ct.id = c.competition_id
            LEFT JOIN (SELECT `charge_id`, SUM(`amount`) AS `total_value` FROM `$invoices_table` GROUP BY `charge_id`) AS `inv_totals` ON c.`id` = inv_totals.`charge_id`
                $search
                $order
                "
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        );

        return array_map(
            function ( $row ) {
                return new Charges_With_Totals_DTO( $row );
            },
            $results
        );
    }

    /**
     * Deletes a record by its ID.
     *
     * @param int $id The ID of the record to delete.
     *
     * @return bool True if the record was deleted, false otherwise.
     */
    public function delete( int $id ): bool {
        return (bool) $this->wpdb->delete( $this->table_name, array( 'id' => $id ), array( '%d' ) );
    }
}
