<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Notifications;

use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Application\Tournament\Notifications\Tournament_Mail_Request;
use Racketmanager\Application\Tournament\Notifications\Tournament_Mail_Subject;
use Racketmanager\Application\Tournament\Ports\Tournament_Notification_Mailer_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Cancelled_Event;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;

/**
 * Emails the player when an invoice billed to them is cancelled.
 */
final readonly class Send_Invoice_Cancelled_Email_Handler {
    /**
     * @param Player_Repository_Interface              $player_repository   Player lookup.
     * @param Site_Info_Interface                      $site_info           Site info and sender addresses.
     * @param Tournament_Notification_Mailer_Interface $notification_mailer Outgoing mail adapter.
     */
    public function __construct(
        private Player_Repository_Interface $player_repository,
        private Site_Info_Interface $site_info,
        private Tournament_Notification_Mailer_Interface $notification_mailer,
    ) {}

    /**
     * Sends the cancellation notification; club invoices and players without an email are skipped.
     *
     * @param Invoice_Cancelled_Event $event Cancelled event.
     * @return bool True if the mailer accepted the message.
     */
    public function handle( Invoice_Cancelled_Event $event ): bool {
        if ( 'player' !== $event->billable_type ) {
            return false;
        }
        $player = $this->player_repository->find_by_id( $event->billable_id );
        if ( ! $player || empty( $player->get_email() ) ) {
            return false;
        }
        $from_email = $this->site_info->get_confirmation_email( 'tournament' );
        if ( empty( $from_email ) ) {
            $from_email = $this->site_info->get_admin_email();
        }
        $site_name = $this->site_info->get_site_name();

        return $this->notification_mailer->send(
            new Tournament_Mail_Request(
                subject: Tournament_Mail_Subject::INVOICE_CANCELLED,
                recipient: $player->get_fullname() . ' <' . $player->get_email() . '>',
                template: 'invoice-cancelled',
                site_name: $site_name,
                tournament_name: null,
                from_email: $from_email,
                template_args: array(
                    'player_name'    => $player->get_fullname(),
                    'invoice_number' => $event->invoice_number,
                    'reason'         => $event->reason,
                    'contact_email'  => $from_email,
                ),
            )
        );
    }
}
