<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Settings;

/**
 * Billing settings value object.
 */
final readonly class Billing_Settings {
    /**
     * Constructor.
     *
     * @param string $currency Value.
     * @param bool   $stripe_is_live Value.
     * @param string $secret_key_live Value.
     * @param string $secret_key_test Value.
     * @param string $publishable_key_live Value.
     * @param string $publishable_key_test Value.
     * @param string $endpoint_key_live Value.
     * @param string $endpoint_key_test Value.
     * @param string $billing_email Value.
     * @param string $billing_telephone Value.
     * @param string $billing_address Value.
     * @param string $bank_name Value.
     * @param string $account_number Value.
     * @param string $sort_code Value.
     * @param string $payment_terms Value.
     * @param string $invoice_number Value.
     */
    public function __construct(
        public string $currency = '',
        public bool $stripe_is_live = false,
        public string $secret_key_live = '',
        public string $secret_key_test = '',
        public string $publishable_key_live = '',
        public string $publishable_key_test = '',
        public string $endpoint_key_live = '',
        public string $endpoint_key_test = '',
        public string $billing_email = '',
        public string $billing_telephone = '',
        public string $billing_address = '',
        public string $bank_name = '',
        public string $account_number = '',
        public string $sort_code = '',
        public string $payment_terms = '',
        public string $invoice_number = ''
    ) {
    }

    /**
     * Active Stripe secret key for the current mode.
     */
    public function secret_key(): string {
        return $this->stripe_is_live ? $this->secret_key_live : $this->secret_key_test;
    }
}
