<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

/**
 * Port interface for payments.
 */
interface Payment_Service_Interface {
    /**
     * Create tournament payment request.
     *
     * @param int|null $tournament_id Tournament ID.
     * @param int|null $player_id     Player ID.
     * @param int|null $invoice_id    Invoice ID.
     * @return string
     */
    public function create_tournament_payment_request( ?int $tournament_id, ?int $player_id, ?int $invoice_id ): string;

    /**
     * Get tournament paid total for a player.
     *
     * @param int|null $player_id     Player ID.
     * @param int|null $tournament_id Tournament ID.
     * @return float
     */
    public function get_tournament_paid_total_for_player( ?int $player_id, ?int $tournament_id ): float;

    /**
     * Update payment status.
     *
     * @param string $payment_intent_id Payment intent ID.
     * @param string $status            Payment status.
     * @return void
     */
    public function update_payment( string $payment_intent_id, string $status = 'paid' ): void;
}
