<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Events;

use DateTimeImmutable;
use Racketmanager\Domain\Events\Abstract_Domain_Event;

/**
 * Dispatched when a competition or tournament entry form email is to be sent.
 *
 * Deliberate, documented exception to the ids-only event rule (DOM-2, audit P2-8 / APP-10).
 * The message is a scalar snapshot rendered at submission time. Club league/cup entries carry
 * comments, captain and match details that are never persisted, and tournament confirmations use
 * request-time partner and event selections that are not stored either, so the email cannot be
 * rebuilt from ids later without changing it. The snapshot keeps recipient, subject, headers and
 * template output exactly as at submission and needs no request context when sent.
 * Trade-off: the payload holds the recipient name/email (PII) and a body of several KB. If the
 * Action Scheduler args are rejected the queue falls back to WP-Cron and then to a synchronous send.
 */
final readonly class Competition_Entry_Submitted_Event extends Abstract_Domain_Event {

    /**
     * @param string                 $email_to      Recipient.
     * @param string                 $email_subject Subject.
     * @param string                 $email_message Rendered message body.
     * @param array<int, string>     $headers       Email headers.
     * @param DateTimeImmutable|null $occurred_on   Timestamp when event occurred.
     */
    public function __construct(
        public string $email_to,
        public string $email_subject,
        public string $email_message,
        public array $headers = array(),
        ?DateTimeImmutable $occurred_on = null,
    ) {
        parent::__construct( $occurred_on );
    }
}
