<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Listeners;

use Racketmanager\Application\Ports\Event_Dispatcher_Interface;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Partner_Removed_Email_Handler;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;

/**
 * Listener for Tournament_Partner_Removed_Event.
 *
 * Dispatches the partner removed email notification (synchronously or asynchronously) and fires the legacy WordPress action hook.
 */
final readonly class Tournament_Partner_Removed_Listener {
    /**
     * Initialises the object with the tournament partner removal email handler.
     *
     * @param Event_Dispatcher_Interface                    $events Event dispatcher.
     * @param Send_Tournament_Partner_Removed_Email_Handler $handler Handles tournament partner removal email delivery.
     * @param Async_Domain_Event_Queue_Interface|null       $queue   Optional background event queue.
     *
     * @return void
     */
    public function __construct(
        private Event_Dispatcher_Interface $events,
        private Send_Tournament_Partner_Removed_Email_Handler $handler,
        private ?Async_Domain_Event_Queue_Interface $queue = null,
    ) {}

    /**
     * Handle the event.
     *
     * @param Tournament_Partner_Removed_Event $event Partner removed event.
     * @return void
     */
    public function __invoke( Tournament_Partner_Removed_Event $event ): void {
        if ( null !== $this->queue ) {
            $this->queue->enqueue( $event );
        } else {
            $this->handler->handle( $event );
        }

        $this->events->dispatch_action(
            'racketmanager_tournament_partner_removed',
            $event->tournament_id,
            $event->player_id,
            $event->partner_id,
            $event->event_names,
            $event->refund_amount
        );
    }
}
