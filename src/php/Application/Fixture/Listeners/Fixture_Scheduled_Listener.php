<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Listeners;

use Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event;

/**
 * Listener for Fixture_Scheduled_Event.
 *
 * Decouples notifications, calendar synchronisation, and audit logging when a fixture is scheduled.
 */
final class Fixture_Scheduled_Listener {
    /**
     * Handle the event.
     *
     * @param Fixture_Scheduled_Event $event Scheduled fixture event.
     * @return void
     */
    public function __invoke( Fixture_Scheduled_Event $event ): void {
        do_action(
            'racketmanager_fixture_scheduled',
            $event->fixture_id,
            $event->league_id,
            $event->home_team_id,
            $event->away_team_id,
            $event->match_date,
            $event->match_time,
            $event->location,
            $event->match_day
        );
    }
}
