<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Listeners;

use Racketmanager\Application\Fixture\Ports\Result_Reporting_Service_Interface;
use Racketmanager\Application\Ports\Scheduler_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event;

/**
 * Listens for Fixture_Result_Finalized_Event and schedules external fixture result reporting.
 */
final class Schedule_Fixture_Report_Listener {
    /**
     * Creates the listener.
     *
     * @param Scheduler_Interface                     $scheduler         Scheduler port.
     * @param Result_Reporting_Service_Interface|null $reporting_service Reporting service, when available.
     */
    public function __construct(
        private readonly Scheduler_Interface $scheduler,
        private readonly ?Result_Reporting_Service_Interface $reporting_service = null,
    ) {
    }

    /**
     * Handle the event.
     *
     * @param Fixture_Result_Finalized_Event $event Finalized fixture event.
     *
     * @return void
     */
    public function __invoke( Fixture_Result_Finalized_Event $event ): void {
        if ( null === $this->reporting_service ) {
            return;
        }

        $competition_type = $event->competition_type;
        if ( ! empty( $competition_type ) ) {
            $this->scheduler->schedule_single_event(
                time(),
                'racketmanager_report_fixture_result',
                [ $event->fixture_id, $competition_type ]
            );
        }
    }
}
