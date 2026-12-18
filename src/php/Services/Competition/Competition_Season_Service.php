<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Competition;

use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\Events\Competition_Season_Cascaded_Event;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Competition_Request;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;

/**
 * Service for managing competition seasons and their lifecycle states.
 */
class Competition_Season_Service implements Competition_Season_Service_Interface {
    /**
     * Create the service.
     *
     * @param Clock_Interface                        $clock                  Clock.
     * @param League_Team_Repository_Interface       $league_team_repository League team repository.
     * @param Club_Repository_Interface              $club_repository        Club repository.
     * @param Event_Repository_Interface             $event_repository       Event repository.
     * @param League_Repository_Interface            $league_repository      League repository.
     * @param Domain_Event_Dispatcher_Interface|null $event_dispatcher      Event dispatcher.
     * @param Query_Vars_Interface|null              $query_vars             Request query vars.
     */
    public function __construct(
        private Clock_Interface $clock,
        private League_Team_Repository_Interface $league_team_repository,
        private Club_Repository_Interface $club_repository,
        private Event_Repository_Interface $event_repository,
        private League_Repository_Interface $league_repository,
        private ?Domain_Event_Dispatcher_Interface $event_dispatcher = null,
        private ?Query_Vars_Interface $query_vars = null,
    ) {
    }

    /**
     * Resolves the request-specific current season of a competition and applies it to the entity.
     *
     * Precedence: a forced season, then the request (`?season=`, `?season_<competition id>=`, the `season`
     * query var), then the given season, then the domain fallback (active or latest season). Unknown
     * request seasons are ignored. The venue club is resolved once and exposed as `venue_name`.
     *
     * Repositories return request-neutral competitions; call this at the application boundary only.
     *
     * @param Competition $competition The competition entity.
     * @param string      $season      Optional specific season name.
     * @param bool        $force       Whether the given season takes precedence over the request.
     * @return array The resolved season data.
     */
    public function resolve_current_season( Competition $competition, string $season = '', bool $force = false ): array {
        $season_name = ( '' !== $season && $force ) ? $season : '';
        if ( '' === $season_name ) {
            $request_season = $this->get_request_season( $competition );
            if ( null !== $request_season && null !== $competition->seasons->get( $request_season ) ) {
                $season_name = $request_season;
            }
        }
        if ( '' === $season_name ) {
            $season_name = $season;
        }

        $data               = $competition->resolve_season_data( $this->clock->now(), $season_name );
        $data['venue_name'] = $this->get_venue_name( $data['venue'] ?? null );

        $competition->apply_current_season( $data, $this->clock->now() );

        return $data;
    }

    /**
     * Season selected by the current request, if any.
     *
     * @param Competition $competition Competition.
     */
    private function get_request_season( Competition $competition ): ?string {
        return Competition_Request::season( (int) $competition->get_id(), false, $this->query_vars );
    }

    /**
     * Shortcode of the venue club, or null when there is no venue or the club does not exist.
     *
     * @param mixed $venue Venue club id.
     */
    private function get_venue_name( mixed $venue ): ?string {
        if ( empty( $venue ) ) {
            return null;
        }
        $venue_club = $this->club_repository->find_by_id( (int) $venue );

        return $venue_club?->get_shortcode();
    }

    /**
     * Calculates the current phase of a competition based on season dates.
     *
     * @param array $season_data The hydrated season data.
     * @return string The phase name.
     */
    public function calculate_phase( array $season_data ): string {
        return Competition::calculate_phase( $season_data, $this->clock->now() );
    }

    /**
     * Cascades a new season to all events within a competition.
     *
     * @param Competition $competition The competition entity.
     * @param object      $season      The new season data object.
     * @return void
     */
    public function cascade_season_to_events( Competition $competition, object $season ): void {
        $events = $this->event_repository->find_by_competition_id( (int) $competition->get_id() );

        if ( empty( $events ) ) {
            return;
        }

        $event_season = [
            'name'           => $season->name,
            'home_away'      => $season->home_away ?? null,
            'num_match_days' => $season->num_match_days ?? null,
            'match_dates'    => $season->match_dates ?? null,
        ];

        foreach ( $events as $event ) {
            if ( $event instanceof Event ) {
                if ( null === $event->competition ) {
                    $event->set_competition( $competition );
                }
                $this->add_season_to_event( $event, $event_season, $competition );
            }
        }

        $this->event_dispatcher?->dispatch(
            new Competition_Season_Cascaded_Event( (int) $competition->get_id(), (string) $season->name, $this->clock->now() )
        );
    }

