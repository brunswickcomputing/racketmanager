<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Listeners;

use Racketmanager\Application\Fixture\Notifications\Notify_Fixture_Result_Favourites_Handler;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Notifier_Interface;
use Racketmanager\Application\Ports\Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;

/**
 * Listener for Fixture_Result_Recorded_Event.
 *
 * Decouples notifications, external reporting, and action hooks when a match
 * result is recorded on a fixture, allowing side effects to respond asynchronously
 * without tightly coupling to result persistence.
 */
final readonly class Fixture_Result_Recorded_Listener {

    private ?Notify_Fixture_Result_Favourites_Handler $handler;

    /**
     * Fixture_Result_Recorded_Listener constructor.
     *
     * @param Event_Dispatcher_Interface                    $events Event dispatcher.
     * @param Fixture_Result_Notifier_Interface|null        $notifier           Notifier port for favourites notifications.
     * @param Fixture_Repository_Interface|null             $fixture_repository Fixture repository for loading fixture aggregate.
     * @param Async_Domain_Event_Queue_Interface|null       $queue              Optional async event queue.
     * @param Notify_Fixture_Result_Favourites_Handler|null $handler            Optional favourites notification handler.
     */
    public function __construct(
        private Event_Dispatcher_Interface $events,
        private ?Fixture_Result_Notifier_Interface $notifier = null,
        private ?Fixture_Repository_Interface $fixture_repository = null,
        private ?Async_Domain_Event_Queue_Interface $queue = null,
        ?Notify_Fixture_Result_Favourites_Handler $handler = null,
    ) {
        if ( null !== $handler ) {
            $this->handler = $handler;
        } elseif ( null !== $this->notifier && null !== $this->fixture_repository ) {
            $this->handler = new Notify_Fixture_Result_Favourites_Handler( $this->notifier, $this->fixture_repository );
        } else {
            $this->handler = null;
        }
    }

    /**
     * Handle the event.
     *
     * @param Fixture_Result_Recorded_Event $event Result recorded event.
     * @return void
     */
    public function __invoke( Fixture_Result_Recorded_Event $event ): void {
        $this->events->dispatch_action(
            'racketmanager_fixture_result_recorded',
            $event->fixture_id,
            $event->league_id,
            $event->season,
            $event->home_points,
            $event->away_points,
            $event->winner_id,
            $event->loser_id,
            $event->is_walkover,
            $event->sets
        );

        if (
            null === $this->handler
            || -1 === $event->home_team_id
            || -1 === $event->away_team_id
        ) {
            return;
        }

        if ( null !== $this->queue ) {
            $this->queue->enqueue( $event );
            return;
        }

        $this->handler->handle( $event );
    }
}
