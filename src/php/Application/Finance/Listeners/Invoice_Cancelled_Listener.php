<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Listeners;

use Racketmanager\Application\Finance\Notifications\Send_Invoice_Cancelled_Email_Handler;
use Racketmanager\Application\Ports\Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Cancelled_Event;

/**
 * Listener for Invoice_Cancelled_Event: sends the cancellation email and fires the WordPress action.
 */
final readonly class Invoice_Cancelled_Listener {
    /**
     * @param Event_Dispatcher_Interface              $events  Event dispatcher.
     * @param Send_Invoice_Cancelled_Email_Handler    $handler Cancellation email handler.
     * @param Async_Domain_Event_Queue_Interface|null $queue   Optional background queue.
     */
    public function __construct(
        private Event_Dispatcher_Interface $events,
        private Send_Invoice_Cancelled_Email_Handler $handler,
        private ?Async_Domain_Event_Queue_Interface $queue = null,
    ) {}

    /**
     * Handle the event.
     *
     * @param Invoice_Cancelled_Event $event Cancelled event.
     * @return void
     */
    public function __invoke( Invoice_Cancelled_Event $event ): void {
        if ( null !== $this->queue ) {
            $this->queue->enqueue( $event );
        } else {
            $this->handler->handle( $event );
        }
        $this->events->dispatch_action(
            'racketmanager_invoice_cancelled',
            $event->invoice_id,
            $event->invoice_number,
            $event->billable_id,
            $event->billable_type,
            $event->reason
        );
    }
}