    /**
     * Adds a season to an event, persists seasons, and seeds league teams for league competitions.
     *
     * Admin flash messaging is the caller's responsibility (e.g. Action_Result_DTO
     * "Event added" / "Season added to competition"). The legacy Event::add_season
     * `$racketmanager->set_message( 'Season added' )` is not reproduced here.
     *
     * @param Event            $event       Event entity.
     * @param array            $season      Season data.
     * @param Competition|null $competition Optional parent competition entity.
     * @return void
     */
    public function add_season_to_event( Event $event, array $season, ?Competition $competition = null ): void {
        $seasons                    = $event->get_seasons();
        $seasons[ $season['name'] ] = $season;
        $event->set_seasons( $seasons );
        $seasons = $event->get_seasons();
        if ( ! empty( $event->id ) ) {
            $this->event_repository->update_seasons( (int) $event->id, $seasons );
        }

        $active_competition = $competition ?? $event->competition;
        if ( null !== $competition && null === $event->competition ) {
            $event->set_competition( $competition );
        }

        if ( $active_competition && ! empty( $active_competition->is_league ) ) {
            $curr_season = end( $seasons );
            $prev_season = prev( $seasons );
            if ( $prev_season && ! empty( $prev_season['name'] ) && ! empty( $event->id ) ) {
                $teams = $this->build_event_constitution( $event->id, array( 'season' => $prev_season['name'] ) );
                $event->set_constitutions( $teams );
            } else {
                $teams = array();
            }
            $status    = '';
            $profile   = '0';
            $rank      = 1;
            $league_id = null;
            $league    = null;
            foreach ( $teams as $team ) {
                if ( $team->old_league_id !== $league_id ) {
                    $league_id = $team->old_league_id;
                    $league    = $this->league_repository->find_by_id( (int) $league_id );
                }
                if ( $league ) {
                    $league_team_id = $this->league_repository->add_team_to_league(
                        (int) $league->id,
                        (int) $team->team_id,
                        (string) $curr_season['name'],
                        (string) $rank,
                        $status,
                        (int) $profile
                    );
                    if ( $league_team_id ) {
                        $this->league_team_repository->update_details(
                            (int) $league_team_id,
                            (int) ( $team->captain ?? 0 ),
                            (string) ( $team->match_day ?? '' ),
                            (string) ( $team->match_time ?? '' )
                        );
                        $team->league_team_id = $league_team_id;
                    }
                    ++$rank;
                }
            }
        }
    }

    /**
     * Build constitution array for an event.
     *
     * @param int   $event_id Event ID.
     * @param array $args Query arguments.
     * @return array
     */
    public function build_event_constitution( int $event_id, array $args = array() ): array {
        $defaults = array(
            'offset' => 0,
            'limit'  => 99999999,
            'season' => false,
            'club'   => false,
        );
        $args     = array_merge( $defaults, $args );

        $constitutions = $this->event_repository->build_constitution( $event_id, $args );

        return self::normalize_constitution_rows( $constitutions );
    }

    /**
     * Normalize constitution rows for a new season (shared with Event_Query_Service).
     *
     * @param array $constitutions Raw constitution rows.
     * @return array
     */
    public static function normalize_constitution_rows( array $constitutions ): array {
        foreach ( $constitutions as $i => $constitution ) {
            $constitution->rank = $constitution->old_rank;
            if ( 'W' !== $constitution->status ) {
                $constitution->status = '';
            }
            $constitution->profile   = '0';
            $constitution->league_id = $constitution->old_league_id;

            $constitutions[ $i ] = $constitution;
        }

        return $constitutions;
    }
}
