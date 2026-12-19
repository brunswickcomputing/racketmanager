<?php
/**
 * Stripe_Settings API: stripe class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Stripe_Settings
 */

namespace Racketmanager;

/**
 * Class to implement the Stripe_Settings object
 */
final class Stripe_Settings {

    /**
     * Currency
     *
     * @var string|null
     */
    public ?string $currency;
    /**
     * Is live indicator
     *
     * @var boolean
     */
    public bool $is_live = false;
    /**
     * Api_publishable_key
     *
     * @var string|null
     */
    public ?string $api_publishable_key;
    /**
     * Api_secret_key
     *
     * @var string|null
     */
    public ?string $api_secret_key;
    /**
     * Api endpoint secret
     *
     * @var string|null
     */
    public ?string $api_endpoint_key;
    /**
     * Constructor
     */
    public function __construct() {
        global $racketmanager;
        $billing = $racketmanager->get_options( 'billing' );
        if ( $billing ) {
            $this->currency = $billing['billingCurrency'] ?? null;
            $this->is_live  = $billing['stripe_is_live'] ?? false;
            if ( $this->is_live ) {
                $this->api_publishable_key = $billing['api_publishable_key_live'] ?? null;
                $this->api_secret_key      = $billing['api_secret_key_live'] ?? null;
                $this->api_endpoint_key    = $billing['api_endpoint_key_live'] ?? null;
            } else {
                $this->api_publishable_key = $billing['api_publishable_key_test'] ?? null;
                $this->api_secret_key      = $billing['api_secret_key_test'] ?? null;
                $this->api_endpoint_key    = $billing['api_endpoint_key_test'] ?? null;
            }
        }
    }
    /**
     * Update payment status
     *
     * @param string $payment_ref paymentIntent id.
     * @param string|null $status payment status defaults to paid.
     * @return void
     */
    public function update_payment(string $payment_ref, ?string $status = 'paid' ): void {
        global $racketmanager;
        $status   = $status ?: 'paid';
        $invoices = $racketmanager->get_invoices( array( 'reference' => $payment_ref ) );
        if ( 1 === count( $invoices ) ) {
            $invoice = $invoices[0];
            if ( $status !== $invoice->status ) {
                if ( 'cancelled' === $invoice->status ) {
                    if ( 'paid' === $status ) {
                        $existing = $invoice->details ?? null;
                        if ( is_string( $existing ) ) {
                            $existing = json_decode( $existing );
                        }
                        $details = is_object( $existing ) ? clone $existing : new \stdClass();
                        $details->paid_after_cancellation = gmdate( 'Y-m-d H:i:s' );
                        $invoice->set_details( $details );
                        $invoice->set_status( 'paid', true );
                        if ( empty( $invoice->payment_reference ) || $payment_ref !== $invoice->payment_reference ) {
                            $invoice->set_payment_reference( $payment_ref );
                        }
                    }
                } else {
                    $invoice->set_status( $status );
                }
            }
        }
    }
}
