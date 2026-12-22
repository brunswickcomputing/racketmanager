<?php
/**
 * Invoice administration panel
 *
 * @package Racketmanager_admin
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Finances_Invoice_Page_View_Model;
use stdClass;

/** @var Finances_Invoice_Page_View_Model $vm */
$errors              = $vm->errors; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
$view                = $vm->view;
$breadcrumb          = $vm->breadcrumb;
$title               = $vm->title; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
$subtitle            = $vm->subtitle;
$invoice_status      = $vm->invoice_status;
$purchase_order      = $vm->purchase_order;
$status_reason       = $vm->status_reason;
$status_reason_input = $vm->status_reason_input;
$invoice_id          = $vm->invoice_id;
$invoice_view        = $vm->invoice_view;
if ( ! isset( $validator ) ) {
    $validator           = new stdClass();
    $validator->err_flds = array();
    $validator->err_msgs = array();
}
if ( isset( $errors ) && $errors instanceof Error_Bag ) {
    foreach ( $errors->all() as $err_fld => $err_msg ) {
        $validator->err_flds[] = $err_fld;
        $validator->err_msgs[] = $err_msg;
    }
}
$invoice_form_action = \Racketmanager\Public_Api::manage_url(
    'finances',
    'invoice',
    array(
        'invoice' => (string) $invoice_id,
        'tab'     => $view,
    )
);
?>
<div class="container">
    <div class="row justify-content-end">
        <div class="col-auto racketmanager_breadcrumb">
            <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'finances' ) ); ?>"><?php esc_html_e( 'RacketManager Finances', 'racketmanager' ); ?></a> &raquo; <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'finances', $view ) ); ?>"><?php echo esc_html( $breadcrumb ); ?></a> &raquo; <?php esc_html_e( 'View Invoice', 'racketmanager' ); ?>
        </div>
    </div>
    <div class="row mb-3">
        <h1><?php echo esc_html( $title ); ?></h1>
        <h2><?php echo esc_html( $subtitle ); ?></h2>
        <?php if ( ! empty( $status_reason ) ) : ?>
            <p class="text-muted"><strong><?php esc_html_e( 'Reason:', 'racketmanager' ); ?></strong> <?php echo esc_html( $status_reason ); ?></p>
        <?php endif; ?>
    </div>
    <form method="post" action="<?php echo esc_url( $invoice_form_action ); ?>" enctype="multipart/form-data" name="invoice_edit" class="form-control mb-3">
        <?php wp_nonce_field( 'racketmanager_manage-invoice', 'racketmanager_nonce' ); ?>
        <div class="row justify-content-start align-items-center mb-3">
            <h2><?php esc_html_e( 'Amend', 'racketmanager' ); ?></h2>
            <div class="form-floating col-4">
                <?php
                $is_invalid = false;
                $msg        = null;
                if ( ! empty( $validator->err_flds ) && is_numeric( array_search( 'status', $validator->err_flds, true ) ) ) {
                    $is_invalid = true;
                    $msg_id     = array_search( 'status', $validator->err_flds, true );
                    $msg        = $validator->err_msgs[ $msg_id ] ?? null;
                }
                ?>
                <select class="form-select <?php echo $is_invalid ? esc_html( RACKETMANAGER_IS_INVALID ) : null; ?>" size="1" name="status" id="status" >
                    <option disabled selected><?php esc_html_e( 'Select type', 'racketmanager' ); ?></option>
                    <option value="draft" <?php selected( 'draft', $invoice_status ); ?>><?php esc_html_e( 'Draft', 'racketmanager' ); ?></option>
                    <option value="new" <?php selected( 'new', $invoice_status ); ?>><?php esc_html_e( 'New', 'racketmanager' ); ?></option>
                    <option value="final" <?php selected( 'final', $invoice_status ); ?>><?php esc_html_e( 'Final', 'racketmanager' ); ?></option>
                    <option value="sent" <?php selected( 'sent', $invoice_status ); ?>><?php esc_html_e( 'Sent', 'racketmanager' ); ?></option>
                    <option value="resend"><?php esc_html_e( 'Resend', 'racketmanager' ); ?></option>
                    <option value="paid" <?php selected( 'paid', $invoice_status ); ?>><?php esc_html_e( 'Paid', 'racketmanager' ); ?></option>
                    <option value="cancelled" <?php selected( 'cancelled', $invoice_status ); ?>><?php esc_html_e( 'Cancelled', 'racketmanager' ); ?></option>
                </select>
                <label for="status"><?php esc_html_e( 'Status', 'racketmanager' ); ?></label>
                <?php
                if ( $is_invalid ) {
                    ?>
                    <div class="invalid-feedback"><?php echo esc_html( $msg ); ?></div>
                    <?php
                }
                ?>
            </div>
            <div class="form-floating col-4">
                <input class="form-control" type="text" id="purchaseOrder" name="purchaseOrder" placeholder="Purchase Order" value="<?php echo esc_html( $purchase_order ); ?>" />
                <label for="purchaseOrder"><?php esc_html_e( 'Purchase Order', 'racketmanager' ); ?></label>
            </div>
            <div class="form-floating col-4">
                <?php
                $reason_error = $errors->message( 'statusReason' );
                ?>
                <input class="form-control <?php echo $reason_error ? esc_attr( RACKETMANAGER_IS_INVALID ) : ''; ?>" type="text" id="statusReason" name="statusReason" maxlength="255" placeholder="<?php esc_attr_e( 'Reason', 'racketmanager' ); ?>" value="<?php echo esc_attr( $status_reason_input ); ?>" />
                <label for="statusReason"><?php esc_html_e( 'Reason for status change or cancellation', 'racketmanager' ); ?></label>
                <?php if ( $reason_error ) : ?>
                    <div class="invalid-feedback"><?php echo esc_html( $reason_error ); ?></div>
                <?php endif; ?>
            </div>
            <div class="col-auto">
                <input type="hidden" name="invoice_id" id="invoice_id" value="<?php echo esc_html( (string) $invoice_id ); ?>" />
                <button type="submit" name="saveInvoice" class="btn btn-primary"><?php esc_html_e( 'Update', 'racketmanager' ); ?></button>
            </div>
        </div>
    </form>
    <div class="row mb-3">
        <?php echo $invoice_view; // phpcs:ignore WordPress.Security.EscapeOutput ?>
    </div>
    <div class="mb-3">
        <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( 'finances', $view ) ); ?>" class="btn btn-secondary"><?php esc_html_e( 'Back to finances', 'racketmanager' ); ?></a>
    </div>
</div>
