<?php
/**
 * Finances invoice view/edit page view model
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

declare( strict_types=1 );

namespace Racketmanager\Admin\View_Models;

/**
 * Data rendered by the finance invoice administration screen.
 */
final readonly class Finances_Invoice_Page_View_Model {

    /**
     * @param object      $invoice Invoice details.
     * @param string      $invoice_view Rendered invoice HTML table/breakdown.
     * @param Error_Bag   $errors Field validation errors.
     * @param string      $view Current finance view.
     * @param string      $breadcrumb Breadcrumb title.
     * @param string      $title Page title.
     * @param string      $subtitle Page subtitle.
     * @param string      $invoice_status Selected status.
     * @param string      $purchase_order Purchase order reference.
     * @param int|null    $invoice_id Invoice identifier.
     * @param string      $status_reason_input Previously submitted reason after a validation failure.
     * @param string|null $status_reason Persisted reason recorded for status change or cancellation.
     */
    public function __construct(
        public object $invoice,
        public string $invoice_view,
        public Error_Bag $errors,
        public string $view,
        public string $breadcrumb,
        public string $title,
        public string $subtitle,
        public string $invoice_status,
        public string $purchase_order,
        public ?int $invoice_id,
        public string $status_reason_input = '',
        public ?string $status_reason = null,
    ) {
    }
}
