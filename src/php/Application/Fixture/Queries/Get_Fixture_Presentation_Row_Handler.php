<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Queries;

use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Fixture\DTO\Fixture_Presentation_Row;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;

/**
 * Assembles a fixture's presentation data before it reaches a presenter.
 */
final readonly class Get_Fixture_Presentation_Row_Handler {
    /**
     * @param Competition_Event_Lookup_Interface   $competition_service Competition lookup.
     * @param Team_Service_Interface               $team_service        Team details lookup.
     * @param Rubber_Repository_Interface          $rubber_repository   Rubber lookup.
     * @param Fixture_Link_Service_Interface       $link_service        Fixture link lookup.
     * @param Fixture_Permission_Service_Interface $permission_service  Permission lookup.
     * @param Fixture_Club_Membership_Query        $club_membership    Club membership query.
     */
    public function __construct(
        private Competition_Event_Lookup_Interface $competition_service,
        private Team_Service_Interface $team_service,
        private Rubber_Repository_Interface $rubber_repository,
        private Fixture_Link_Service_Interface $link_service,
        private Fixture_Permission_Service_Interface $permission_service,
        private Fixture_Club_Membership_Query $club_membership
    ) {
    }

    /**
     * @param Fixture  $fixture           Fixture to assemble.
     * @param bool     $load_rubbers       Whether this caller requests rubber hydration.
     * @param bool     $resolve_link       Whether this caller requests a generated fixture link.
     * @param bool     $resolve_permission Whether this caller requests permission details.
     * @param int|null $user_id Current user id for club membership flags; null skips the lookup.
     * @param bool     $resolve_event_chain Whether to resolve the event and competition; false leaves both null.
     * @return Fixture_Presentation_Row Resolved fixture row.
     */
    public function handle( Fixture $fixture, bool $load_rubbers = true, bool $resolve_link = true, bool $resolve_permission = true, ?int $user_id = null, bool $resolve_event_chain = true ): Fixture_Presentation_Row {
        $league       = $this->resolve_league( $fixture );
        $event        = $resolve_event_chain ? $this->resolve_event( $league ) : null;
        $competition  = $resolve_event_chain ? $this->resolve_competition( $event ) : null;
        $home_details = $this->resolve_team_details( $fixture->get_home_team() );
        $away_details = $this->resolve_team_details( $fixture->get_away_team() );

        $link = $fixture->get_link() ?? '';
        if ( $resolve_link && $league ) {
            $link = $this->link_service->get_fixture_link( $fixture, $league, $home_details, $away_details );
        }
        if ( empty( $link ) && $fixture->get_link() ) {
            $link = $fixture->get_link();
        }

        $is_update_allowed = $resolve_permission
            ? $this->permission_service->is_update_allowed( $fixture )
            : (object) array( 'user_can_update' => false );

        $rubbers = $fixture->get_rubbers();
        if (
            $load_rubbers
            && null === $fixture->rubbers
            && $fixture->get_id() > 0
            && ( ! $league || (int) ( $league->num_rubbers ?? 0 ) > 0 )
        ) {
            $rubbers = $this->rubber_repository->find_by_fixture_id( $fixture->get_id() );
        }

        return new Fixture_Presentation_Row(
            $fixture,
            $league,
            $event,
            $competition,
            $home_details,
            $away_details,
            $link,
            $is_update_allowed,
            $rubbers,
            $this->club_membership->is_player_in_either_club( $home_details?->team->id ?? null, $away_details?->team->id ?? null, $user_id )
        );
    }

    /**
     * @param Fixture $fixture Fixture to resolve.
     * @return object|null Resolved league.
     */
    private function resolve_league( Fixture $fixture ): ?object {
        $league_id = (int) $fixture->get_league_id();
        if ( $league_id ) {
            return $this->competition_service->find_league_by_id( $league_id );
        }

        return $fixture->get_league();
    }

    /**
     * @param object|null $league Resolved league.
     * @return object|null Resolved event.
     */
    private function resolve_event( ?object $league ): ?object {
        if ( ! $league ) {
            return null;
        }

        if ( method_exists( $league, 'get_event_id' ) && $league->get_event_id() ) {
            return $this->competition_service->get_event_by_id( $league->get_event_id() );
        }

        return $league->event ?? null;
    }

    /**
     * @param object|null $event Resolved event.
     * @return object|null Resolved competition.
     */
    private function resolve_competition( ?object $event ): ?object {
        if ( ! $event ) {
            return null;
        }

        if ( method_exists( $event, 'get_competition_id' ) && $event->get_competition_id() ) {
            return $this->competition_service->get_by_id( $event->get_competition_id() );
        }

        return $event->competition ?? null;
    }

    /**
     * @param string|int|null $team Team reference or identifier.
     * @return Team_Details_DTO|null Resolved team details.
     */
    private function resolve_team_details( string|int|null $team ): ?Team_Details_DTO {
        if ( is_numeric( $team ) ) {
            return $this->team_service->get_team_details( (int) $team );
        }

        if ( ! empty( $team ) ) {
            return $this->team_service->derive_team_details( (string) $team );
        }

        return null;
    }
}
