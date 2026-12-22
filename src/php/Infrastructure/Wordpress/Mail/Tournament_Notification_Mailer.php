<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Mail;

use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Application\Tournament\Notifications\Tournament_Mail_Request;
use Racketmanager\Application\Tournament\Notifications\Tournament_Mail_Subject;
use Racketmanager\Application\Tournament\Ports\Tournament_Notification_Mailer_Interface;

/**
 * Maps tournament notification codes to mail text and sends the message.
 */
final readonly class Tournament_Notification_Mailer implements Tournament_Notification_Mailer_Interface {
    /**
     * @param Mailer_Interface            $mailer             Outgoing mailer.
     * @param Template_Renderer_Interface $template_renderer  Email template renderer.
     */
    public function __construct(
        private Mailer_Interface $mailer,
        private Template_Renderer_Interface $template_renderer,
    ) {}

    /**
     * Builds subject, labels and headers, then sends the mail.
     *
     * @param Tournament_Mail_Request $request Structural notification data.
     *
     * @return bool True if the mailer accepted the message.
     */
    public function send( Tournament_Mail_Request $request ): bool {
        $tournament_name = $request->tournament_name ?? __( 'Tournament', 'racketmanager' );
        $email_subject   = $this->subject( $request->subject, $request->site_name, $tournament_name );
        $template_args   = $request->template_args;

        $template_args['email_subject']   = $email_subject;
        $template_args['tournament_name'] = $tournament_name;
        $template_args['organisation']    = $request->site_name;

        if ( array_key_exists( 'player_name', $template_args ) && null === $template_args['player_name'] ) {
            $template_args['player_name'] = __( 'A partner', 'racketmanager' );
        }

        $email_message = $this->template_renderer->render(
            $request->template,
            $template_args,
            'email'
        );

        return $this->mailer->send(
            $request->recipient,
            $email_subject,
            $email_message,
            $this->headers( $request->from_email, $request->billing_email )
        );
    }

    /**
     * Builds the full email subject.
     *
     * @param Tournament_Mail_Subject $subject         Subject code.
     * @param string                  $site_name       Site name.
     * @param string                  $tournament_name Tournament name.
     *
     * @return string
     */
    private function subject( Tournament_Mail_Subject $subject, string $site_name, string $tournament_name ): string {
        return match ( $subject ) {
            Tournament_Mail_Subject::PARTNER_REMOVED  => $site_name . ' - ' . __( 'Tournament Partner Update', 'racketmanager' ) . ' - ' . ucfirst( $tournament_name ),
            Tournament_Mail_Subject::PARTNER_ENTRY    => $site_name . ' - ' . ucfirst( $tournament_name ) . ' ' . __( 'Partner Entry Confirmation', 'racketmanager' ),
            Tournament_Mail_Subject::ENTRY_PENDING    => $site_name . ' - ' . ucfirst( $tournament_name ) . ' ' . __( 'Entry Confirmation Pending', 'racketmanager' ),
            Tournament_Mail_Subject::PAYMENT_REMINDER => $site_name . ' - ' . ucfirst( $tournament_name ) . ' ' . __( 'Payment Reminder', 'racketmanager' ),
            Tournament_Mail_Subject::PAYMENT_RECEIPT  => $site_name . ' - ' . __( 'Payment Receipt', 'racketmanager' ) . ' - ' . ucfirst( $tournament_name ),
            Tournament_Mail_Subject::INVOICE_CANCELLED => $site_name . ' - ' . __( 'Invoice Cancelled', 'racketmanager' ),
        };
    }

    /**
     * Builds From/cc headers for tournament secretary and optional treasurer.
     *
     * @param string      $from_email    Sender email address.
     * @param string|null $billing_email Optional billing address.
     *
     * @return array<int, string>
     */
    private function headers( string $from_email, ?string $billing_email ): array {
        $headers     = array();
        $from_header = defined( 'RACKETMANAGER_FROM_EMAIL' ) ? RACKETMANAGER_FROM_EMAIL : 'From: ';
        $cc_header   = defined( 'RACKETMANAGER_CC_EMAIL' ) ? RACKETMANAGER_CC_EMAIL : 'cc: ';

        if ( ! empty( $from_email ) ) {
            $secretary = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $from_email . '>';
            $headers[] = $from_header . $secretary;
            $headers[] = $cc_header . $secretary;
        }

        if ( ! empty( $billing_email ) && ( empty( $from_email ) || strtolower( $billing_email ) !== strtolower( $from_email ) ) ) {
            $headers[] = $cc_header . 'Treasurer <' . $billing_email . '>';
        }

        return $headers;
    }
}
