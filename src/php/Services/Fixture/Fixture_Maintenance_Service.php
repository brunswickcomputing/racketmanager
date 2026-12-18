<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Fixture;

use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Maintenance_Service_Interface;
use DomainException;
use InvalidArgumentException;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Approval_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Domain\Enums\Fixture\Fixture_Update_Status;

use Racketmanager\Domain\Communication\Ports\Results_Report_Repository_Interface;
use Racketmanager\Domain\Communication\Results_Report_Factory;

use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;

/**
 * Service for fixture maintenance tasks like chasing missing results and auto-confirming.
 */
readonly class Fixture_Maintenance_Service implements Fixture_Maintenance_Service_Interface {

    /**
     * Constructor.
     *
     * @param Fixture_Repository_Interface        $fixture_repository Fixture repository.
     * @param League_Repository_Interface         $league_repository League repository.
     * @param Results_Report_Repository_Interface $results_report_repository Results report repository.
     * @param Settings_Service                    $settings_service Settings service.
     * @param Fixture_Result_Manager              $fixture_result_manager Result manager.
     * @param Domain_Event_Dispatcher_Interface   $event_dispatcher Event dispatcher.
     * @param Clock_Interface                     $clock Clock.
     */
    public function __construct(
        private Fixture_Repository_Interface $fixture_repository,
        private League_Repository_Interface $league_repository,
        private Results_Report_Repository_Interface $results_report_repository,
        private Settings_Service $settings_service,
        private Fixture_Result_Manager $fixture_result_manager,
        private Domain_Event_Dispatcher_Interface $event_dispatcher,
        private Clock_Interface $clock
    ) {
    }

    /**
     * Chase match results for a fixture.
     *
     * @param Fixture      $fixture The fixture.
     * @param false|string $time_period The time period.
     * @param string|null  $timeout The timeout.
     * @param string|null  $penalty The penalty.
     *
     * @return bool
     */
    public function chase_match_result( Fixture $fixture, false|string $time_period = false, ?string $timeout = null, ?string $penalty = null ): bool {
        $league = $this->league_repository->find_by_id( (int) $fixture->get_league_id() );
        if ( ! $league ) {
            return false;
        }

        $admin_email = null;
        $category    = $league->event->competition->type?->value;
        if ( $category ) {
            $admin_email = $this->settings_service->get_option( $category, 'resultConfirmationEmail' );
        }
        if ( empty( $admin_email ) ) {
            return false;
        }

        $this->event_dispatcher->dispatch(
            new Fixture_Result_Chased_Event(
                (int) $fixture->get_id(),
                (string) $admin_email,
                false === $time_period ? null : $time_period,
                $timeout,
                $penalty,
                $this->clock->now()
            )
        );

        return true;
    }

    /**
     * Complete match result for a fixture.
     *
     * @param Fixture $fixture The fixture.
     * @param int     $confirmation_timeout The confirmation timeout.
     *
     * @return int
     */
    public function complete_result( Fixture $fixture, int $confirmation_timeout ): int {
        $this->chase_match_approval( $fixture, (string) $confirmation_timeout, true );

        $result = new Result(
            home_points: (float) $fixture->get_home_points(),
            away_points: (float) $fixture->get_away_points(),
            status: $fixture->get_status(),
            sets: [],
            custom: $fixture->get_custom() ? : []
        );

        $response = $this->fixture_result_manager->confirm_result( $fixture, 'system', null, $result );

        return $response->has_outcome( Fixture_Update_Status::SAVED ) || $response->has_outcome( Fixture_Update_Status::TABLE_UPDATED ) ? 1 : 0;
    }

    /**
     * Chase match approval for a fixture.
     *
     * @param Fixture      $fixture The fixture.
     * @param false|string $time_period The time period.
     * @param bool         $override The override.
     * @param string|null  $timeout The timeout.
     * @param string|null  $penalty The penalty.
     *
     * @return bool
     */
    public function chase_match_approval( Fixture $fixture, false|string $time_period = false, bool $override = false, ?string $timeout = null, ?string $penalty = null ): bool {
        $league = $this->league_repository->find_by_id( (int) $fixture->get_league_id() );
        if ( ! $league ) {
            return false;
        }

        $admin_email = null;
        $category    = $league->event->competition->type?->value;
        if ( $category ) {
            $admin_email = $this->settings_service->get_option( $category, 'resultConfirmationEmail' );
        }
        if ( empty( $admin_email ) ) {
            return false;
        }

        $this->event_dispatcher->dispatch(
            new Fixture_Result_Approval_Chased_Event(
                (int) $fixture->get_id(),
                (string) $admin_email,
                false === $time_period ? null : $time_period,
                $timeout,
                $penalty,
                $override,
                $this->clock->now()
            )
        );

        return true;
    }

    /**
     * Delete results report for a fixture.
     *
     * @param int $fixture_id The fixture id.
     */
    public function delete_result_report( int $fixture_id ): void {
        $this->results_report_repository->delete_by_fixture_id( $fixture_id );
    }

    /**
     * Save a results report for a fixture.
     *
     * @param int    $fixture_id The fixture id.
     * @param object $data The data.
     */
    public function save_result_report( int $fixture_id, object $data ): void {
        $report = Results_Report_Factory::from_array(
            array(
                'match_id' => $fixture_id,
                'data'     => $data,
            )
        );

        $this->results_report_repository->save( $report );
    }

    /**
     * Delete a fixture.
     *
     * @param int $id The id.
     * @return bool
     */
    public function delete_fixture( int $id ): bool {
        return $this->fixture_repository->delete( $id );
    }

    /**
     * Update fixture status.
     *
     * @param int $id The id.
     * @param int $status The status.
     * @return bool
     */
    public function update_fixture_status( int $id, int $status ): bool {
        return $this->fixture_repository->update_status( $id, $status );
    }

    /**
     * Update fixture teams.
     *
     * @param int    $id The id.
     * @param string $home_team The home team.
     * @param string $away_team The away team.
     * @return bool
     */
    public function update_fixture_teams( int $id, string $home_team, string $away_team ): bool {
        return $this->fixture_repository->update_teams( $id, $home_team, $away_team );
    }

    /**
     * Update fixture date.
     *
     * @param int         $id The id.
     * @param string      $date The date.
     * @param string|null $original_date The original date.
     * @return bool
     */
    public function update_fixture_date( int $id, string $date, ?string $original_date = null ): bool {
        $events  = $this->record_schedule_events( $id, $date );
        $updated = $this->fixture_repository->update_date( $id, $date, $original_date );

        if ( $updated ) {
            foreach ( $events as $event ) {
                $this->event_dispatcher->dispatch( $event );
            }
        }

        return $updated;
    }

    /**
     * Let the fixture aggregate decide whether the new date is a schedule transition.
     *
     * The aggregate is loaded before the targeted date update so that the transition is detected
     * against the persisted state. The events are only returned to the caller, which dispatches
     * them once the update has been persisted, so a failed update never emits a Fixture_Scheduled_Event.
     *
     * @param int    $id   Fixture ID.
     * @param string $date New date or datetime.
     * @return Domain_Event_Interface[]
     */
    private function record_schedule_events( int $id, string $date ): array {
        $fixture = $this->fixture_repository->find_by_id( $id );
        if ( ! $fixture instanceof Fixture ) {
            return array();
        }

        try {
            $fixture->schedule( $this->clock->now(), $date );
        } catch ( DomainException | InvalidArgumentException ) {
            // Dates the aggregate rejects remain a legacy persistence concern; no event is emitted.
            return array();
        }

        return $fixture->pull_domain_events();
    }
}
