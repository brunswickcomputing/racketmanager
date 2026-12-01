<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Finance;

use Racketmanager\Application\Finance\Commands\Action_Invoice_Command;
use Racketmanager\Application\Finance\Commands\Generate_Charge_Invoices_Command;
use Racketmanager\Application\Finance\Commands\Set_Purchase_Order_Command;

use function array_key_exists;
use function sanitize_text_field;
use function wp_unslash;

/**
 * Parses HTTP and form inputs into Finance application commands.
 */
final class Finance_Request_Parser {
    /**
     * Parse action invoice command from invoice ID and action string.
     *
     * @param int    $invoice_id
     * @param string $action
     * @return Action_Invoice_Command
     */
    public static function action_invoice( int $invoice_id, string $action ): Action_Invoice_Command {
        return new Action_Invoice_Command(
            invoice_id: $invoice_id,
            action: sanitize_text_field( wp_unslash( $action ) )
        );
    }

    /**
     * Parse generate charge invoices command from POST data.
     *
     * @param array<string, mixed> $post
     * @return Generate_Charge_Invoices_Command
     */
    public static function generate_charge_invoices( array $post ): Generate_Charge_Invoices_Command {
        $charge_id = isset( $post['chargesId'] ) && '' !== (string) $post['chargesId']
            ? (int) $post['chargesId']
            : ( isset( $post['charges_id'] ) && '' !== (string) $post['charges_id']
                ? (int) $post['charges_id']
                : ( isset( $post['charge_id'] ) && '' !== (string) $post['charge_id'] ? (int) $post['charge_id'] : 0 )
            );

        $send_email = true;
        if ( array_key_exists( 'send_email', $post ) ) {
            $val        = $post['send_email'];
            $send_email = ! ( false === $val || 0 === $val || '0' === $val || 'false' === $val || 'no' === $val );
        } elseif ( array_key_exists( 'send', $post ) ) {
            $val        = $post['send'];
            $send_email = ! ( false === $val || 0 === $val || '0' === $val || 'false' === $val || 'no' === $val );
        }

        return new Generate_Charge_Invoices_Command(
            charge_id: $charge_id,
            send_email: $send_email
        );
    }

    /**
     * Parse set purchase order command from POST data.
     *
     * @param array<string, mixed> $post
     * @return Set_Purchase_Order_Command
     */
    public static function set_purchase_order( array $post ): Set_Purchase_Order_Command {
        $invoice_id     = isset( $post['invoiceId'] ) ? (int) $post['invoiceId'] : null;
        $purchase_order = isset( $post['purchaseOrder'] ) ? sanitize_text_field( wp_unslash( (string) $post['purchaseOrder'] ) ) : null;
        $modal          = isset( $post['modal'] ) ? sanitize_text_field( wp_unslash( (string) $post['modal'] ) ) : null;

        return new Set_Purchase_Order_Command(
            invoice_id: $invoice_id,
            purchase_order: $purchase_order,
            modal: $modal
        );
    }
}
