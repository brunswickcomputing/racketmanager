<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

/**
 * Port interface for invoice state changes.
 */
interface Invoice_Command_Service_Interface {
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
}
