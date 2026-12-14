<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Notifications;

use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Throwable;

/**
 * Handles sending payment receipt email when a tournament invoice is paid.
 */
final readonly class Send_Tournament_Payment_Receipt_Email_Handler {
    /**
     * Creates the service with its required repositories, mailer, options, and racket manager dependencies.
     *
     * @param Invoice_Repository_Interface    $invoice_repository Repository for invoice persistence and retrieval.
     * @param Tournament_Repository_Interface $tournament_repository Repository for tournament persistence and retrieval.
     * @param Player_Repository_Interface     $player_repository Repository for player persistence and retrieval.
     * @param Charge_Repository_Interface     $charge_repository Repository for charge persistence and retrieval.
     * @param Mailer_Interface                $mailer Mailer used to send outgoing messages.
     * @param Site_Info_Interface             $site_info Site information dependency.
     * @param Template_Renderer_Interface     $template_renderer Template renderer dependency.
     * @param Option_Gateway_Interface        $option_gateway Option gateway dependency.
     */
    public function __construct(
        private Invoice_Repository_Interface $invoice_repository,
        private Tournament_Repository_Interface $tournament_repository,
        private Player_Repository_Interface $player_repository,
        private Charge_Repository_Interface $charge_repository,
        private Mailer_Interface $mailer,
        private Site_Info_Interface $site_info,
        private Template_Renderer_Interface $template_renderer,
        private Option_Gateway_Interface $option_gateway,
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

        $email_subject = $site_name . ' - ' . __( 'Payment Receipt', 'racketmanager' ) . ' - ' . ucfirst( $tournament_name );
        $email_to      = $player->get_fullname() . ' <' . $player->get_email() . '>';

        $template_args = array(
            'email_subject'   => $email_subject,
            'tournament_name' => $tournament_name,
            'tournament_link' => $this->build_tournament_link( $tournament, $tournament_name, $site_url ),
            'action_url'      => $site_url . '/invoice/' . $invoice->get_id() . '/',
            'organisation'    => $site_name,
            'player'          => $player,
            'invoice'         => $invoice,
            'tournament'      => $tournament,
            'from_email'      => $from_email,
            'contact_email'   => $from_email,
        );

        $email_message = $this->template_renderer->render(
            'tournament-payment-receipt',
            $template_args,
            'email'
        );

        $headers = $this->build_headers( $from_email );

        return $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
    }

    /**
     * Resolve a valid player invoice from an invoice ID or instance.
     *
     * Returns null when the invoice cannot be found, is not billed to a player, has no billable ID, or has a non-positive amount.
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
     * @return Player|null Matching player, or null when the identifier is empty, the player is not found, or the player has no email address.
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
     * Uses the invoice charge competition ID as the primary lookup key and falls back
     * to the legacy shortcode lookup when a season is available.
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
     * Resolve the tournament name from the tournament object, invoice charge, or default label.
     *
     * @param object|null $tournament Tournament-like object that may expose a get_name() method or name property.
     * @param Invoice     $invoice Invoice used to resolve the related charge when no tournament name is available.
     *
     * @return string Resolved tournament name.
     *
     * @throws Throwable If the tournament name accessor or charge resolution fails.
     */
    private function get_tournament_name( ?object $tournament, Invoice $invoice ): string {
        if ( is_object( $tournament ) && method_exists( $tournament, 'get_name' ) ) {
            $name = $tournament->get_name();
        } elseif ( isset( $tournament->name ) ) {
            $name = (string) $tournament->name;
        } else {
            $charge = $this->resolve_charge( $invoice );
            if ( isset( $charge?->competition?->name ) ) {
                $name = (string) $charge->competition->name;
            } else {
                $name = __( 'Tournament', 'racketmanager' );
            }
        }

        return $name;
    }

    /**
     * Build an escaped HTML link to a tournament page.
     *
     * @param object|null $tournament Tournament object that may provide a link property.
     * @param string      $tournament_name Tournament name used for the link text and fallback URL path.
     * @param string      $site_url Base site URL to prepend to the tournament path.
     *
     * @return string Escaped HTML anchor element for the tournament.
     */
    private function build_tournament_link( ?object $tournament, string $tournament_name, string $site_url ): string {
        $tournament_link_path = is_object( $tournament ) && isset( $tournament->link )
            ? $tournament->link
            : ( '/tournament/' . rawurlencode( $tournament_name ) . '/' );

        return '<a href="' . esc_url( $site_url . $tournament_link_path ) . '" style="text-decoration: none; color: #006800;">' . esc_html( $tournament_name ) . '</a>';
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
     * Build tournament email headers from sender and billing addresses.
     *
     * @param string $from_email Sender email address used for the tournament secretary header.
     *
     * @return array<int, string> Email header lines.
     */
    private function build_headers( string $from_email ): array {
        $headers     = array();
        $from_header = defined( 'RACKETMANAGER_FROM_EMAIL' ) ? RACKETMANAGER_FROM_EMAIL : 'From: ';
        $cc_header   = defined( 'RACKETMANAGER_CC_EMAIL' ) ? RACKETMANAGER_CC_EMAIL : 'cc: ';

        if ( ! empty( $from_email ) ) {
            $secretary = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $from_email . '>';
            $headers[] = $from_header . $secretary;
            $headers[] = $cc_header . $secretary;
        }

        $billing = $this->option_gateway->get_option( 'racketmanager_billing', array() );
        if ( is_array( $billing ) && ! empty( $billing['billingEmail'] ) ) {
            $billing_email = (string) $billing['billingEmail'];
            if ( empty( $from_email ) || strtolower( $billing_email ) !== strtolower( $from_email ) ) {
                $headers[] = $cc_header . 'Treasurer <' . $billing_email . '>';
            }
        }

        return $headers;
    }
}
