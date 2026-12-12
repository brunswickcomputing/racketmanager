<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Notifications;

use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Domain\Shared\Seo_Slug;

/**
 * Handles sending unpaid entry reminder emails for a tournament.
 */
final readonly class Send_Tournament_Unpaid_Entry_Email_Handler {
    /**
     * Initialises the service with the required repository and infrastructure dependencies.
     *
     * @param Tournament_Repository_Interface $tournament_repository Repository for tournament data access.
     * @param Player_Repository_Interface     $player_repository Repository for player data access.
     * @param Mailer_Interface                $mailer Mailer used to send notifications.
     * @param Site_Info_Interface             $site_info Site information dependency.
     * @param Template_Renderer_Interface     $template_renderer Template renderer dependency.
     *
     * @return void
     */
    public function __construct(
        private Tournament_Repository_Interface $tournament_repository,
        private Player_Repository_Interface $player_repository,
        private Mailer_Interface $mailer,
        private Site_Info_Interface $site_info,
        private Template_Renderer_Interface $template_renderer,
    ) {}

    /**
     * Send unpaid entry payment reminder to a player.
     *
     * @param int $tournament_id Tournament identifier.
     * @param int $player_id     Player identifier to receive email.
     *
     * @return bool True if notification sent, false otherwise.
     */
    public function handle( int $tournament_id, int $player_id ): bool {
        $player = $this->player_repository->find_by_id( $player_id );
        if ( ! $player || empty( $player->get_email() ) ) {
            return false;
        }

        $tournament      = $this->tournament_repository->find_by_id( $tournament_id );
        $tournament_name = $tournament ? $tournament->get_name() : __( 'Tournament', 'racketmanager' );

        $site_url  = rtrim( $this->site_info->get_site_url(), '/' );
        $site_name = $this->site_info->get_site_name();

        $tournament_slug = Seo_Slug::encode( $tournament_name );
        $tournament_link = '<a href="' . esc_url( $site_url . '/tournament/' . $tournament_slug . '/' ) . '" style="text-decoration: none; color: #006800;">' . esc_html( $tournament_name ) . '</a>';
        $action_url      = $site_url . '/entry-form/' . $tournament_slug . '-tournament/payment/';

        $from_email = $this->site_info->get_confirmation_email( 'tournament' );
        if ( empty( $from_email ) ) {
            $from_email = $this->site_info->get_admin_email();
        }

        $headers = array();
        if ( ! empty( $from_email ) ) {
            $from_header = defined( 'RACKETMANAGER_FROM_EMAIL' ) ? RACKETMANAGER_FROM_EMAIL : 'From: ';
            $cc_header   = defined( 'RACKETMANAGER_CC_EMAIL' ) ? RACKETMANAGER_CC_EMAIL : 'cc: ';
            $secretary   = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $from_email . '>';
            $headers[]   = $from_header . $secretary;
            $headers[]   = $cc_header . $secretary;
        }

        $email_subject = $site_name . ' - ' . ucfirst( $tournament_name ) . ' ' . __( 'Payment Reminder', 'racketmanager' );
        $email_to      = $player->get_fullname() . ' <' . $player->get_email() . '>';

        $template_args = array(
            'email_subject'   => $email_subject,
            'tournament_name' => $tournament_name,
            'tournament_link' => $tournament_link,
            'action_url'      => $action_url,
            'organisation'    => $site_name,
            'player'          => $player,
            'tournament'      => $tournament,
            'from_email'      => $from_email,
            'contact_email'   => $from_email,
        );

        $email_message = $this->template_renderer->render(
            'tournament-entry-unpaid',
            $template_args,
            'email'
        );

        return $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
    }
}
