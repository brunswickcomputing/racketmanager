<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Tasks;

use Racketmanager\Application\Fixture\Ports\Pending_Result_Orchestrator_Interface;
use Racketmanager\Application\Fixture\Ports\Result_Reporting_Service_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Services\Player_Service;

/**
 * Cron hooks for pending result chasing, rating calculation and result reporting.
 */
final readonly class Pending_Result_Hook_Adapter {
    /**
     * Constructor.
     *
     * @param Pending_Result_Orchestrator_Interface $orchestrator Pending result orchestrator.
     * @param Player_Service                        $player_service Player service.
     * @param Fixture_Repository_Interface          $fixture_repository Fixture repository.
     * @param Result_Reporting_Service_Interface    $reporting_service Reporting service.
     */
    public function __construct(
        private Pending_Result_Orchestrator_Interface $orchestrator,
        private Player_Service $player_service,
        private Fixture_Repository_Interface $fixture_repository,
        private Result_Reporting_Service_Interface $reporting_service
    ) {}

    /**
     * Chase pending results.
     *
     * @param string $competition Competition type.
     */
    public function chase_pending_results( string $competition = 'league' ): void {
        $this->orchestrator->chase_pending_results( $competition );
    }

    /**
     * Chase pending approvals.
     *
     * @param string $competition Competition type.
     */
    public function chase_pending_approvals( string $competition = 'league' ): void {
        $this->orchestrator->chase_pending_approvals( $competition );
    }

    /**
     * Calculate player ratings.
     *
     * @param int|null $club_id club id.
     */
    public function calculate_player_ratings( ?int $club_id = null ): void {
        $this->player_service->calculate_player_ratings( $club_id );
    }

    /**
     * Report fixture result.
     *
     * @param int    $fixture_id Fixture ID.
     * @param string $competition_type Competition type.
     */
    public function report_fixture_result( int $fixture_id, string $competition_type ): void {
        $fixture = $this->fixture_repository->find_by_id( $fixture_id );
        if ( $fixture ) {
            $this->reporting_service->report_result( $fixture, $competition_type );
        }
    }
}
