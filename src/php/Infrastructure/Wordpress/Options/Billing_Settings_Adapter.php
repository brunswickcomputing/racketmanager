<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Options;

use Racketmanager\Application\Ports\Billing_Settings_Interface;
use Racketmanager\Application\Settings\Billing_Settings;

/**
 * Billing Settings Adapter.
 */
final readonly class Billing_Settings_Adapter implements Billing_Settings_Interface {
    /**
     * Constructor.
     *
     * @param Racketmanager_Option_Reader $reader Value.
     */
    public function __construct( private Racketmanager_Option_Reader $reader ) {
    }

    /**
     * Billing.
     *
     * @return Billing_Settings
     */
    public function billing(): Billing_Settings {
        $s = $this->reader->section( 'billing' );
        $r = Racketmanager_Option_Reader::class;
        return new Billing_Settings(
            $r::str( $s, 'billingCurrency' ),
            $r::flag( $s, 'stripe_is_live' ),
            $r::str( $s, 'api_secret_key_live' ),
            $r::str( $s, 'api_secret_key_test' ),
            $r::str( $s, 'api_publishable_key_live' ),
            $r::str( $s, 'api_publishable_key_test' ),
            $r::str( $s, 'api_endpoint_key_live' ),
            $r::str( $s, 'api_endpoint_key_test' ),
            $r::str( $s, 'billingEmail' ),
            $r::str( $s, 'billingTelephone' ),
            $r::str( $s, 'billingAddress' ),
            $r::str( $s, 'bankName' ),
            $r::str( $s, 'accountNumber' ),
            $r::str( $s, 'sortCode' ),
            $r::str( $s, 'paymentTerms' ),
            $r::str( $s, 'invoiceNumber' )
        );
    }
}
