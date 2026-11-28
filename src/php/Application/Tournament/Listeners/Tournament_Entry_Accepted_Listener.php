<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Listeners;

use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event;

/**
 * Listener for Tournament_Entry_Accepted_Event.
 *
 * Provides a decoupled hook for audit logging, entry confirmations,
 * and asynchronous post-acceptance workflows.
 */
final class Tournament_Entry_Accepted_Listener {
    /**
     * Handle the event.
     *
     * @param Tournament_Entry_Accepted_Event $event Accepted entry event.
     * @return void
     */
    public function __invoke( Tournament_Entry_Accepted_Event $event ): void {
        do_action(
            'racketmanager_tournament_entry_accepted',
            $event->entry_id,
            $event->tournament_id,
            $event->player_id,
            $event->club_id
        );
    }
}
