<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Gateways\Mail;

use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\Logger_Interface;

/**
 * Sends mail through wp_mail(), logging failures without exposing addresses or body.
 */
class Wp_Mailer implements Mailer_Interface {
    /**
     * Constructor.
     *
     * @param Logger_Interface $logger Logger.
     */
    public function __construct( private readonly Logger_Interface $logger ) {
    }

    /**
     * Send an email.
     *
     * @param string|array|null $to          Recipient(s).
     * @param string|null       $subject     Subject.
     * @param string|null       $message     Message.
     * @param string|array|null $headers     Headers.
     * @param array|null        $attachments Attachments.
     * @return bool
     */
    public function send(
        string|array|null $to,
        ?string $subject,
        ?string $message,
        string|array|null $headers = '',
        ?array $attachments = []
    ): bool {
        if ( empty( $to ) || null === $subject || null === $message ) {
            $this->logger->error(
                'Mail not sent: missing recipient, subject or message',
                array(
                    'recipient_empty'       => empty( $to ),
                    'recipient_has_address' => $this->has_address( $to ),
                    'subject_null'          => null === $subject,
                    'message_null'          => null === $message,
                )
            );
            return false;
        }

        if ( '' === trim( $subject ) ) {
            $this->logger->error( 'Mail subject is empty', array( 'subject_empty' => true ) );
        }

        $failure = null;
        $capture = static function ( $error ) use ( &$failure ): void {
            $failure = $error;
        };
        $hooked  = function_exists( 'add_action' );
        if ( $hooked ) {
            add_action( 'wp_mail_failed', $capture );
        }
        try {
            $sent = (bool) wp_mail( $to, $subject, $message, $headers ?? '', $attachments ?? array() );
        } finally {
            if ( $hooked && function_exists( 'remove_action' ) ) {
                remove_action( 'wp_mail_failed', $capture );
            }
        }

        if ( ! $sent ) {
            $context = array(
                'subject'               => $subject,
                'recipient_count'       => is_array( $to ) ? count( $to ) : 1,
                'recipient_has_address' => $this->has_address( $to ),
            );
            if ( is_object( $failure ) && method_exists( $failure, 'get_error_message' ) ) {
                $context['error'] = (string) preg_replace( '/[^\s<>"\'(),;:]+@[^\s<>"\'(),;:]*/', '[redacted]', (string) $failure->get_error_message() );
            }
            $this->logger->error( 'wp_mail returned false', $context );
        }

        return $sent;
    }

    /**
     * Whether any recipient contains an email-like address (e.g. not "Name <>").
     *
     * @param string|array|null $to Recipient(s).
     * @return bool
     */
    private function has_address( string|array|null $to ): bool {
        foreach ( (array) $to as $recipient ) {
            if ( 1 === preg_match( '/[^\s<>]+@[^\s<>]+/', (string) $recipient ) ) {
                return true;
            }
        }
        return false;
    }
}
