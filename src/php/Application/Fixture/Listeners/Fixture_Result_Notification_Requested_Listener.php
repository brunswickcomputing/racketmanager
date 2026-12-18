<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Listeners;

use Racketmanager\Application\Fixture\Ports\Fixture_Notifier_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Notification_Requested_Event;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;

/**
 * Sends the result emails (secretary / captain) when a result notification is requested.
 *
 * Distinct from Fixture_Result_Recorded_Listener, which only notifies favourites.
 * Runs synchronously to preserve the previous delivery behaviour.
 */
final readonly class Fixture_Result_Notification_Requested_Listener {

    /**
     * @param Fixture_Notifier_Interface   $notifier           Notifier port.
     * @param Fixture_Repository_Interface $fixture_repository Fixture repository.
     */
    public function __construct(
        private Fixture_Notifier_Interface $notifier,
        private Fixture_Repository_Interface $fixture_repository
    ) {
    }

    /**
     * Handle the event.
     *
     * @param Fixture_Result_Notification_Requested_Event $event Event.
     * @return void
     */
    public function __invoke( Fixture_Result_Notification_Requested_Event $event ): void {
        $fixture = $this->fixture_repository->find_by_id( $event->fixture_id );
        if ( ! $fixture ) {
            return;
        }
        $this->notifier->send_result( $fixture, $event->status, $event->message, '' !== $event->actioned_by ? $event->actioned_by : false );
    }
}
