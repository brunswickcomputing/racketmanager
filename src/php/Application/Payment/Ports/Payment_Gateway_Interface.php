<?php
declare(strict_types=1);

namespace Racketmanager\Application\Payment\Ports;

interface Payment_Gateway_Interface {
    /**
     * Create a payment intent.
     *
     * @param array $args Intent arguments.
     * @return Payment_Intent_Result
     */
    public function create_payment_intent( array $args ): Payment_Intent_Result;

    /**
     * Cancel a pending intent. Returns the resulting status: 'canceled', or 'succeeded' / 'processing' when the payment can no longer be cancelled.
     *
     * @param string $intent_id Gateway intent id.
     * @return Payment_Intent_Result
     * @throws \Racketmanager\Application\Finance\Exceptions\Stripe_API_Exception On gateway failure.
     */
    public function cancel_payment_intent( string $intent_id ): Payment_Intent_Result;
}
