<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Notifications;

use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\RacketManager;
use Racketmanager\Domain\Shared\Seo_Slug;

/**
 * Handles sending an email notification when a tournament partner is removed.
 */
final readonly class Send_Tournament_Partner_Removed_Email_Handler {
    /**
     * Injects the dependencies required by the service.
     *
     * @param Tournament_Repository_Interface $tournament_repository Tournament repository dependency.
     * @param Player_Repository_Interface     $player_repository Player repository dependency.
     * @param Mailer_Interface                $mailer Mailer dependency.
     * @param Option_Service                  $option_service Option service dependency.
     * @param RacketManager                   $racketmanager Racket manager dependency.
     *
     * @return void
     */
    public function __construct(
        private Tournament_Repository_Interface $tournament_repository,
        private Player_Repository_Interface $player_repository,
        private Mailer_Interface $mailer,
        private Option_Service $option_service,
        private RacketManager $racketmanager,
    ) {}

    /**
     * Send email notification to removed partner.
     *
     * @param Tournament_Partner_Removed_Event $event Event data.
     *
     * @return bool True if notification sent, false otherwise.
     */
    public function handle( Tournament_Partner_Removed_Event $event ): bool {
        $partner = $this->player_repository->find_by_id( $event->partner_id );
        if ( ! $partner || empty( $partner->get_email() ) ) {
            return false;
        }

        $player      = $this->player_repository->find_by_id( $event->player_id );
        $player_name = $player ? $player->get_fullname() : __( 'A partner', 'racketmanager' );

        $tournament      = $this->tournament_repository->find_by_id( $event->tournament_id );
        $tournament_name = $tournament ? $tournament->get_name() : __( 'Tournament', 'racketmanager' );

        $site_url  = rtrim( $this->racketmanager->site_url, '/' );
        $site_name = $this->racketmanager->site_name;

        $tournament_slug = Seo_Slug::encode( $tournament_name );
        $tournament_link = '<a href="' . esc_url( $site_url . '/tournament/' . $tournament_slug . '/' ) . '" style="text-decoration: none; color: #006800;">' . esc_html( $tournament_name ) . '</a>';
        $action_url      = $site_url . '/entry-form/' . $tournament_slug . '-tournament/';

        $from_email = $this->option_service->get_confirmation_email( 'tournament' );
        if ( empty( $from_email ) ) {
            $from_email = $this->racketmanager->admin_email ?? (string) get_option( 'admin_email' );
        }

        $headers = array();
        if ( ! empty( $from_email ) ) {
            $from_header = defined( 'RACKETMANAGER_FROM_EMAIL' ) ? RACKETMANAGER_FROM_EMAIL : 'From: ';
            $cc_header   = defined( 'RACKETMANAGER_CC_EMAIL' ) ? RACKETMANAGER_CC_EMAIL : 'cc: ';
            $secretary   = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $from_email . '>';
            $headers[]   = $from_header . $secretary;
            $headers[]   = $cc_header . $secretary;
        }

        $email_subject = $site_name . ' - ' . __( 'Tournament Partner Update', 'racketmanager' ) . ' - ' . ucfirst( $tournament_name );
        $email_to      = $partner->get_fullname() . ' <' . $partner->get_email() . '>';

        $tournament_dates = ( $tournament instanceof Tournament && method_exists( $tournament, 'get_dates' ) ) ? $tournament->get_dates() : null;

        $template_args = array(
            'email_subject'    => $email_subject,
            'tournament_name'  => $tournament_name,
            'tournament_link'  => $tournament_link,
            'tournament'       => $tournament,
            'tournament_dates' => $tournament_dates,
            'action_url'       => $action_url,
            'partner_name'     => $partner->get_fullname(),
            'player_name'      => $player_name,
            'event_names'      => $event->event_names,
            'refund_amount'    => $event->refund_amount,
            'remaining_events' => $event->remaining_events,
            'contact_email'    => $from_email,
            'organisation'     => $site_name,
        );

        $email_message = $this->racketmanager->shortcodes->load_template(
            'tournament-partner-removed',
            $template_args,
            'email'
        );

        return $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
    }
}
