<?php
declare( strict_types=1 );

/**
 * Message lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Infrastructure\Wordpress\Messages;

/**
 * Provides localised finance-related user message lookup by error code.
 */
final class Finance_Message_Lookup {
    /**
     * Invoice not found message.
     *
     * @param ?int $invoice_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function invoice_not_found( ?int $invoice_id = null ): string {
        if ( $invoice_id ) {
            return sprintf(
                /* translators: %s is the value inserted into the message. */
                __( 'Invoice with ID %s not found', 'racketmanager' ),
                $invoice_id
            );
        } else {
            return __( 'Invoice not found', 'racketmanager' );
        }
    }
    /**
     * Charge deleted message.
     *
     * @param ?int $charge_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function charge_deleted( ?int $charge_id = null ): string {
        if ( $charge_id ) {
            return sprintf(
                /* translators: %d is the value inserted into the message. */
                __( 'Charge %d deleted', 'racketmanager' ),
                $charge_id
            );
        } else {
            return __( 'Charge deleted', 'racketmanager' );
        }
    }

    /**
     * Charge not deleted message.
     *
     * @param ?int $charge_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function charge_not_deleted( ?int $charge_id = null ): string {
        if ( $charge_id ) {
            return sprintf(
                /* translators: %d is the value inserted into the message. */
                __( 'Charge %d not deleted', 'racketmanager' ),
                $charge_id
            );
        } else {
            return __( 'Charge not deleted', 'racketmanager' );
        }
    }
    /**
     * Charge not found message.
     *
     * @param ?int $charge_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function charge_not_found( ?int $charge_id = null ): string {
        if ( $charge_id ) {
            return sprintf(
                /* translators: %d is the value inserted into the message. */
                __( 'Charge %d not found', 'racketmanager' ),
                $charge_id
            );
        } else {
            return __( 'Charge not found', 'racketmanager' );
        }
    }
    /**
     * No updates message.
     *
     * @return string Localised message.
     */
    public static function no_updates(): string {
        return __( 'No updates', 'racketmanager' );
    }
    /**
     * Invalid parameter message.
     *
     * @param string $status Value for the message.
     *
     * @return string Localised message.
     */
    public static function invalid_parameter( string $status ): string {
        return sprintf(
            /* translators: %s is the value inserted into the message. */
            __( 'Status %s is an invalid value', 'racketmanager' ),
            $status
        );
    }
    /**
     * Charge has invoices message.
     *
     * @param ?int $charge_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function charge_has_invoices( ?int $charge_id = null ): string {
        if ( $charge_id ) {
            return sprintf(
                /* translators: %d is the value inserted into the message. */
                __( 'Charge %d still has invoices', 'racketmanager' ),
                $charge_id
            );
        } else {
            return __( 'Charge still has invoices', 'racketmanager' );
        }
    }
    /**
     * Purchase order unchanged message.
     *
     * @return string Localised message.
     */
    public static function purchase_order_unchanged(): string {
        return __( 'PO not changed', 'racketmanager' );
    }
}
