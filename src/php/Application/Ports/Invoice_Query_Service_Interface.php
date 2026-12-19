<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

use Racketmanager\Domain\DTO\Finance\Invoice_Full_Details_DTO;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Tournament\Currency;

/**
 * Port interface for reading invoices.
 */
interface Invoice_Query_Service_Interface {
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
     * Get the invoice for a charge and club.
     *
     * @param int|null $charge_id Charge id.
     * @param int|null $club_id Club id.
     * @return Invoice|null
     */
    public function get_invoice_by_charge_and_club( ?int $charge_id, ?int $club_id ): ?Invoice;
}
