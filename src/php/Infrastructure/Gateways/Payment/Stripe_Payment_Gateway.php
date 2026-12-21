<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Gateways\Payment;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Stripe SDK exposes camelCase paymentIntents.

use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Application\Payment\Ports\Payment_Intent_Result;
use Racketmanager\Application\Finance\Exceptions\Stripe_API_Exception;
use Stripe\Exception\ExceptionInterface;
use Stripe\StripeClient;

/**
 * Stripe implementation of the payment gateway port.
 */
class Stripe_Payment_Gateway implements Payment_Gateway_Interface {
    private ?array $billing_options;
    private ?string $api_secret_key;
    /** @var (callable(string): object)|null */
    private $client_factory;

    /**
     * Constructor.
     *
     * @param array|null    $billing_options Billing options.
     * @param string|null   $api_secret_key  Explicit API secret key.
     * @param callable|null $client_factory  Stripe client factory.
     */
    public function __construct(
        ?array $billing_options = null,
        ?string $api_secret_key = null,
        ?callable $client_factory = null
    ) {
        $this->billing_options = $billing_options;
        $this->api_secret_key  = $api_secret_key;
        $this->client_factory  = $client_factory;
    }

    /**
     * Resolve the API secret key.
     *
     * @return string|null
     */
    private function get_api_secret_key(): ?string {
        if ( null !== $this->api_secret_key ) {
            return $this->api_secret_key;
        }

        if ( null !== $this->billing_options ) {
            $billing = $this->billing_options;
            $is_live = $billing['stripe_is_live'] ?? false;
            return $is_live
                ? ( $billing['api_secret_key_live'] ?? null )
                : ( $billing['api_secret_key_test'] ?? null );
        }

        return null;
    }

    /**
     * Create a payment intent.
     *
     * @param array $args Intent arguments.
     * @return Payment_Intent_Result
     * @throws Stripe_API_Exception On gateway failure.
     */
    public function create_payment_intent( array $args ): Payment_Intent_Result {
        if ( ! class_exists( StripeClient::class ) ) {
            throw new Stripe_API_Exception( esc_html__( 'Stripe client is not installed', 'racketmanager' ) );
        }

        $secret_key = $this->get_api_secret_key();
        if ( empty( $secret_key ) ) {
            throw new Stripe_API_Exception( esc_html__( 'Stripe API key is not configured', 'racketmanager' ) );
        }

        try {
            $stripe = $this->client_factory
                ? ( $this->client_factory )( $secret_key )
                : new StripeClient( $secret_key );
            $intent = $stripe->paymentIntents->create( $args );

            return new Payment_Intent_Result(
                id: (string) ( $intent->id ?? '' ),
                client_secret: (string) ( $intent->client_secret ?? '' ),
                status: isset( $intent->status ) ? (string) $intent->status : null,
                amount: isset( $intent->amount ) ? (int) $intent->amount : null,
                currency: isset( $intent->currency ) ? (string) $intent->currency : null,
            );
        } catch ( ExceptionInterface $e ) {
            throw new Stripe_API_Exception( esc_html( $e->getMessage() ) );
        }
    }

    /**
     * Cancel a pending intent; succeeded, processing or canceled intents are returned unchanged.
     *
     * @param string $intent_id Gateway intent id.
     * @return Payment_Intent_Result
     * @throws Stripe_API_Exception On gateway failure.
     */
    public function cancel_payment_intent( string $intent_id ): Payment_Intent_Result {
        if ( ! class_exists( StripeClient::class ) ) {
            throw new Stripe_API_Exception( esc_html__( 'Stripe client is not installed', 'racketmanager' ) );
        }
        $secret_key = $this->get_api_secret_key();
        if ( empty( $secret_key ) ) {
            throw new Stripe_API_Exception( esc_html__( 'Stripe API key is not configured', 'racketmanager' ) );
        }
        try {
            $stripe = $this->client_factory
                ? ( $this->client_factory )( $secret_key )
                : new StripeClient( $secret_key );
            $intent = $stripe->paymentIntents->retrieve( $intent_id );
            if ( ! in_array( (string) ( $intent->status ?? '' ), array( 'succeeded', 'canceled', 'processing' ), true ) ) {
                $intent = $stripe->paymentIntents->cancel( $intent_id );
            }
            return new Payment_Intent_Result(
                id: (string) ( $intent->id ?? $intent_id ),
                client_secret: (string) ( $intent->client_secret ?? '' ),
                status: isset( $intent->status ) ? (string) $intent->status : null,
                amount: isset( $intent->amount ) ? (int) $intent->amount : null,
                currency: isset( $intent->currency ) ? (string) $intent->currency : null,
            );
        } catch ( ExceptionInterface $e ) {
            throw new Stripe_API_Exception( esc_html( $e->getMessage() ) );
        }
    }
}
