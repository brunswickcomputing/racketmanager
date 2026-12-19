<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Notifications;

use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Notification_Mailer_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;

/**
 * Sends a tournament pending-entry confirmation email.
 */
final readonly class Send_Tournament_Pending_Entry_Email_Handler {
    /**
     * @param Tournament_Repository_Interface          $tournament_repository Tournament lookup.
     * @param Player_Repository_Interface              $player_repository     Player lookup.
     * @param Site_Info_Interface                      $site_info             Site URLs and sender addresses.
     * @param Tournament_Notification_Mailer_Interface $notification_mailer   Outgoing tournament mail adapter.
     */
    public function __construct(
        private Tournament_Repository_Interface $tournament_repository,
        private Player_Repository_Interface $player_repository,
        private Site_Info_Interface $site_info,
        private Tournament_Notification_Mailer_Interface $notification_mailer,
    ) {}

    /**
     * Sends the pending-entry confirmation email.
     *
     * @param int         $tournament_id Tournament identifier.
     * @param int         $player_id     Player identifier.
     * @param string|null $partner_name  Optional partner display name.
     *
     * @return bool True if the mailer accepted the message.
     */
    public function handle( int $tournament_id, int $player_id, ?string $partner_name = null ): bool {
        $player = $this->player_repository->find_by_id( $player_id );
        if ( ! $player || empty( $player->get_email() ) ) {
            return false;
        }

        $tournament      = $this->tournament_repository->find_by_id( $tournament_id );
        $tournament_name = $tournament ? $tournament->get_name() : null;

        $site_url  = rtrim( $this->site_info->get_site_url(), '/' );
        $site_name = $this->site_info->get_site_name();

        $tournament_slug = Seo_Slug::encode( $tournament_name ?? 'tournament' );
        $tournament_url  = $site_url . '/tournament/' . $tournament_slug . '/';
        $action_url      = $site_url . '/entry-form/' . $tournament_slug . '-tournament/';

        $from_email = $this->site_info->get_confirmation_email( 'tournament' );
        if ( empty( $from_email ) ) {
            $from_email = $this->site_info->get_admin_email();
        }

        $email_to = $player->get_fullname() . ' <' . $player->get_email() . '>';
        $subject  = ! empty( $partner_name )
            ? Tournament_Mail_Subject::PARTNER_ENTRY
            : Tournament_Mail_Subject::ENTRY_PENDING;

        return $this->notification_mailer->send(
            new Tournament_Mail_Request(
                subject: $subject,
                recipient: $email_to,
                template: 'tournament-entry-pending',
                site_name: $site_name,
                tournament_name: $tournament_name,
                from_email: $from_email,
                template_args: array(
                    'tournament_url' => $tournament_url,
                    'action_url'     => $action_url,
                    'organisation'   => $site_name,
                    'player'         => $player,
                    'tournament'     => $tournament,
                    'partner_name'   => $partner_name ?? '',
                    'from_email'     => $from_email,
                    'contact_email'  => $from_email,
                ),
            )
        );
    }
}
