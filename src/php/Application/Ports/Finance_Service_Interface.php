<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\DTO\Finance\Charge_Details_DTO;
use Racketmanager\Domain\DTO\Finance\Invoice_Full_Details_DTO;
use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Tournament\Currency;
use stdClass;

/**
 * Port interface for finance operations.
 */
interface Finance_Service_Interface {
    /**
     * Get an invoice by ID.
     *
     * @param int|string|null $invoice_id Invoice ID.
     *
     * @return Invoice|null
     */
    public function get_invoice( int|string|null $invoice_id ): ?Invoice;

    /**
     * Get invoices matching criteria.
     *
     * @param array $criteria Search criteria.
     * @return array
     */
    public function get_invoices_by_criteria( array $criteria ): array;

    /**
     * Get full details for an invoice.
     *
     * @param int|null $invoice_id Invoice ID.
     * @return Invoice_Full_Details_DTO|null
     */
    public function get_full_invoice_details( ?int $invoice_id ): ?Invoice_Full_Details_DTO;

    /**
     * Get current currency.
     *
     * @return Currency
     */
    public function get_currency(): Currency;

    /**
     * Create tournament payment request.
     *
     * @param int|null $tournament_id Tournament ID.
     * @param int|null $player_id     Player ID.
     * @param int|null $invoice_id    Invoice ID.
     * @return string
     */
    public function create_tournament_payment_request( ?int $tournament_id, ?int $player_id, ?int $invoice_id ): string;

    /**
     * Get charge by ID.
     *
     * @param int|string|null $charge_id Charge ID.
     *
     * @return Charge
     */
    public function get_charge( int|string|null $charge_id ): Charge;

    /**
     * Add a charge.
     *
     * @param stdClass $new_charge New charge details.
     * @return Charge|int
     * @throws Validation_Failed_Exception When the charge is invalid.
     */
    public function add_charge( stdClass $new_charge ): Charge|int;

    /**
     * Perform an action on an invoice.
     *
     * @param int|null    $invoice_id Invoice ID.
     * @param string|null $action     Action name.
     * @return string
     */
    public function action_invoice( ?int $invoice_id, ?string $action ): string;

    /**
     * Send invoices for a charge.
     *
     * @param int|null $charge_id Charge ID.
     * @param bool     $clear     Whether to clear.
     * @return bool
     */
    public function send_invoices_for_charge( ?int $charge_id, bool $clear = false ): bool;

    /**
     * Set purchase order for an invoice.
     *
     * @param int|null    $invoice_id     Invoice ID.
     * @param string|null $purchase_order Purchase order reference.
     * @return bool
     */
    public function set_purchase_order_for_invoice( ?int $invoice_id, ?string $purchase_order ): bool;

    /**
     * Set purchase order for an invoice (alias).
     *
     * @param int    $invoice_id     Invoice ID.
     * @param string $purchase_order Purchase order reference.
     * @return bool
     */
    public function set_purchase_order( int $invoice_id, string $purchase_order ): bool;

    /**
     * Get tournament paid total for a player.
     *
     * @param int|null $player_id     Player ID.
     * @param int|null $tournament_id Tournament ID.
     * @return float
     */
    public function get_tournament_paid_total_for_player( ?int $player_id, ?int $tournament_id ): float;

    /**
     * Update payment status.
     *
     * @param string $payment_intent_id Payment intent ID.
     * @param string $status            Payment status.
     * @return void
     */
    public function update_payment( string $payment_intent_id, string $status = 'paid' ): void;

    /**
     * Get a charge with its details.
     *
     * @param int|string|null $charge_id Charge id.
     * @return Charge_Details_DTO
     */
    public function get_charge_with_details( int|string|null $charge_id ): Charge_Details_DTO;

    /**
     * Get charges matching criteria.
     *
     * @param array $criteria Criteria.
     * @return array
     */
    public function get_charges_by_criteria( array $criteria ): array;

    /**
     * Get charges for clubs.
     *
     * @param int $charge_id Charge id.
     * @return array
     */
    public function get_charges_for_clubs( int $charge_id ): array;

    /**
     * Get the invoice for a charge and club.
     *
     * @param int|null $charge_id Charge id.
     * @param int|null $club_id Club id.
     * @return Invoice|null
     */
    public function get_invoice_by_charge_and_club( ?int $charge_id, ?int $club_id ): ?Invoice;
}
