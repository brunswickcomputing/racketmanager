<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Listeners;

use Racketmanager\Application\Fixture\Ports\Fixture_Notifier_Interface;
use Racketmanager\Domain\Fixture\Events\Result_Error_Detected_Event;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;

/**
 * Sends the result error emails when a result checker error is detected.
 *
 * Runs synchronously to preserve the previous delivery behaviour.
 */
final readonly class Result_Error_Detected_Listener {

    /**
     * @param Fixture_Notifier_Interface           $notifier           Notifier port.
     * @param Fixture_Repository_Interface         $fixture_repository Fixture repository.
     * @param Results_Checker_Repository_Interface $checker_repository Results checker repository.
     */
    public function __construct(
        private Fixture_Notifier_Interface $notifier,
        private Fixture_Repository_Interface $fixture_repository,
        private Results_Checker_Repository_Interface $checker_repository
    ) {
    }

    /**
     * Handle the event.
     *
     * @param Result_Error_Detected_Event $event Event.
     * @return void
     */
    public function __invoke( Result_Error_Detected_Event $event ): void {
        $checker = $this->checker_repository->find_by_id( $event->checker_id );
        $fixture = $this->fixture_repository->find_by_id( $event->fixture_id );
        if ( ! $checker || ! $fixture ) {
            return;
        }
        $this->notifier->send_result_error( $checker, $fixture, $event->penalty );
    }
}
