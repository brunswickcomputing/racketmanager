<?php
/**
 * Template for invoice cancellation email
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

/** @var object $invoice */
/** @var string|null $reason */
/** @var string $salutation */
/** @var string $contact */
/** @var string $closing */
require 'email-header.php';
?>
            <?php $salutation_link = empty( $invoice->club_id ) ? ( $invoice->player->display_name ?? '' ) : __( 'Match Secretary', 'racketmanager' ); ?>
            <?php require $salutation; ?>
            <!-- introduction -->
            <div style="font-size: 16px; color: #000; background-color: #fff; padding: 0 20px;">
                <div style="font-size: 16px; color: #000; background-color: transparent; margin: 10px;">
                    <p style="line-height: 1.25; mso-line-height-rule: at-least; margin: 0 0 20px; padding: 0;">
                        <?php
                        /* translators: %1$s: invoice number, %2$s: competition name, %3$s: season */
                        echo esc_html( sprintf( __( 'Invoice #%1$s for the %2$s %3$s season has been cancelled and is no longer payable.', 'racketmanager' ), $invoice->invoice_number ?? '', ucfirst( $invoice->charge->competition->name ?? '' ), $invoice->charge->season ?? '' ) );
                        ?>
                    </p>
                    <?php if ( ! empty( $reason ) ) { ?>
                        <p style="line-height: 1.25; mso-line-height-rule: at-least; margin: 0 0 20px; padding: 0;">
                            <?php esc_html_e( 'Reason', 'racketmanager' ); ?>: <?php echo esc_html( $reason ); ?>
                        </p>
                    <?php } ?>
                </div>
            </div>
            <?php $action_link_text = __( 'View invoice', 'racketmanager' ); ?>
            <?php require 'components/action-link.php'; ?>
            <?php
            if ( ! empty( $from_email ) ) {
                $contact_email = $from_email;
                require $contact;
            }
            ?>
            <?php require $closing; ?>
            <?php require 'components/link-text.php'; ?>
<?php
require 'email-footer.php';
