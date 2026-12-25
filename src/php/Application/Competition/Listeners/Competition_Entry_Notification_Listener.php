<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Listeners;

use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Ports\Logger_Interface;
use Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Events\Domain_Event_Interface;

/**
 * Listener sending entry form emails.
 *
 * Invoking queues the event; handle() performs the send.
 */
final readonly class Competition_Entry_Notification_Listener {

    /**
     * @param Mailer_Interface                        $mailer Mailer port.
     * @param Logger_Interface                        $logger Logger port.
     * @param Async_Domain_Event_Queue_Interface|null $queue  Optional async queue.
     */
    public function __construct(
        private Mailer_Interface $mailer,
        private Logger_Interface $logger,
        private ?Async_Domain_Event_Queue_Interface $queue = null,
    ) {
    }

    /**
     * Queue (or directly handle) the event.
     *
     * @param Domain_Event_Interface $event Event.
     * @return void
     */
    public function __invoke( Domain_Event_Interface $event ): void {
        if ( null !== $this->queue ) {
            $this->queue->enqueue( $event );
            return;
        }
        $this->handle( $event );
    }

    /**
     * Send the entry form email.
     *
     * @param Domain_Event_Interface $event Event.
     * @return void
     */
    public function handle( Domain_Event_Interface $event ): void {
        if ( ! $event instanceof Competition_Entry_Submitted_Event ) {
            return;
        }
        $sent = $this->mailer->send( $event->email_to, $event->email_subject, $event->email_message, $event->headers );
        if ( ! $sent ) {
            $this->logger->error(
                'Competition entry email not sent',
                array(
                    'event'                 => $event::class,
                    'subject'               => $event->email_subject,
                    'recipient_empty'       => empty( $event->email_to ),
                    'recipient_has_address' => 1 === preg_match( '/[^\s<>]+@[^\s<>]+/', (string) $event->email_to ),
                )
            );
        }
    }
}
