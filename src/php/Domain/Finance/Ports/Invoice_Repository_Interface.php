<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Finance\Ports;

use Racketmanager\Domain\Ports\Repository_Interface;
use Racketmanager\Domain\Finance\Invoice;

/**
 * Interface for Invoice_Repository.
 */
interface Invoice_Repository_Interface extends Repository_Interface {
    /**
     * Save an entity.
     *
     * @param object $entity Entity to save.
     *
     * @return int|bool
     */
    public function save( object $entity ): int|bool;

    /**
     * Find an invoice by ID.
     *
     * @param int|string|null $id Invoice ID.
     *
     * @return Invoice|null
     */
    public function find_by_id( int|string|null $id ): ?Invoice;

    /**
     * Find invoices by criteria.
     *
     * @param array $criteria Criteria to find invoices by.
     * @return array
     */
    public function find_by( array $criteria ): array;

    /**
     * Find an invoice by charge and billable.
     *
     * @param int|null $charge_id Charge ID.
     * @param int|null $billable_id Billable ID.
     * @param string   $billable_type Billable type.
     *
     * @return Invoice|null
     */
    public function find_by_charge_and_billable( ?int $charge_id, ?int $billable_id, string $billable_type ): ?Invoice;

    /**
     * Check if a charge has any invoices.
     *
     * @param int $charge_id Charge ID.
     * @return bool
     */
    public function has_invoices( int $charge_id ): bool;

    /**
     * Find the total amount paid for a tournament by a player.
     *
     * @param int $player_id Player ID.
     * @param int $tournament_id Tournament ID.
     * @return float
     */
    public function find_tournament_paid_total_by_player( int $player_id, int $tournament_id ): float;
}
