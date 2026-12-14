<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Support\Notification;

use Racketmanager\Application\Mail\Mailer_Interface;

class Fake_Mailer implements Mailer_Interface {
    public function send(
        string|array|null $to,
        ?string $subject,
        ?string $message,
        string|array|null $headers = '',
        ?array $attachments = []
    ): bool {
        $GLOBALS['wp_mail_calls'][] = [
            'to'          => $to,
            'subject'     => $subject,
            'message'     => $message,
            'headers'     => $headers,
            'attachments' => $attachments,
        ];
        return true;
    }
}
