<?php
/**
 * Tournament payment receipt email body
 *
 * @package Racketmanager/Templates/Email
 */

namespace Racketmanager;

use Racketmanager\Presentation\Formatters\Currency_Formatter;

/** @var string $tournament_name */
/** @var object $player */
/** @var string $tournament_link */
/** @var object $invoice */
/** @var string $action_url */
/** @var string $contact_email */
/** @var string $email_subject */
/** @var string $title */
/** @var string $paragraph */
/** @var string $hr */
/** @var string $salutation */
/** @var string $contact */
/** @var string $closing */
/** @var array $vars */
/** @var object|null $vm */
$tournament_name = $vars['tournament_name'] ?? $vm->tournament_name ?? $tournament_name ?? '';
$player          = $vars['player'] ?? $vm->player ?? $player ?? null;
$tournament_link = $vars['tournament_link'] ?? $vm->tournament_link ?? $tournament_link ?? '';
$invoice         = $vars['invoice'] ?? $vm->invoice ?? $invoice ?? null;
$contact_email   = $vars['contact_email'] ?? $vm->contact_email ?? $contact_email ?? '';
$action_url      = $vars['action_url'] ?? $vm->action_url ?? $action_url ?? '';
$email_subject   = $vars['email_subject'] ?? $vm->email_subject ?? $email_subject ?? ( __( 'Payment Receipt', 'racketmanager' ) . ' - ' . ucfirst( $tournament_name ) );

require 'email-header.php';
$title_text  = __( 'Payment Receipt', 'racketmanager' );
$title_level = '1';
require $title;

$salutation_link = is_object( $player ) && method_exists( $player, 'get_fullname' ) ? $player->get_fullname() : ( $player->display_name ?? '' );
require $salutation;

/* translators: %s: tournament link */
$paragraph_text  = sprintf( __( 'Thank you for your payment for the %s tournament. Please find your receipt details below.', 'racketmanager' ), $tournament_link );
$paragraph_imbed = true;
require $paragraph;
$paragraph_imbed = false;

$action_link_text = __( 'View Invoice', 'racketmanager' );
require 'components/action-link.php';
require $hr;

$title_text  = __( 'Payment Details', 'racketmanager' );
$title_level = '2';
require $title;

$invoice_id_display  = is_object( $invoice ) && method_exists( $invoice, 'get_id' ) ? $invoice->get_id() : ( $invoice->id ?? '' );
$payment_ref_display = is_object( $invoice ) && method_exists( $invoice, 'get_payment_reference' ) ? $invoice->get_payment_reference() : ( $invoice->payment_reference ?? '' );
$date_display        = is_object( $invoice ) && method_exists( $invoice, 'get_date' ) ? $invoice->get_date() : ( $invoice->date ?? '' );
$amount_display      = is_object( $invoice ) && method_exists( $invoice, 'get_amount' ) ? $invoice->get_amount() : ( $invoice->amount ?? 0 );
?>
<div style="font-size: 16px; color: #000; background-color: #fff; padding: 0 20px;">
    <table align="center" style="display: block;" role="presentation" cellspacing="0" cellpadding="0">
        <tbody>
        <tr>
            <td cellspacing="0" cellpadding="0" bgcolor="#fff">
                <table style="width: 100%; border-collapse: collapse;" role="presentation" cellspacing="0" cellpadding="0">
                    <tbody>
                    <tr>
                        <td style="font-weight: 400; min-width: 5px; width: 600px; height: 0;" cellspacing="0" cellpadding="0" align="left" bgcolor="#fff" valign="top">
                            <table width="100%" style="height: 100%; text-align: left; margin-left: 10px;" role="presentation" cellspacing="0" cellpadding="0">
                                <tbody>
                                    <tr style="line-height: 22px;">
                                        <td style="width: 180px; font-size: 14px; font-weight: 500;"><?php esc_html_e( 'Tournament', 'racketmanager' ); ?>:</td>
                                        <td><?php echo esc_html( ucfirst( $tournament_name ) ); ?></td>
                                    </tr>
                                    <tr style="line-height: 22px;">
                                        <td style="width: 180px; font-size: 14px; font-weight: 500;"><?php esc_html_e( 'Receipt / Invoice #', 'racketmanager' ); ?>:</td>
                                        <td><?php echo esc_html( (string) $invoice_id_display ); ?></td>
                                    </tr>
                                    <?php
                                    if ( ! empty( $payment_ref_display ) ) {
                                        ?>
                                        <tr style="line-height: 22px;">
                                            <td style="width: 180px; font-size: 14px; font-weight: 500;"><?php esc_html_e( 'Payment Reference', 'racketmanager' ); ?>:</td>
                                            <td><?php echo esc_html( (string) $payment_ref_display ); ?></td>
                                        </tr>
                                        <?php
                                    }
                                    ?>
                                    <tr style="line-height: 22px;">
                                        <td style="width: 180px; font-size: 14px; font-weight: 500;"><?php esc_html_e( 'Date', 'racketmanager' ); ?>:</td>
                                        <td><?php echo esc_html( (string) $date_display ); ?></td>
                                    </tr>
                                    <tr style="line-height: 22px;">
                                        <td style="width: 180px; font-size: 14px; font-weight: 500;"><?php esc_html_e( 'Amount Paid', 'racketmanager' ); ?>:</td>
                                        <td>
                                            <?php
                                            if ( function_exists( '\Racketmanager\the_currency_amount' ) ) {
                                                the_currency_amount( (string) $amount_display );
                                            } elseif ( class_exists( '\Racketmanager\Presentation\Formatters\Currency_Formatter' ) ) {
                                                echo esc_html( Currency_Formatter::format_currency( $amount_display ) );
                                            } else {
                                                echo esc_html( sprintf( '£%.2f', (float) $amount_display ) );
                                            }
                                            ?>
                                        </td>
                                    </tr>
                                    <tr style="line-height: 22px;">
                                        <td style="width: 180px; font-size: 14px; font-weight: 500;"><?php esc_html_e( 'Status', 'racketmanager' ); ?>:</td>
                                        <td><?php esc_html_e( 'Paid', 'racketmanager' ); ?></td>
                                    </tr>
                                </tbody>
                            </table>
                        </td>
                    </tr>
                    </tbody>
                </table>
            </td>
        </tr>
        </tbody>
    </table>
</div>
<?php
require $hr;
if ( ! empty( $contact_email ) ) {
    require $contact;
}
require $closing;
require 'email-footer.php';
