<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Application\Tournament\Notifications\Tournament_Mail_Request;

/**
 * Sends a tournament notification from a structural request.
 */
interface Tournament_Notification_Mailer_Interface {
    /**
     * Builds and sends the notification mail.
     *
     * @param Tournament_Mail_Request $request Structural notification data.
     *
     * @return bool True if the mailer accepted the message.
     */
    public function send( Tournament_Mail_Request $request ): bool;
}
