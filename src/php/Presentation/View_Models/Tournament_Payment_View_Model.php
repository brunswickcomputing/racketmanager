<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\View_Models;

/**
 * Scalar view model for tournament payment and payment-complete templates.
 */
final readonly class Tournament_Payment_View_Model {
    /**
     * @param bool                              $can_render           Whether tournament and player were resolved.
     * @param bool                              $is_complete          Whether this is the payment-complete screen.
     * @param bool                              $has_total            Whether a non-zero total is due.
     * @param bool                              $payment_required     Whether card payment is required.
     * @param float|null                        $total_due            Outstanding amount.
     * @param string                            $total_due_formatted  Formatted outstanding amount.
     * @param string                            $publishable_key      Stripe publishable key.
     * @param string                            $player_id            Player identifier.
     * @param string                            $player_name          Player name.
     * @param string                            $player_email         Player email.
     * @param string                            $player_phone         Player phone.
     * @param string                            $entry_id             Entry identifier.
     * @param string                            $tournament_id        Tournament identifier.
     * @param string                            $invoice_id           Invoice identifier.
     * @param string                            $payment_complete_url Return URL after payment.
     * @param string                            $alert_type           Alert modifier.
     * @param string[]                          $messages             Status messages shown in the payment alert.
     * @param Tournament_Header_View_Model|null $tournament_header  Header view model.
     */
    public function __construct(
        public bool $can_render,
        public bool $is_complete,
        public bool $has_total,
        public bool $payment_required,
        public ?float $total_due,
        public string $total_due_formatted,
        public string $publishable_key,
        public string $player_id,
        public string $player_name,
        public string $player_email,
        public string $player_phone,
        public string $entry_id,
        public string $tournament_id,
        public string $invoice_id,
        public string $payment_complete_url,
        public string $alert_type,
        public array $messages,
        public ?Tournament_Header_View_Model $tournament_header = null,
    ) {
    }
}
