<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Listeners;

use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Partner_Removed_Email_Handler;
use Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event;

/**
 * Listener for Tournament_Partner_Removed_Event.
 *
 * Dispatches the partner removed email notification and fires the legacy WordPress action hook.
 */
final readonly class Tournament_Partner_Removed_Listener {
    /**
     * Initialises the object with the tournament partner removal email handler.
     *
     * @param Send_Tournament_Partner_Removed_Email_Handler $handler Handles tournament partner removal email delivery.
     *
     * @return void
     */
    public function __construct(
        private Send_Tournament_Partner_Removed_Email_Handler $handler,
    ) {}

    /**
     * Handle the event.
     *
     * @param Tournament_Partner_Removed_Event $event Partner removed event.
     * @return void
     */
    public function __invoke( Tournament_Partner_Removed_Event $event ): void {
        $this->handler->handle( $event );

        do_action(
            'racketmanager_tournament_partner_removed',
            $event->tournament_id,
            $event->player_id,
            $event->partner_id,
            $event->event_names,
            $event->refund_amount
        );
    }
}
