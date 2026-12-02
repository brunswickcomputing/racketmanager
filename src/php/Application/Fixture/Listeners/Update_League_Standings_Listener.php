<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Listeners;

use LogicException;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;

/**
 * Listens for Fixture_Result_Finalized_Event and updates league standings when requested.
 */
final readonly class Update_League_Standings_Listener {

    /**
     * Update_League_Standings_Listener constructor.
     *
     * @param Standings_Service_Interface|null $standings_service Standings service port.
     * @param League_Repository_Interface|null $league_repository League repository for fallback lookup.
     */
    public function __construct(
        private ?Standings_Service_Interface $standings_service = null,
        private ?League_Repository_Interface $league_repository = null,
    ) {}

    /**
     * Handle the event.
     *
     * @param Fixture_Result_Finalized_Event $event Finalized fixture result event.
     * @return void
     * @throws LogicException If standings update is requested but Standings_Service is not configured.
     */
    public function __invoke( Fixture_Result_Finalized_Event $event ): void {
        if ( ! $event->standings_update_requested ) {
            return;
        }

        if ( null === $this->standings_service ) {
            throw new LogicException( 'Standings_Service has not been configured.' );
        }

        $league = $event->league;
        if ( null === $league && null !== $event->league_id && null !== $this->league_repository ) {
            $league = $this->league_repository->find_by_id( $event->league_id );
        }

        if ( null === $league ) {
            return;
        }

        $this->standings_service->update_standings( $league, $event->season );
    }
}
