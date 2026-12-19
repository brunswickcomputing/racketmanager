<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Notifications;

/**
 * Structural tournament notification payload; the outer layer maps codes to mail text.
 */
final readonly class Tournament_Mail_Request {
    /**
     * @param Tournament_Mail_Subject $subject         Subject code.
     * @param string                  $recipient       Recipient address.
     * @param string                  $template        Email template name.
     * @param string                  $site_name       Site name.
     * @param string|null             $tournament_name Tournament name, or null for the outer-layer fallback.
     * @param string                  $from_email      From address.
     * @param array<string, mixed>    $template_args   Template variables without translated prose.
     * @param string|null             $billing_email   Optional billing address for treasurer CC.
     */
    public function __construct(
        public Tournament_Mail_Subject $subject,
        public string $recipient,
        public string $template,
        public string $site_name,
        public ?string $tournament_name,
        public string $from_email,
        public array $template_args = array(),
        public ?string $billing_email = null,
    ) {}
}
