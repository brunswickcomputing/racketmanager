<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Notifications;

use Racketmanager\Application\Fixture\Ports\Fixture_Result_Notifier_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;

/**
 * Handles notifying favourites when a fixture result is recorded.
 */
final readonly class Notify_Fixture_Result_Favourites_Handler {

    /**
     * Notify_Fixture_Result_Favourites_Handler constructor.
     *
     * @param Fixture_Result_Notifier_Interface $notifier           Notifier port for favourites notifications.
     * @param Fixture_Repository_Interface      $fixture_repository Fixture repository for loading fixture aggregate.
     */
    public function __construct(
        private Fixture_Result_Notifier_Interface $notifier,
        private Fixture_Repository_Interface $fixture_repository,
    ) {}

    /**
     * Handle the event and notify favourites if applicable.
     *
     * @param Fixture_Result_Recorded_Event $event Result recorded event.
     * @return bool True if notification was dispatched to notifier, false otherwise.
     */
    public function handle( Fixture_Result_Recorded_Event $event ): bool {
        if (
            -1 === $event->home_team_id
            || -1 === $event->away_team_id
        ) {
            return false;
        }

        $fixture = $this->fixture_repository->find_by_id( $event->fixture_id );
        if (
            null === $fixture
            || '-1' === (string) $fixture->get_home_team()
            || '-1' === (string) $fixture->get_away_team()
        ) {
            return false;
        }

        $this->notifier->notify_favourites( $fixture );
        return true;
    }
}
