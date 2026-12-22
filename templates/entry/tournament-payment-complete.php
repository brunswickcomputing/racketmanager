<?php
/**
 * Template for tournament payment complete.
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

/** @var object $vm */
if ( ! $vm->can_render ) {
    return;
}
?>
<div class="container">
    <?php require RACKETMANAGER_PATH . 'templates/includes/tournament-header.php'; ?>
    <div class="module module--card">
        <div class="module__banner">
            <h3 class="module__title"><?php esc_html_e( 'Payment status', 'racketmanager' ); ?></h3>
        </div>
        <div class="module__content">
            <div class="module-container">
                <div class="row individual-entry__footer">
                    <div class="col-md-<?php echo esc_attr( $vm->has_total ? '8' : '12' ); ?>">
                        <div class="alert_rm alert--<?php echo esc_attr( $vm->alert_type ); ?>" id="paymentAlert" data-publishable-key="<?php echo esc_attr( $vm->publishable_key ); ?>">
                            <div class="alert__body">
                                <div class="alert__body-inner" id="paymentAlertResponse">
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
            </div>
        </div>
    </div>
</div>
