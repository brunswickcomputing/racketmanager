<?php
/**
 * Invoice cancelled email body
 *
 * Self-contained markup: no includes, so the template adds no path-require debt.
 *
 * @package Racketmanager/Templates/Email
 */

namespace Racketmanager;

/** @var object|null $vm */
$player_name    = $vm->player_name ?? '';
$invoice_number = $vm->invoice_number ?? '';
$reason         = $vm->reason ?? '';
$contact_email  = $vm->contact_email ?? '';
$organisation   = $vm->organisation ?? '';
?>
<div style="font-family: Arial, sans-serif; font-size: 16px; color: #333;">
    <h1 style="font-size: 22px;"><?php esc_html_e( 'Invoice cancelled', 'racketmanager' ); ?></h1>
    <p>
        <?php
        /* translators: %s: player name */
        echo esc_html( sprintf( __( 'Dear %s,', 'racketmanager' ), $player_name ) );
        ?>
    </p>
    <p>
        <?php
        /* translators: %s: invoice number */
        echo esc_html( sprintf( __( 'Invoice %s has been cancelled. You do not need to make any payment for it.', 'racketmanager' ), (string) $invoice_number ) );
        ?>
    </p>
    <?php
    if ( ! empty( $reason ) ) {
        ?>
        <p>
            <?php
            /* translators: %s: reason for cancellation */
            echo esc_html( sprintf( __( 'Reason: %s', 'racketmanager' ), $reason ) );
            ?>
        </p>
        <?php
    }
    ?>
    <?php
    if ( ! empty( $contact_email ) ) {
        ?>
        <p>
            <?php
            /* translators: %s: contact email address */
            echo esc_html( sprintf( __( 'If you have any questions please contact %s.', 'racketmanager' ), $contact_email ) );
            ?>
        </p>
        <?php
    }
    ?>
    <p><?php echo esc_html( $organisation ); ?></p>
</div>
