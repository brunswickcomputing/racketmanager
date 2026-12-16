<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Listeners;

use Racketmanager\Application\Fixture\Ports\Fixture_Notifier_Interface;
use Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Date_Changed_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Approval_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Teams_Determined_Event;
use Racketmanager\Domain\Fixture\Events\Team_Withdrawn_From_Fixture_Event;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;

/**
 * Listener sending fixture notifications (next fixture, date change, chases).
 *
 * Invoking queues the event; handle() performs the sending (asynchronously, or synchronously when queueing is unavailable).
 */
final readonly class Fixture_Notification_Listener {

    /**
     * @param Fixture_Notifier_Interface              $notifier           Notifier port.
     * @param Fixture_Repository_Interface            $fixture_repository Fixture repository.
     * @param Async_Domain_Event_Queue_Interface|null $queue              Optional async queue.
     */
    public function __construct(
        private Fixture_Notifier_Interface $notifier,
        private Fixture_Repository_Interface $fixture_repository,
        private ?Async_Domain_Event_Queue_Interface $queue = null,
    ) {
    }

    /**
     * Queue (or directly handle) the event.
     *
     * @param Fixture_Teams_Determined_Event|Fixture_Date_Changed_Event|Fixture_Result_Chased_Event|Fixture_Result_Approval_Chased_Event $event Event.
     * @return void
     */
    public function __invoke( Domain_Event_Interface $event ): void {
        if ( null !== $this->queue ) {
            $this->queue->enqueue( $event );
            return;
        }
        $this->handle( $event );
    }

    /**
     * Send the notification for the event.
     *
     * @param Domain_Event_Interface $event Event.
     * @return void
     */
    public function handle( Domain_Event_Interface $event ): void {
        if (
            ! $event instanceof Fixture_Teams_Determined_Event
            && ! $event instanceof Fixture_Date_Changed_Event
            && ! $event instanceof Fixture_Result_Chased_Event
            && ! $event instanceof Fixture_Result_Approval_Chased_Event
            && ! $event instanceof Team_Withdrawn_From_Fixture_Event
        ) {
            return;
        }
        $fixture = $this->fixture_repository->find_by_id( $event->fixture_id );
        if ( ! $fixture ) {
            return;
        }
        if ( $event instanceof Fixture_Teams_Determined_Event ) {
            $this->notifier->send_next_fixture( $fixture );
        } elseif ( $event instanceof Team_Withdrawn_From_Fixture_Event ) {
            $this->notifier->send_team_withdrawal( $fixture, $event->team_id, $event->actor_name );
        } elseif ( $event instanceof Fixture_Date_Changed_Event ) {
            $this->notifier->send_date_change( $fixture );
        } elseif ( $event instanceof Fixture_Result_Chased_Event ) {
            $this->notifier->send_chase_result( $fixture, $this->chase_args( $event ) );
        } else {
            $args = $this->chase_args( $event );
            if ( $event->override ) {
                $args['msg_end'] = 'complete';
            }
            $this->notifier->send_chase_approval( $fixture, $args );
        }
    }

    /**
     * Build the legacy chase argument array.
     *
     * @param Fixture_Result_Chased_Event|Fixture_Result_Approval_Chased_Event $event Event.
     * @return array
     */
    private function chase_args( Fixture_Result_Chased_Event|Fixture_Result_Approval_Chased_Event $event ): array {
        return array(
            'time_period' => $event->time_period ?? false,
            'timeout'     => $event->timeout,
            'penalty'     => $event->penalty,
            'from_email'  => $event->from_email,
        );
    }
}
