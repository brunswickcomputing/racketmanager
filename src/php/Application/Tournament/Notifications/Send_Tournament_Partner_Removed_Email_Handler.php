<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Notifications;

use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Notification_Mailer_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Sends an email notifying a partner that they have been removed from a tournament entry.
 */
final readonly class Send_Tournament_Partner_Removed_Email_Handler {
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
     * Sends the partner-removed notification.
     *
     * @param Tournament_Partner_Removed_Event $event Partner-removed event.
     *
     * @return bool True if the mailer accepted the message.
     */
    public function handle( Tournament_Partner_Removed_Event $event ): bool {
        $partner = $this->player_repository->find_by_id( $event->partner_id );
        if ( ! $partner || empty( $partner->get_email() ) ) {
            return false;
        }

        $player      = $this->player_repository->find_by_id( $event->player_id );
        $player_name = $player ? $player->get_fullname() : null;

        $tournament      = $this->tournament_repository->find_by_id( $event->tournament_id );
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

        $email_to = $partner->get_fullname() . ' <' . $partner->get_email() . '>';

        $tournament_dates = ( $tournament instanceof Tournament && method_exists( $tournament, 'get_dates' ) ) ? $tournament->get_dates() : null;

        return $this->notification_mailer->send(
            new Tournament_Mail_Request(
                subject: Tournament_Mail_Subject::PARTNER_REMOVED,
                recipient: $email_to,
                template: 'tournament-partner-removed',
                site_name: $site_name,
                tournament_name: $tournament_name,
                from_email: $from_email,
                template_args: array(
                    'tournament_url'   => $tournament_url,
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
                ),
            )
        );
    }
}
