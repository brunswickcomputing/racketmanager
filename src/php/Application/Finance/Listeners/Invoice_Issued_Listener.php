<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Finance\Listeners;

use Racketmanager\Application\Ports\Event_Dispatcher_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Issued_Event;

/**
 * Listener for Invoice_Issued_Event.
 *
 * Provides a decoupled hook for audit logging and asynchronous invoice notifications.
 */
final class Invoice_Issued_Listener {
    /**
     * Constructor.
     *
     * @param Event_Dispatcher_Interface $events Event dispatcher.
     */
    public function __construct( private readonly Event_Dispatcher_Interface $events ) {}

    /**
     * Handle the event.
     *
     * @param Invoice_Issued_Event $event Issued invoice event.
     * @return void
     */
    public function __invoke( Invoice_Issued_Event $event ): void {
        $this->events->dispatch_action(
            'racketmanager_invoice_issued',
            $event->invoice_id,
            $event->invoice_number,
            $event->billable_id,
            $event->billable_type,
            $event->amount,
            $event->currency
        );
    }
}
