<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Fixture;

use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Services\Notification\Notification_Service;

/**
 * Service to handle higher-level fixture lifecycle events and notifications.
 */
class Fixture_Lifecycle_Service {

    public function __construct(
        private readonly Rubber_Repository_Interface $rubber_repository,
        private readonly Fixture_Maintenance_Service $maintenance_service,
        private readonly Notification_Service $notification_service
    ) {
    }

    /**
     * Reschedule a fixture and handle associated updates and notifications.
     *
     * @param Fixture $fixture
     * @param string $new_date
     * @param string|null $original_date
     * @return bool
     */
    public function reschedule_fixture( Fixture $fixture, string $new_date, ?string $original_date = null ): bool {
        $success = $this->maintenance_service->update_fixture_date( (int) $fixture->get_id(), $new_date, $original_date );

        if ( $success ) {
            $fixture->set_date( $new_date );
            if ( null !== $original_date ) {
                $fixture->set_date_original( $original_date );
            }

            // Update rubber dates
            $this->rubber_repository->update_date_by_fixture_id( (int) $fixture->get_id(), $new_date );

            // Send notification
            $this->notification_service->send_date_change_notification( $fixture );
        }

        return $success;
    }

    /**
     * Advance teams in a knockout competition and notify them.
     *
     * @param Fixture $fixture
     * @return void
     */
    public function advance_teams( Fixture $fixture ): void {
        if ( -1 === (int) $fixture->get_home_team() || -1 === (int) $fixture->get_away_team() ) {
            return;
        }

        $this->notification_service->send_next_fixture_notification( $fixture );
    }

    /**
     * Handle team withdrawal and notify opponent.
     *
     * @param Fixture $fixture
     * @param int $team_id
     * @return void
     */
    public function handle_withdrawal( Fixture $fixture, int $team_id ): void {
        $this->notification_service->notify_team_withdrawal( $fixture, $team_id );
    }
}
