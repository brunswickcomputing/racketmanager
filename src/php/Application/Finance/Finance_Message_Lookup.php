<?php
declare( strict_types=1 );

/**
 * Message lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Finance;

/**
 * Provides localised finance-related user message lookup by error code.
 */
final class Finance_Message_Lookup {
    public static function invoice_not_found( ?int $invoice_id = null ): string {
        if ( $invoice_id ) {
            return sprintf( __( 'Invoice with ID %s not found', 'racketmanager' ), $invoice_id );
        } else {
            return __( 'Invoice not found', 'racketmanager' );
        }
    }
    public static function charge_deleted( ?int $charge_id = null ): string {
        if ( $charge_id ) {
            return sprintf( __( 'Charge %d deleted', 'racketmanager' ), $charge_id );
        } else {
            return __( 'Charge deleted', 'racketmanager' );
        }
    }

    public static function charge_not_deleted( ?int $charge_id = null ): string {
        if ( $charge_id ) {
            return sprintf( __( 'Charge %d not deleted', 'racketmanager' ), $charge_id );
        } else {
            return __( 'Charge not deleted', 'racketmanager' );
        }
    }
    public static function charge_not_found( ?int $charge_id = null ): string {
        if ( $charge_id ) {
            return sprintf( __( 'Charge %d not found', 'racketmanager' ), $charge_id );
        } else {
            return __( 'Charge not found', 'racketmanager' );
        }
    }
    public static function no_updates(): string {
        return __( 'No updates', 'racketmanager' );
    }
    public static function invalid_parameter( string $status ): string {
        return sprintf( __( 'Status %s is an invalid value', 'racketmanager' ), $status );
    }
    public static function charge_has_invoices( ?int $charge_id = null ): string {
        if ( $charge_id ) {
            return sprintf( __( 'Charge %d still has invoices', 'racketmanager' ), $charge_id );
        } else {
            return __( 'Charge still has invoices', 'racketmanager' );
        }
    }
    public static function purchase_order_unchanged(): string {
        return __( 'PO not changed', 'racketmanager' );
    }
}
