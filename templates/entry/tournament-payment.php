<?php
/**
 * Template for tournament payment.
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

/** @var Object $vm */
if ( ! $vm->can_render ) {
    return;
}
?>
<div class="container">
    <?php require RACKETMANAGER_PATH . 'templates/includes/tournament-header.php'; ?>
    <div class="module module--card">
        <div class="module__banner">
            <h3 class="module__title"><?php esc_html_e( 'Payment', 'racketmanager' ); ?></h3>
        </div>
        <div class="module__content">
            <div class="module-container">
                <div class="row individual-entry__footer">
                    <div class="col-md-<?php echo esc_attr( $vm->has_total ? '8' : '12' ); ?>">
                        <div class="alert_rm alert--<?php echo esc_attr( $vm->alert_type ); ?>" id="entryAlert">
                            <div class="alert__body">
                                <div class="alert__body-inner" id="entryAlertResponse">
                                    <?php foreach ( $vm->messages as $msg ) { ?>
                                        <p><?php echo esc_html( $msg ); ?></p>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php if ( $vm->has_total ) { ?>
                        <div class="col-md-4">
                            <div class="price-row">
                                <div class="price-cost"><?php echo esc_html__( 'Total:', 'racketmanager' ) . ' ' . esc_html( $vm->total_due_formatted ); ?></div>
                            </div>
                        </div>
                    <?php } ?>
                </div>
                <?php if ( $vm->payment_required ) { ?>
                    <div data-checkout
                        data-publishable-key="<?php echo esc_attr( $vm->publishable_key ); ?>"
                        data-player-id="<?php echo esc_attr( $vm->player_id ); ?>"
                        data-player-name="<?php echo esc_attr( $vm->player_name ); ?>"
                        data-player-email="<?php echo esc_attr( $vm->player_email ); ?>"
                        data-player-phone="<?php echo esc_attr( $vm->player_phone ); ?>"
                        data-entry-id="<?php echo esc_attr( $vm->entry_id ); ?>"
                        data-tournament-id="<?php echo esc_attr( $vm->tournament_id ); ?>"
                        data-invoice-id="<?php echo esc_attr( $vm->invoice_id ); ?>"
                        data-payment-complete-url="<?php echo esc_url( $vm->payment_complete_url ); ?>">
                        <div class="row justify-content-center">
                            <div class="col-auto">
                                <button type="button" class="btn btn-primary btn-lg" data-action="start-card-checkout"><?php esc_html_e( 'Pay by card', 'racketmanager' ); ?></button>
                            </div>
                        </div>
                        <div class="row justify-content-center">
                            <div class="col-md-6">
                                <form data-action="submit-card-payment" style="display:none;">
                                    <div id="payment-element" class="mb-3">
                                    <!--Stripe.js injects the Payment Element-->
                                    </div>
                                    <div class="d-grid gap-2" id="payment-block">
                                        <button type="submit" class="btn btn-primary btn-lg"><span><?php esc_html_e( 'Pay now', 'racketmanager' ); ?></span></button>
                                        <?php require RACKETMANAGER_PATH . 'templates/includes/loading.php'; ?>
                                    </div>
                                    <div id="payment-message" class="hidden"></div>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>
</div>
