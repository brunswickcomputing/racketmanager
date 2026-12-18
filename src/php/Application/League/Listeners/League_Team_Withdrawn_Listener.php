<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Listeners;

use Racketmanager\Application\League\Ports\League_Notifier_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\League\Events\League_Team_Withdrawn_Event;

/**
 * Sends the withdrawn team email when a team is withdrawn from a league.
 *
 * Runs synchronously to preserve the previous delivery behaviour.
 */
final readonly class League_Team_Withdrawn_Listener {

    /**
     * @param League_Notifier_Interface   $notifier          Notifier port.
     * @param League_Repository_Interface $league_repository League repository.
     */
    public function __construct(
        private League_Notifier_Interface $notifier,
        private League_Repository_Interface $league_repository
    ) {
    }

    /**
     * Handle the event.
     *
     * @param League_Team_Withdrawn_Event $event Event.
     * @return void
     */
    public function __invoke( League_Team_Withdrawn_Event $event ): void {
        $league = $this->league_repository->find_by_id( $event->league_id );
        if ( ! $league ) {
            return;
        }
        $this->notifier->send_team_withdrawn( $league, $event->team_id, $event->season );
    }
}
