<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Fixture;

use LogicException;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Domain\Competition\Stage;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Enums\Fixture\Fixture_Update_Status;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\Competition\Knockout_Progression_Service;
use Racketmanager\Services\Result\Result_Reporting_Service;
use Racketmanager\Services\Standings\Standings_Service;

/**
 * Service to handle the finalization of a fixture result.
 * This includes updating league standings, tournament progression, and external reporting.
 */
class Fixture_Finalization_Service {

    /**
     * Fixture_Finalization_Service constructor.
     *
     * @param Standings_Service_Interface|Standings_Service|null $standings_service   Standings service.
     * @param Knockout_Progression_Service|null                  $progression_service Progression service.
     * @param Result_Reporting_Service|null                      $reporting_service   Result reporting service.
     * @param Domain_Event_Dispatcher_Interface|null             $event_dispatcher    Domain event dispatcher.
     */
    public function __construct(
        private readonly Standings_Service_Interface|Standings_Service|null $standings_service = null,
        private readonly ?Knockout_Progression_Service $progression_service = null,
        private readonly ?Result_Reporting_Service $reporting_service = null,
        private readonly ?Domain_Event_Dispatcher_Interface $event_dispatcher = null,
    ) {
    }

    /**
     * Finalize the fixture result.
     *
     * @param Fixture                          $fixture           The fixture aggregate.
     * @param League                           $league            The league entity.
     * @param Result                           $result            The match result.
     * @param bool                             $update_standings  Whether to update league standings.
     * @param League_Repository_Interface|null $league_repository Optional league repository.
     * @return array
     * @throws LogicException When standings update is requested without a configured service.
     */
    public function finalize( Fixture $fixture, League $league, Result $result, bool $update_standings = true, ?League_Repository_Interface $league_repository = null ): array {
        $outcomes = [];

        // 1. Tournament Progression.
        if ( $this->progression_service && $fixture->get_league_id() ) {
            // Use Stage domain model.
            $stage = Stage::from_league( $league );
            if ( 'draw' === $stage->get_type() ) {
                $this->progression_service->progress_winner( $stage, $fixture, $league );
                $outcomes[] = Fixture_Update_Status::PROGRESSED;
                // Also handle consolation if needed.
                if ( method_exists( $this->progression_service, 'handle_consolation' ) ) {
                    $this->progression_service->handle_consolation( $stage, $fixture, $league );
                }
            }
        }

        // 2. League Standings outcome.
        if ( $update_standings ) {
            $outcomes[] = Fixture_Update_Status::TABLE_UPDATED;
        }

        // Fallback for procedural execution when domain event dispatcher is not configured.
        if ( null === $this->event_dispatcher && $update_standings ) {
            if ( ! $this->standings_service ) {
                throw new LogicException( 'Standings_Service has not been configured.' );
            }
            $this->standings_service->update_standings( $league, (string) $fixture->get_season() );
        }

        $this->event_dispatcher?->dispatch(
            new Fixture_Result_Finalized_Event(
                fixture_id: (int) $fixture->get_id(),
                league_id: $fixture->get_league_id() ? (int) $fixture->get_league_id() : null,
                season: (string) $fixture->get_season(),
                competition_type: $league->get_competition_type() ?: null,
                standings_update_requested: $update_standings,
                league: $league,
            )
        );

        return $outcomes;
    }
}
