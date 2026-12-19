<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Notifications;

use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Notification_Mailer_Interface;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Throwable;

/**
 * Handles sending payment receipt email when a tournament invoice is paid.
 */
final readonly class Send_Tournament_Payment_Receipt_Email_Handler {
    /**
     * @param Invoice_Repository_Interface             $invoice_repository    Invoice lookup.
     * @param Tournament_Repository_Interface          $tournament_repository Tournament lookup.
     * @param Player_Repository_Interface              $player_repository     Player lookup.
     * @param Charge_Repository_Interface              $charge_repository     Charge lookup.
     * @param Site_Info_Interface                      $site_info             Site URLs and sender addresses.
     * @param Option_Gateway_Interface                 $option_gateway        Billing option lookup.
     * @param Tournament_Notification_Mailer_Interface $notification_mailer   Outgoing tournament mail adapter.
     */
    public function __construct(
        private Invoice_Repository_Interface $invoice_repository,
        private Tournament_Repository_Interface $tournament_repository,
        private Player_Repository_Interface $player_repository,
        private Charge_Repository_Interface $charge_repository,
        private Site_Info_Interface $site_info,
        private Option_Gateway_Interface $option_gateway,
        private Tournament_Notification_Mailer_Interface $notification_mailer,
    ) {}

    /**
     * Send payment receipt email for given invoice.
     *
     * @param int|Invoice $invoice Invoice identifier or entity.
     *
     * @return bool True if receipt sent, false otherwise.
     * @throws Throwable When sending the email fails.
     */
    public function handle( int|Invoice $invoice ): bool {
        $invoice    = $this->resolve_invoice( $invoice );
        $player     = $invoice ? $this->resolve_player( $invoice->get_billable_id() ) : null;
        $tournament = $invoice ? $this->resolve_tournament( $invoice ) : null;

        if ( ! $invoice || ! $player || ( ! $tournament && ! $this->is_tournament_charge( $invoice ) ) ) {
            return false;
        }
        $tournament_name = $this->get_tournament_name( $tournament, $invoice );
        $site_url        = rtrim( $this->site_info->get_site_url(), '/' );
        $site_name       = $this->site_info->get_site_name();
        $from_email      = $this->resolve_from_email();
        $email_to        = $player->get_fullname() . ' <' . $player->get_email() . '>';

        return $this->notification_mailer->send(
            new Tournament_Mail_Request(
                subject: Tournament_Mail_Subject::PAYMENT_RECEIPT,
                recipient: $email_to,
                template: 'tournament-payment-receipt',
                site_name: $site_name,
                tournament_name: $tournament_name,
                from_email: $from_email,
                template_args: array(
                    'tournament_url' => $this->build_tournament_url( $tournament, $tournament_name, $site_url ),
                    'action_url'     => $site_url . '/invoice/' . $invoice->get_id() . '/',
                    'organisation'   => $site_name,
                    'player'         => $player,
                    'invoice'        => $invoice,
                    'tournament'     => $tournament,
                    'from_email'     => $from_email,
                    'contact_email'  => $from_email,
                ),
                billing_email: $this->resolve_billing_email(),
            )
        );
    }

    /**
     * Resolve a valid player invoice from an invoice ID or instance.
     *
     * @param int|Invoice $invoice Invoice ID or invoice instance to resolve.
     *
     * @return Invoice|null The resolved valid player invoice, or null when it is missing or ineligible.
     */
    private function resolve_invoice( int|Invoice $invoice ): ?Invoice {
        if ( is_int( $invoice ) ) {
            $invoice = $this->invoice_repository->find_by_id( $invoice );
        }

        if (
            ! $invoice instanceof Invoice
            || 'player' !== $invoice->get_billable_type()
            || empty( $invoice->get_billable_id() )
            || (float) ( $invoice->get_amount() ?? 0 ) <= 0
        ) {
            return null;
        }

        return $invoice;
    }

    /**
     * Resolve a player with a valid email address from the given identifier.
     *
     * @param mixed $player_id Player identifier to resolve.
     *
     * @return Player|null Matching player, or null when missing or without email.
     */
    private function resolve_player( mixed $player_id ): ?Player {
        if ( empty( $player_id ) ) {
            return null;
        }

        $player = $this->player_repository->find_by_id( (int) $player_id );
        if ( ! $player || empty( $player->get_email() ) ) {
            return null;
        }

        return $player;
    }

    /**
     * Resolve the tournament associated with an invoice.
     *
     * @param Invoice $invoice Invoice whose related tournament should be resolved.
     *
     * @return object|null Resolved tournament object, or null when no tournament can be found.
     * @throws Throwable If charge resolution or tournament lookup fails.
     */
    private function resolve_tournament( Invoice $invoice ): ?object {
        $charge         = $this->resolve_charge( $invoice );
        $competition_id = $charge?->competition_id ?? null;
        $season         = $charge?->season ?? null;

        if ( empty( $competition_id ) ) {
            return null;
        }

        $tournament = $this->tournament_repository->find_by_id( (int) $competition_id );
        if ( ! $tournament && ! empty( $season ) ) {
            $tournament = $this->tournament_repository->find_by_id( $competition_id . ',' . $season, 'shortcode' );
        }

        return is_object( $tournament ) ? $tournament : null;
    }

    /**
     * Determine whether the invoice charge belongs to a tournament competition.
     *
     * @param Invoice $invoice Invoice to inspect.
     *
     * @return bool True when the resolved charge is associated with a tournament competition.
     *
     * @throws Throwable If resolving the invoice charge fails.
     */
    private function is_tournament_charge( Invoice $invoice ): bool {
        $charge = $this->resolve_charge( $invoice );
        return 'tournament' === ( $charge?->competition?->type ?? null );
    }

    /**
     * Resolve the charge object for an invoice, falling back to a charge lookup by ID.
     *
     * @param Invoice $invoice Invoice whose charge should be resolved.
     *
     * @return object|null Resolved charge object, or null when no valid charge is available.
     */
    private function resolve_charge( Invoice $invoice ): ?object {
        $charge = $invoice->get_charge();
        if ( ! $charge && $invoice->get_charge_id() ) {
            $charge = $this->charge_repository->find_by_id( $invoice->get_charge_id() );
        }

        return is_object( $charge ) ? $charge : null;
    }

    /**
     * Resolve the tournament name, or null when the outer layer should apply the fallback.
     *
     * @param object|null $tournament Tournament-like object that may expose a get_name() method or name property.
     * @param Invoice     $invoice    Invoice used to resolve the related charge when no tournament name is available.
     *
     * @return string|null
     *
     * @throws Throwable If the tournament name accessor or charge resolution fails.
     */
    private function get_tournament_name( ?object $tournament, Invoice $invoice ): ?string {
        if ( is_object( $tournament ) && method_exists( $tournament, 'get_name' ) ) {
            return $tournament->get_name();
        }

        if ( isset( $tournament->name ) ) {
            return (string) $tournament->name;
        }

        $charge = $this->resolve_charge( $invoice );
        if ( isset( $charge?->competition?->name ) ) {
            return (string) $charge->competition->name;
        }

        return null;
    }

    /**
     * Build a raw tournament URL.
     *
     * @param object|null $tournament      Tournament object that may provide a link property.
     * @param string|null $tournament_name Tournament name used for the fallback URL path.
     * @param string      $site_url        Base site URL to prepend to the tournament path.
     *
     * @return string Raw tournament URL.
     */
    private function build_tournament_url( ?object $tournament, ?string $tournament_name, string $site_url ): string {
        $tournament_link_path = is_object( $tournament ) && isset( $tournament->link )
            ? $tournament->link
            : ( '/tournament/' . rawurlencode( $tournament_name ?? 'tournament' ) . '/' );

        return $site_url . $tournament_link_path;
    }

    /**
     * Resolve from-email address for tournament communications.
     */
    private function resolve_from_email(): string {
        $from_email = $this->site_info->get_confirmation_email( 'tournament' );
        if ( empty( $from_email ) ) {
            $from_email = $this->site_info->get_admin_email();
        }

        return $from_email;
    }

    /**
     * Reads the billing email from options.
     *
     * @return string|null
     */
    private function resolve_billing_email(): ?string {
        $billing = $this->option_gateway->get_option( 'racketmanager_billing', array() );
        if ( is_array( $billing ) && ! empty( $billing['billingEmail'] ) ) {
            return (string) $billing['billingEmail'];
        }

        return null;
    }
}
