<?php
/**
 * Invoice administration panel
 *
 * @package Racketmanager_admin
 */

namespace Racketmanager;

/** @var object $invoice */
/** @var string $invoice_view */
if ( empty( $invoice->player_id ) ) {
    $view       = 'club-invoices';
    $breadcrumb = __( 'Club invoices', 'racketmanager' );
    $inv_name = $invoice->club?->name ?? __( 'Unknown club', 'racketmanager' );
} else {
    $view       = 'player-invoices';
    $breadcrumb = __( 'Player invoices', 'racketmanager' );
    $inv_name   = $invoice->player?->display_name ?? __( 'Unknown player', 'racketmanager' );
}
$inv_details = $invoice->details ?? null;
if ( is_string( $inv_details ) ) {
    $inv_details = json_decode( $inv_details );
}
$is_cancelled = 'cancelled' === $invoice->status;
?>
<div class="container">
    <div class="row justify-content-end">
        <div class="col-auto racketmanager_breadcrumb">
            <a href="/wp-admin/admin.php?page=racketmanager-finances"><?php esc_html_e( 'RacketManager Finances', 'racketmanager' ); ?></a> &raquo; <a href="/wp-admin/admin.php?page=racketmanager-finances&amp;view=<?php echo esc_attr( $view ); ?>"><?php echo esc_html( $breadcrumb ); ?></a> &raquo; <?php esc_html_e( 'View Invoice', 'racketmanager' ); ?>
        </div>
    </div>
    <div class="row mb-3">
        <h1><?php echo esc_html( __( 'Invoice', 'racketmanager' ) . ' ' . $invoice->invoice_number . ' (' . $invoice->status . ')' ); ?></h1>
        <h2><?php echo esc_html( ucfirst( $invoice->charge?->competition?->name ?? '' ) . ' ' . ( $invoice->charge?->season ?? '' ) . ' - ' . $inv_name ); ?><h2>
    </div>
    <form method="post" enctype="multipart/form-data" name="invoice_edit" class="form-control mb-3">
        <?php wp_nonce_field( 'racketmanager_manage-invoice', 'racketmanager_nonce' ); ?>
        <div class="row justify-content-start align-items-center mb-3">
            <h2><?php esc_html_e( 'Amend', 'racketmanager' ); ?></h2>
            <div class="form-floating col-4">
                <select class="form-select" size="1" name="status" id="status" <?php disabled( $is_cancelled ); ?>>
                    <option><?php esc_html_e( 'Select type', 'racketmanager' ); ?></option>
                    <option value="draft" <?php selected( 'draft', $invoice->status ); ?>><?php esc_html_e( 'Draft', 'racketmanager' ); ?></option>
                    <option value="new" <?php selected( 'new', $invoice->status ); ?>><?php esc_html_e( 'New', 'racketmanager' ); ?></option>
                    <option value="final" <?php selected( 'final', $invoice->status ); ?>><?php esc_html_e( 'Final', 'racketmanager' ); ?></option>
                    <option value="sent" <?php selected( 'sent', $invoice->status ); ?>><?php esc_html_e( 'Sent', 'racketmanager' ); ?></option>
                    <option value="resent" <?php selected( 'resent', $invoice->status ); ?>><?php esc_html_e( 'Resent', 'racketmanager' ); ?></option>
                    <option value="paid" <?php selected( 'paid', $invoice->status ); ?>><?php esc_html_e( 'Paid', 'racketmanager' ); ?></option>
                    <option value="cancelled" <?php selected( 'cancelled', $invoice->status ); ?>><?php esc_html_e( 'Cancelled', 'racketmanager' ); ?></option>
                </select>
                <label for="status"><?php esc_html_e( 'Status', 'racketmanager' ); ?></label>
            </div>
            <?php if ( ! $is_cancelled ) { ?>
                <div class="form-floating col-4" id="cancelledReasonWrap" style="display:none;">
                    <textarea class="form-control" id="cancelled_reason" name="cancelled_reason" placeholder="<?php esc_attr_e( 'Cancellation reason', 'racketmanager' ); ?>"></textarea>
                    <label for="cancelled_reason"><?php esc_html_e( 'Cancellation reason', 'racketmanager' ); ?></label>
                </div>
                <script>
                    ( function () {
                        var sel = document.getElementById( 'status' );
                        var wrap = document.getElementById( 'cancelledReasonWrap' );
                        var toggle = function () { wrap.style.display = 'cancelled' === sel.value ? '' : 'none'; };
                        sel.addEventListener( 'change', toggle );
                        toggle();
                    } )();
                </script>
            <?php } ?>
            <div class="form-floating col-4">
                <input class="form-control" type="text" id="purchaseOrder" name="purchaseOrder" placeholder="Purchase Order" value="<?php echo esc_html( $invoice->purchase_order ); ?>" />
                <label for="purchaseOrder"><?php esc_html_e( 'Purchase Order', 'racketmanager' ); ?></label>
            </div>
            <div class="col-auto">
                <input type="hidden" name="invoice_id" id="invoice_id" value="<?php echo esc_html( $invoice->id ); ?>" />
                <button type="submit" name="saveInvoice" class="btn btn-primary"><?php esc_html_e( 'Update', 'racketmanager' ); ?></button>
            </div>
        </div>
    </form>
    <?php if ( $is_cancelled ) { ?>
        <div class="row mb-3" id="invoiceCancellation">
            <h2><?php esc_html_e( 'Cancellation', 'racketmanager' ); ?></h2>
            <dl>
                <dt><?php esc_html_e( 'Date', 'racketmanager' ); ?></dt>
                <dd><?php echo esc_html( $inv_details->cancelled_date ?? '' ); ?></dd>
                <dt><?php esc_html_e( 'Reason', 'racketmanager' ); ?></dt>
                <dd><?php echo esc_html( $inv_details->cancelled_reason ?? __( 'None given', 'racketmanager' ) ); ?></dd>
            </dl>
        </div>
    <?php } ?>
    <div class="row mb-3">
        <?php echo $invoice_view; // phpcs:ignore WordPress.Security.EscapeOutput ?>
    </div>
    <div class="mb-3">
        <a href="/wp-admin/admin.php?page=racketmanager-finances&amp;view=<?php echo esc_attr( $view ); ?>" class="btn btn-secondary"><?php esc_html_e( 'Back to finances', 'racketmanager' ); ?></a>
    </div>
</div>
