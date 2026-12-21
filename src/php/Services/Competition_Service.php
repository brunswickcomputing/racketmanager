<?php
declare( strict_types=1 );
/**
 * Competition_Service class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Services
 */

namespace Racketmanager\Services;

use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Competition\League_Rating;
use Closure;
use Racketmanager\Infrastructure\Wordpress\Messages\Competition_Message_Lookup;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Finder_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Rating_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Config_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Command_Interface;
use Racketmanager\Application\Competition\Ports\Competition_League_Setup_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Factory;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Tournament\Championship_Rating;
use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Application\Tournament\DTO\Championship_Rounds_Request_DTO;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;
use Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Updated_Exception;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Competition\Exceptions\Duplicate_Competition_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Season\Ports\Season_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Application\Competition\Validators\Competition_Config_Input_Validator;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Day_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Standings_Display_Option_Lookup;
use Racketmanager\Application\Competition\Validators\Plan_Input_Validator;
use stdClass;

/**
 * Class to implement the Competition Management Service
 */
class Competition_Service implements Competition_Lookup_Interface, Competition_Finder_Interface, Competition_Event_Query_Interface, Competition_Overview_Query_Interface, Competition_Participant_Query_Interface, Competition_Event_Reader_Interface, Competition_Event_Removal_Interface, Competition_Rating_Interface, Competition_Event_Lookup_Interface, Competition_Config_Interface, Competition_Season_Command_Interface, Competition_League_Setup_Interface {
    private Competition_Repository_Interface $competition_repository;
    private Event_Repository_Interface $event_repository;
    private League_Team_Repository_Interface $league_team_repository;
    private League_Repository_Interface $league_repository;
    private Clock_Interface $clock;
    private View_Renderer_Interface $view_renderer;
    private Team_Repository_Interface $team_repository;
    private Club_Repository_Interface $club_repository;
    private Season_Repository_Interface $season_repository;
    private ?Fixture_Repository_Interface $fixture_repository;
    /** @var (Closure():League_Service)|null */
    private ?Closure $league_service_factory;
    private Option_Service $option_service;

    /**
     * Constructor
     *
     * @param Clock_Interface                  $clock Clock port.
     * @param View_Renderer_Interface          $view_renderer Parameter value.
     * @param Option_Service                   $option_service Parameter value.
     * @param Competition_Repository_Interface $competition_repository Parameter value.
     * @param Club_Repository_Interface        $club_repository Parameter value.
     * @param Event_Repository_Interface       $event_repository Parameter value.
     * @param League_Repository_Interface      $league_repository Parameter value.
     * @param League_Team_Repository_Interface $league_team_repository Parameter value.
     * @param Season_Repository_Interface      $season_repository Parameter value.
     * @param Team_Repository_Interface        $team_repository Parameter value.
     * @param ?Fixture_Repository_Interface    $fixture_repository Parameter value.
     * @param ?callable                        $league_service_factory Parameter value.
     */
    public function __construct( Clock_Interface $clock, View_Renderer_Interface $view_renderer, Option_Service $option_service, Competition_Repository_Interface $competition_repository, Club_Repository_Interface $club_repository, Event_Repository_Interface $event_repository, League_Repository_Interface $league_repository, League_Team_Repository_Interface $league_team_repository, Season_Repository_Interface $season_repository, Team_Repository_Interface $team_repository, ?Fixture_Repository_Interface $fixture_repository = null, ?callable $league_service_factory = null ) {
        $this->clock                  = $clock;
        $this->view_renderer          = $view_renderer;
        $this->competition_repository = $competition_repository;
        $this->club_repository        = $club_repository;
        $this->event_repository       = $event_repository;
        $this->league_team_repository = $league_team_repository;
        $this->league_repository      = $league_repository;
        $this->season_repository      = $season_repository;
        $this->team_repository        = $team_repository;
        $this->fixture_repository     = $fixture_repository;
        $this->league_service_factory = null === $league_service_factory ? null : $league_service_factory( ... );
        $this->option_service         = $option_service;
    }

    /**
     * Deletion league service.
     *
     * @throws Plugin_Exception When an error occurs.
     */
    private function deletion_league_service(): League_Service {
        if ( null === $this->league_service_factory ) {
            throw new Plugin_Exception( 'League_Service is required for competition deletion.' );
        }
        return ( $this->league_service_factory )();
    }

    /**
     * Delete event.
     *
     * @param Event $event Parameter value.
     * @throws Plugin_Exception When an error occurs.
     */
    public function delete_event( Event $event ): void {
        $leagues        = $this->event_repository->query_leagues( $event->id );
        $league_service = $leagues ? $this->deletion_league_service() : null;
        foreach ( $leagues as $league ) {
            $league_service->delete_league( (int) $league->id );
        }
        if ( ! $this->event_repository->delete( $event->id ) ) {
            throw new Plugin_Exception( 'Could not delete event ' . $event->id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        wp_cache_delete( $event->id, 'events' );
        wp_cache_delete( $event->name, 'events' );
        wp_cache_delete( md5( (string) $event->competition_id ), 'events' );
    }

    /**
     * Delete event season.
     *
     * @param Event      $event Parameter value.
     * @param int|string $season Parameter value.
     * @throws Plugin_Exception When an error occurs.
     */
    public function delete_event_season( Event $event, int|string $season ): void {
        $seasons = $event->get_seasons();
        if ( ! isset( $seasons[ $season ] ) ) {
            return;
        }
        $leagues        = $this->event_repository->query_leagues( $event->id );
        $league_service = $leagues ? $this->deletion_league_service() : null;
        foreach ( $leagues as $league ) {
            $league_service->delete_season_fixtures( (int) $league->id, $season );
            if ( ! $this->event_repository->delete_league_teams_for_season( (int) $league->id, (string) $season ) ) {
                throw new Plugin_Exception( 'Could not delete season teams for league ' . $league->id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
        }
        unset( $seasons[ $season ] );
        if ( ! $this->event_repository->update_seasons( $event->id, $seasons ) ) {
            throw new Plugin_Exception( 'Could not update seasons for event ' . $event->id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $event->set_seasons( $seasons );
        wp_cache_set( $event->id, $event, 'events' );
        wp_cache_delete( md5( (string) $event->competition_id ), 'events' );
    }

    /**
     * Find a league by its id.
     *
     * @param int $league_id League id.
     * @return League|null
     */
    public function find_league_by_id( int $league_id ): ?League {
        return $this->league_repository->find_by_id( $league_id );
    }

    /**
     * Get league repository.
     */
    public function get_league_repository(): League_Repository_Interface {
        return $this->league_repository;
    }

    /**
     * Get event repository.
     */
    public function get_event_repository(): Event_Repository_Interface {
        return $this->event_repository;
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.Missing
    /**
     * Get event by id.
     *
     * @param null|string|int $event_id Parameter value.
     */
    public function get_event_by_id( null|string|int $event_id ): Event {
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.Missing
        $event = $this->event_repository->find_by_id( $event_id );
        if ( ! $event ) {
            throw new Competition_Not_Found_Exception( Competition_Message_Lookup::event_not_found( $event_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $event;
    }

    /**
     * Get leagues for event.
     *
     * @param ?int $event_id Parameter value.
     * @param ?int $season Parameter value.
     */
    public function get_leagues_for_event( ?int $event_id, ?int $season = null ): array {
        $event = $this->get_event_by_id( $event_id );

        return $this->league_repository->get_by_event_id( $event->get_id(), $season );
    }

    /**
     * Get teams for event.
     *
     * @param ?int $event_id Parameter value.
     * @param ?int $season Parameter value.
     * @param ?int $club_id Parameter value.
     */
    public function get_teams_for_event( ?int $event_id, ?int $season = null, ?int $club_id = null ): array {
        $event = $this->get_event_by_id( $event_id );

        return $this->league_team_repository->find_by_event_id( $event->get_id(), $season, null, $club_id );
    }

    /**
     * Get Competition object by explicit ID, name, or object.
     *
     * @param object|int|string|null $competition_id Competition ID, object, or name.
     * @param string|null            $search_term    Type of search ('id' or 'name').
     *
     * @return Competition
     * @throws Competition_Not_Found_Exception If competition not found.
     */
    public function get_competition( object|int|string|null $competition_id = null, ?string $search_term = 'id' ): Competition {
        if ( $competition_id instanceof Competition ) {
            return $competition_id;
        }

        if ( is_object( $competition_id ) ) {
            // Support for stdClass objects, ensuring minimum requirements for the Factory.
            if ( ! isset( $competition_id->sport ) ) {
                $competition_id->sport = 'tennis';
            }
            $competition = Competition_Factory::from_object( $competition_id );
            if ( $competition->seasons->count() > 0 ) {
                $competition->set_current_season( $this->clock->now() );
            }
            return $competition;
        }

        if ( is_string( $competition_id ) && '' !== $competition_id && ! is_numeric( $competition_id ) ) {
            $search_term = 'name';
        }

        if ( 'name' === $search_term ) {
            $competition = $this->competition_repository->find_by_name( (string) $competition_id );
        } else {
            $competition = $this->competition_repository->find_by_id( (int) $competition_id );
        }

        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( esc_html( Competition_Message_Lookup::competition_not_found( $competition_id ) ) );
        }

        return $competition;
    }

    /**
     * Get by id.
     *
     * @param null|string|int $competition_id Parameter value.
     * @throws Competition_Not_Found_Exception When an error occurs.
     */
    public function get_by_id( null|string|int $competition_id ): Competition {
        $competition = $this->competition_repository->find_by_id( $competition_id );
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( esc_html( Competition_Message_Lookup::competition_not_found( $competition_id ) ) );
        }
        return $competition;
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber
    /**
     * Get competition by season.
     *
     * @param null|int $competition_id Parameter value.
     * @param ?int     $season Parameter value.
     * @throws Competition_Not_Found_Exception When an error occurs.
     * @throws Season_Not_Found_Exception When the season is not valid.
     */
    public function get_competition_by_season( null|int $competition_id, ?int $season ): Competition {
        $competition = $this->competition_repository->find_by_id( $competition_id );
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( Competition_Message_Lookup::competition_not_found( $competition_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $this->is_season_valid_for_competition( $competition, $season );

        return $competition;
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Get all.
     */
    public function get_all(): array {
        return $this->competition_repository->find_all();
    }

    /**
     * Get by criteria.
     *
     * @param array $criteria Parameter value.
     */
    public function get_by_criteria( array $criteria ): array {
        return $this->competition_repository->find_by( $criteria );
    }

    /**
     * Get events for competition.
     *
     * @param null|int|string $competition_id Parameter value.
     * @param null|int|string $season Parameter value.
     */
    public function get_events_for_competition( null|int|string $competition_id, null|int|string $season = null ): array {
        $competition = $this->get_by_id( $competition_id );
        $events      = $this->event_repository->find_by_competition_id( $competition->get_id() );
        foreach ( $events as $i => $event ) {
            $event = $this->get_event_by_id( $event->id );
            if ( null !== $season && '' !== (string) $season && empty( $event->get_season_by_name( (string) $season ) ) ) {
                unset( $events[ $i ] );
            } else {
                $events[ $i ] = $event;
            }
        }
        return $events;
    }

    /**
     * Load all events of a competition once, for use as the candidate set of pure Competition event lookups.
     *
     * @param Competition $competition Competition entity.
     * @return Event[]
     */
    public function get_competition_events( Competition $competition ): array {
        return $this->competition_repository->find_events( (int) $competition->id );
    }

    /**
     * Resolve a competition event by identifier (ID, slug, name, or Event object).
     *
     * @param Competition       $competition Competition entity.
     * @param int|string|object $event_identifier Event identifier or object.
     * @param string|null       $season Optional season.
     * @return Event|null
     */
    public function resolve_competition_event( Competition $competition, int|string|object $event_identifier, ?string $season = null ): ?Event {
        if ( $event_identifier instanceof Event ) {
            return $competition->resolve_event( $event_identifier, $season );
        }

        $events = $this->competition_repository->find_events( (int) $competition->id );
        return $competition->resolve_event( $event_identifier, $season, $events );
    }

    /**
     * Get entry events for a competition season.
     *
     * @param Competition     $competition Competition.
     * @param int|string|null $season Season.
     * @return Event[]
     */
    public function get_entry_events( Competition $competition, int|string|null $season = null ): array {
        $events = $this->competition_repository->find_events( (int) $competition->id );
        return $competition->get_entry_events( $season, $events );
    }

    /**
     * Get frontend events for a competition season.
     *
     * @param Competition     $competition Competition.
     * @param int|string|null $season Season.
     * @return Event[]
     */
    public function get_frontend_events( Competition $competition, int|string|null $season = null ): array {
        $events = $this->competition_repository->find_events( (int) $competition->id );
        return $competition->get_frontend_events( $season, $events );
    }

    /**
     * Get events with details for competition.
     *
     * @param mixed $competition_id Parameter value.
     * @param mixed $season Parameter value.
     * @param mixed $min_fixtures Parameter value.
     */
    public function get_events_with_details_for_competition( $competition_id, $season, $min_fixtures = 1 ): array {
        $competition = $this->get_by_id( $competition_id );

        return $this->event_repository->find_events_by_competition_with_counts( $competition->get_id(), (int) $season, null === $min_fixtures ? null : (int) $min_fixtures );
    }

    /**
     * Get league competitions.
     */
    public function get_league_competitions(): array {
        return $this->competition_repository->find_by( array( 'type' => 'league' ) );
    }

    /**
     * Get tournament competitions.
     */
    public function get_tournament_competitions(): array {
        return $this->competition_repository->find_by( array( 'type' => 'tournament' ) );
    }

    /**
     * Find competitions with summary.
     *
     * @param ?string $age_group Parameter value.
     * @param ?string $type Parameter value.
     */
    public function find_competitions_with_summary( ?string $age_group = null, ?string $type = null ): array {
        return $this->competition_repository->find_competitions_with_summary( $age_group, $type );
    }

    /**
     * Get competition overview.
     *
     * @param ?int $competition_id Parameter value.
     * @param ?int $season Parameter value.
     * @param int  $min_fixtures Parameter value.
     */
    public function get_competition_overview( ?int $competition_id, ?int $season, int $min_fixtures = 1 ): ?Competition_Overview_DTO {
        $competition = $this->get_by_id( $competition_id );

        $overview = $this->competition_repository->get_competition_overview( $competition->get_id(), $season, $min_fixtures );
        if ( $overview ) {
            $overview->num_events = count( $this->get_frontend_events( $competition, $season ) );
        }

        return $overview;
    }

    /**
     * Get teams for competition.
     *
     * @param ?int $competition_id Parameter value.
     * @param ?int $season Parameter value.
     * @param int  $min_fixtures Parameter value.
     */
    public function get_teams_for_competition( ?int $competition_id, ?int $season, int $min_fixtures = 1 ): array {
        $competition = $this->get_by_id( $competition_id );

        return $this->team_repository->find_teams_by_competition_with_details( $competition->get_id(), $season, $min_fixtures );
    }

    /**
     * Get clubs for competition.
     *
     * @param ?int $competition_id Parameter value.
     * @param ?int $season Parameter value.
     */
    public function get_clubs_for_competition( ?int $competition_id, ?int $season = null ): array {
        $competition = $this->get_by_id( $competition_id );

        return $this->league_team_repository->get_clubs_by_competition_id( $competition->get_id(), $season );
    }

    /**
     * Get club details for competition.
     *
     * @param ?int $competition_id Parameter value.
     * @param ?int $season Parameter value.
     */
    public function get_club_details_for_competition( ?int $competition_id, ?int $season = null ): array {
        $competition = $this->get_by_id( $competition_id );

        return $this->club_repository->find_clubs_by_competition_and_season( $competition->get_id(), (string) $season );
    }

    /**
     * Get winners for competition.
     *
     * @param ?int $competition_id Parameter value.
     * @param ?int $season Parameter value.
     */
    public function get_winners_for_competition( ?int $competition_id, ?int $season ): array {
        $competition = $this->get_by_id( $competition_id );
        $this->is_season_valid_for_competition( $competition, $season );
        if ( $competition->is_league ) {
            $winners = $this->competition_repository->get_league_winners( $competition_id, $season );
        } else {
            $winners = $this->competition_repository->get_championship_winners( $competition_id, $season );
        }
        $return = array();
        foreach ( $winners as $winner ) {
            if ( ! $competition->is_league ) {
                $match = $this->fixture_repository?->find_by_id( (int) $winner->id );
            }
            if ( $competition->is_player_entry ) {
                if ( $winner->winner_id === $winner->home_team ) {
                    $winner_club = isset( $match->teams['home']->club ) ? $match->teams['home']->club->shortcode : null;
                } else {
                    $winner_club = isset( $match->teams['away']->club ) ? $match->teams['away']->club->shortcode : null;
                }
                if ( $winner->loser_id === $winner->home_team ) {
                    $loser_club = isset( $match->teams['home']->club ) ? $match->teams['home']->club->shortcode : null;
                } else {
                    $loser_club = isset( $match->teams['away']->club ) ? $match->teams['away']->club->shortcode : null;
                }
                $winner->winner_club = $winner_club;
                $winner->loser_club  = $loser_club;
            }
            $winner->league           = $winner->title;
            $winner->competition_name = $competition->name;
            $winner->competition_type = $competition->get_type();
            $winner->season           = $competition->current_season['name'];
            $winner->is_team_entry    = $competition->is_team_entry;
            $key                      = strtoupper( $winner->type );
            if ( false === array_key_exists( $key, $return ) ) {
                $return[ $key ] = array();
            }
            // now just add the row data.
            $return[ $key ][] = $winner;
        }
        return $return;
    }

    /**
     * Create.
     *
     * @param ?string $name Parameter value.
     * @param ?string $type Parameter value.
     * @param ?string $age_group Parameter value.
     * @throws Duplicate_Competition_Exception When an error occurs.
     */
    public function create( ?string $name, ?string $type, ?string $age_group ): Competition {
        $competition_check = $this->competition_repository->find_by( [ 'name' => $name ] );
        if ( $competition_check ) {
            throw new Duplicate_Competition_Exception( __( 'Competition already exists', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        // One-liner creation using the Factory Pattern.
        $competition = Competition::create( $name, $type, $age_group );
        $this->competition_repository->save( $competition );
        return $competition;
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber
    /**
     * Amend details.
     *
     * @param int      $competition_id Parameter value.
     * @param stdClass $config Parameter value.
     * @return int Number of updates.
     * @throws Competition_Not_Found_Exception When an error occurs.
     * @throws Database_Operation_Exception When an error occurs.
     * @throws Validation_Failed_Exception When the configuration is invalid.
     */
    public function amend_details( int $competition_id, stdClass $config ): int {
        $competition = $this->competition_repository->find_by_id( $competition_id );
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( Competition_Message_Lookup::competition_not_found( $competition_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $this->validate_config( $config, $competition->is_team_entry );
        $competition->set_name( $config->name );
        $competition->set_age_group( $config->age_group );
        $settings = $this->set_config( $config, $competition->is_team_entry );
        $competition->set_settings( $settings );
        $result = $this->competition_repository->save( $competition );
        if ( false === $result ) {
            throw new Database_Operation_Exception( Competition_Message_Lookup::competition_not_updated() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return (int) $result; // Returns 1 if updated, 0 if no change.
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Is season valid for competition.
     *
     * @param Competition $competition Parameter value.
     * @param int         $season Parameter value.
     * @throws Season_Not_Found_Exception When an error occurs.
     */
    public function is_season_valid_for_competition( Competition $competition, int $season ): array {
        $current_season = $competition->get_season_by_name( (string) $season );
        if ( ! $current_season ) {
            throw new Season_Not_Found_Exception( Competition_Message_Lookup::season_not_found( $season ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $current_season;
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber
    /**
     * Set plan configuration
     *
     * @param int|null    $competition_id parameter value.
     * @param int|null    $season parameter value.
     * @param string|null $start_time parameter value.
     * @param int|null    $num_courts parameter value.
     * @param string|null $time_increment parameter value.
     *
     * @return int
     * @throws Competition_Not_Found_Exception When an error occurs.
     * @throws Database_Operation_Exception When an error occurs.
     * @throws Validation_Failed_Exception When the plan configuration is invalid.
     */
    public function set_plan_config( ?int $competition_id, ?int $season, ?string $start_time, ?int $num_courts, ?string $time_increment ): int {
        $competition = $this->competition_repository->find_by_id( $competition_id );
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( Competition_Message_Lookup::competition_not_found( $competition_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $current_season = $this->is_season_valid_for_competition( $competition, $season );
        $seasons        = $competition->get_seasons();
        $validator      = new Plan_Input_Validator();
        $validator->start_time( $start_time );
        $validator->num_courts_available( $num_courts );
        $validator->time_increment( $time_increment );
        if ( $validator->has_errors() ) {
            throw $this->validation_exception( $validator->get_error_fields(), $validator->get_error_messages(), array(), true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Codes only.
        }
        $current_season['starttime']      = $start_time;
        $current_season['num_courts']     = $num_courts;
        $current_season['time_increment'] = $time_increment;
        $seasons[ $season ]               = $current_season;
        $competition->set_seasons( $seasons );
        $result = $this->competition_repository->save( $competition );
        if ( false === $result ) {
            throw new Database_Operation_Exception( Competition_Message_Lookup::competition_not_updated() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return (int) $result;
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Save plan
     *
     * @param int|null $competition_id competition id.
     * @param int|null $season season.
     * @param array    $courts number of courts available.
     * @param array    $start_times start times of matches.
     * @param array    $matches matches.
     * @param array    $match_times match times.
     *
     * @return int
     * @throws Competition_Not_Found_Exception When an error occurs.
     * @throws Database_Operation_Exception When an error occurs.
     */
    public function save_plan( ?int $competition_id, ?int $season, array $courts, array $start_times, array $matches, array $match_times ): int {
        $competition = $this->competition_repository->find_by_id( $competition_id );
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( Competition_Message_Lookup::competition_not_found( $competition_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $current_season = $this->is_season_valid_for_competition( $competition, $season );
        $seasons        = $competition->get_seasons();
        $order_of_play  = array();
        $num_courts     = count( $courts );
        for ( $i = 0; $i < $num_courts; $i++ ) {
            $order_of_play[ $i ]['court']      = $courts[ $i ];
            $order_of_play[ $i ]['start_time'] = $start_times[ $i ];
            $order_of_play[ $i ]['matches']    = $matches[ $i ];
            $num_matches                       = count( $matches[ $i ] );
            for ( $m = 0; $m < $num_matches; $m++ ) {
                $match_id = trim( (string) $matches[ $i ][ $m ] );
                if ( ! empty( $match_id ) ) {
                    $time  = strtotime( $start_times[ $i ] ) + $match_times[ $i ][ $m ];
                    $match = $this->fixture_repository?->find_by_id( (int) $match_id );
                    if ( $match ) {
                        $base_date = $this->extract_match_base_date( $match, $current_season );
                        $date      = $base_date . ' ' . gmdate( 'H:i', $time );
                        $location  = $courts[ $i ];
                        $match->set_finals_data( $date, $location );
                        $this->fixture_repository?->save( $match );
                    }
                }
            }
        }
        $current_season['orderofplay'] = $order_of_play;
        $seasons[ $season ]            = $current_season;
        $competition->set_seasons( $seasons );
        $result = $this->competition_repository->save( $competition );
        if ( false === $result ) {
            throw new Database_Operation_Exception( Competition_Message_Lookup::competition_not_updated() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return (int) $result;
    }

    /**
     * Reset the plan
     *
     * @param int   $competition_id parameter value.
     * @param int   $season parameter value.
     * @param array $matches parameter value.
     *
     * @return int
     * @throws Competition_Not_Found_Exception When an error occurs.
     * @throws Database_Operation_Exception When an error occurs.
     */
    public function reset_plan( int $competition_id, int $season, array $matches ): int {
        $competition = $this->competition_repository->find_by_id( $competition_id );
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( Competition_Message_Lookup::competition_not_found( $competition_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $current_season = $this->is_season_valid_for_competition( $competition, $season );
        $seasons        = $competition->get_seasons();
        $updates        = false;
        $result         = false;

        $match_ids = array();
        if ( ! empty( $matches ) ) {
            array_walk_recursive(
                $matches,
                static function ( $value ) use ( &$match_ids ): void {
                    if ( null !== $value && '' !== $value ) {
                        $match_ids[] = intval( $value );
                    }
                }
            );
        }

        if ( ! empty( $match_ids ) ) {
            foreach ( $match_ids as $match_id ) {
                if ( empty( $match_id ) ) {
                    continue;
                }
                $match = $this->fixture_repository?->find_by_id( $match_id );
                if ( $match ) {
                    $base_date  = $this->extract_match_base_date( $match, $current_season );
                    $reset_date = $base_date ? ( $base_date . ' 00:00' ) : '00:00';
                    $match->reset_finals_data( $reset_date );
                    $this->fixture_repository?->save( $match );
                    $updates = true;
                }
            }
        }

        if ( $updates || ! empty( $current_season['orderofplay'] ) ) {
            $current_season['orderofplay'] = array();
            $seasons[ $season ]            = $current_season;
            $competition->set_seasons( $seasons );
            $result = $this->competition_repository->save( $competition );
            if ( false === $result ) {
                throw new Database_Operation_Exception( Competition_Message_Lookup::competition_not_updated() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
        }
        return (int) $result;
    }

    /**
     * Extract match base date formatted as YYYY-MM-DD
     *
     * @param Fixture      $match parameter value.
     * @param array|object $current_season parameter value.
     *
     * @return string
     */
    private function extract_match_base_date( Fixture $match, array|object $current_season ): string {
        $raw_date = $match->get_date();
        if ( ! empty( $raw_date ) && '0000-00-00' !== substr( $raw_date, 0, 10 ) ) {
            return substr( $raw_date, 0, 10 );
        }

        $season_date = null;
        if ( is_array( $current_season ) ) {
            $season_date = $current_season['date_end'] ?? $current_season['date_start'] ?? null;
        } elseif ( is_object( $current_season ) ) {
            $season_date = $current_season->date_end ?? $current_season->date_start ?? null;
        }

        if ( ! empty( $season_date ) ) {
            return substr( (string) $season_date, 0, 10 );
        }

        return gmdate( 'Y-m-d' );
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.Missing
    /**
     * Remove.
     *
     * @param mixed $competition_id Parameter value.
     */
    public function remove( $competition_id ): void {
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.Missing
        try {
            $competition = $this->get_by_id( $competition_id );
        } catch ( Competition_Not_Found_Exception ) {
            return;
        }
        $events = $this->event_repository->find_by_competition_id( $competition->get_id() );
        foreach ( $events as $event ) {
            $event = $event instanceof Event ? $event : $this->event_repository->find_by_id( (int) $event->id );
            if ( ! $event ) {
                throw new Plugin_Exception( 'Could not load event for competition deletion.' );
            }
            $this->delete_event( $event );
        }
        $this->competition_repository->delete( $competition_id );
    }

    /**
     * Validate competition config
     *
     * @param stdClass $config parameter value.
     * @param bool     $is_team_entry parameter value.
     *
     * @return void
     * @throws Validation_Failed_Exception When the configuration is invalid.
     */
    private function validate_config( stdClass $config, bool $is_team_entry = false ): void {
        $validator = new Competition_Config_Input_Validator();
        $validator = $validator->name( $config->name );
        $validator = $validator->sport( $config->sport );
        $validator = $validator->competition_type( $config->type );
        $validator = $validator->entry_type( $config->entry_type );
        $validator = $validator->age_group( $config->age_group );
        $validator = $validator->grade( $config->grade );
        if ( 'league' === $config->type ) {
            $validator = $validator->max_teams( $config->max_teams );
            $validator = $validator->teams_per_club( $config->teams_per_club );
            $validator = $validator->teams_prom_relg( $config->teams_prom_relg, $config->teams_per_club );
            $validator = $validator->lowest_promotion( $config->lowest_promotion );
        } elseif ( 'tournament' === $config->type ) {
            $validator = $validator->num_entries( $config->num_entries );
        }
        $validator = $validator->team_ranking( $config->team_ranking );
        $validator = $validator->point_rule( $config->point_rule );
        $validator = $validator->scoring( $config->scoring );
        $validator = $validator->num_sets( $config->num_sets );
        if ( $is_team_entry ) {
            $validator = $validator->num_rubbers( $config->num_rubbers );
        }
        $validator = $validator->match_date_option( $config->fixed_match_dates );
        $validator = $validator->fixture_type( $config->home_away );
        $validator = $validator->round_length( $config->round_length );
        if ( 'tournament' !== $config->type ) {
            $validator = $validator->default_match_start_time( $config->default_match_start_time );
            $validator = $validator->match_day_restriction( $config->match_day_restriction, $config->match_days_allowed, $config->start_time );
        }
        $validator = $validator->point_format( $config->point_format );
        $validator = $validator->point_2_format( $config->point_2_format );
        $validator = $validator->num_matches_per_page( $config->num_matches_per_page );
        if ( $validator->has_errors() ) {
            throw $this->validation_exception( $validator->get_error_fields(), $validator->err_codes, $validator->err_context, true ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Codes and scalar context, no user output.
        }
    }

    /**
     * Builds a validation exception from parallel field and message lists (first message per field wins).
     *
     * @param array $fields Error fields.
     * @param array $messages Error codes, parallel to the fields.
     * @param array $contexts Scalar context per error.
     * @param bool  $coded Whether messages are enum codes.
     *
     * @return Validation_Failed_Exception
     */
    private function validation_exception( array $fields, array $messages, array $contexts = array(), bool $coded = false ): Validation_Failed_Exception {
        $errors         = array();
        $error_contexts = array();
        $all            = array();
        foreach ( $fields as $i => $field ) {
            $message = $messages[ $i ] ?? '';
            $all[]   = $message;
            if ( ! array_key_exists( $field, $errors ) ) {
                $errors[ $field ]         = $message;
                $error_contexts[ $field ] = $contexts[ $i ] ?? array();
            }
        }
        if ( ! $coded ) {
            return new Validation_Failed_Exception( $errors, null, 400, $all );
        }

        return new Validation_Failed_Exception( $errors, null, 400, $all, $errors, $contexts[0] ?? array(), $error_contexts );
    }

    /**
     * Set competition config
     *
     * @param stdClass $config parameter value.
     * @param bool     $is_team_entry parameter value.
     *
     * @return array
     */
    private function set_config( stdClass $config, bool $is_team_entry = false ): array {
        $settings          = array();
        $settings['sport'] = $config->sport;
        $settings['type']  = $config->type;
        switch ( $config->type ) {
            case 'league':
                $config->mode = 'default';
                break;
            case 'cup':
                $config->mode       = 'championship';
                $config->entry_type = 'team';
                break;
            case 'tournament':
                $config->mode       = 'championship';
                $config->entry_type = 'player';
                break;
            default:
                break;
        }
        $settings['entry_type']       = $config->entry_type;
        $settings['mode']             = $config->mode;
        $settings['competition_code'] = $config->competition_code;
        $settings['grade']            = $config->grade;
        if ( 'league' === $config->type ) {
            $settings['max_teams']        = $config->max_teams;
            $settings['teams_per_club']   = $config->teams_per_club;
            $settings['teams_prom_relg']  = $config->teams_prom_relg;
            $settings['lowest_promotion'] = $config->lowest_promotion;
        } elseif ( 'tournament' === $config->type ) {
            $settings['num_entries'] = $config->num_entries;
        }
        $settings['team_ranking'] = $config->team_ranking;
        $settings['point_rule']   = $config->point_rule;
        $settings['scoring']      = $config->scoring;
        $settings['num_sets']     = $config->num_sets;
        if ( $is_team_entry ) {
            $settings['num_rubbers']     = $config->num_rubbers;
            $settings['reverse_rubbers'] = $config->reverse_rubbers;
        }
        $settings['fixed_match_dates'] = $config->fixed_match_dates;
        $settings['home_away']         = $config->home_away;
        $settings['round_length']      = $config->round_length;
        if ( 'league' === $config->type || 'cup' === $config->type ) {
            $settings['home_away_diff'] = $config->home_away_diff;
        }
        if ( 'league' === $config->type ) {
            $settings['filler_weeks'] = $config->filler_weeks;
        }
        if ( 'tournament' !== $config->type ) {
            $match_days = Match_Day_Lookup::all();
            foreach ( $match_days as $match_day => $value ) {
                $config->match_days_allowed[ $match_day ] = isset( $config->match_days_allowed[ $match_day ] ) ? 1 : 0;
            }
            $settings['match_days_allowed']       = $config->match_days_allowed;
            $settings['match_day_restriction']    = $config->match_day_restriction;
            $settings['match_day_weekends']       = $config->match_day_weekends;
            $settings['default_match_start_time'] = $config->default_match_start_time;
            $settings['start_time']               = $config->start_time;
        }
        $settings['point_format']         = $config->point_format;
        $settings['point_2_format']       = $config->point_2_format;
        $settings['num_matches_per_page'] = $config->num_matches_per_page;
        $standing_display_options         = Standings_Display_Option_Lookup::all();
        foreach ( $standing_display_options as $display_option => $value ) {
            $config->standings[ $display_option ] = isset( $config->standings[ $display_option ] ) ? 1 : 0;
        }
        $settings['standings'] = $config->standings;
        $rules_options         = $this->get_rules_options( $config->type );
        foreach ( $rules_options as $rules_option => $value ) {
            $config->rules[ $rules_option ] = isset( $config->rules[ $rules_option ] ) ? 1 : 0;
        }
        $settings['rules'] = $config->rules;
        if ( 'league' === $config->type ) {
            $settings['num_courts_available'] = $config->num_courts_available;
        }
        return $settings;
    }

    /**
     * Get rules options
     *
     * @param string $type Parameter value.
     * @return array of rules options.
     */
    public function get_rules_options( string $type ): array {
        $rules_options  = $this->option_service->get_options( 'checks' );
        $result_options = $this->option_service->get_options( $type );
        if ( isset( $result_options['resultTimeout'] ) ) {
            $rules_options['resultTimeout'] = $result_options['resultTimeout'];
        }
        if ( isset( $result_options['confirmationTimeout'] ) ) {
            $rules_options['confirmationTimeout'] = $result_options['confirmationTimeout'];
        }
        return $rules_options;
    }

    /**
     * Set court availability.
     *
     * @param int $competition_id Parameter value.
     * @param int $club_id Parameter value.
     * @param int $num_courts_available Parameter value.
     */
    public function set_court_availability( int $competition_id, int $club_id, int $num_courts_available ): void {
        $competition = $this->get_by_id( $competition_id );
        $competition->set_num_courts_available( $club_id, $num_courts_available );
        $this->competition_repository->save( $competition );
    }

    /**
     * Delete seasons for a competition
     *
     * @param ?int  $competition_id parameter value.
     * @param array $seasons parameter value.
     *
     * @return void
     * @throws Competition_Not_Updated_Exception When an error occurs.
     */
    public function delete_seasons( ?int $competition_id, array $seasons ): void {

        $competition  = $this->get_by_id( $competition_id );
        $deleted      = false;
        $seasons_data = $competition->get_seasons();
        foreach ( $seasons as $season_key => $season ) {
            $season_name  = is_array( $season ) ? (string) ( $season['name'] ?? $season_key ) : (string) $season;
            $season_found = $competition->get_season_by_name( $season_name );
            if ( $season_found ) {
                $deleted            = true;
                $competition_events = $this->get_events_for_competition( $competition_id, (int) $season_name );
                foreach ( $competition_events as $event ) {
                    $this->delete_event_season( $event, (int) $season_name );
                }
                unset( $seasons_data[ $season_name ] );
                $schedule_args = array( intval( $competition->id ), intval( $season_name ) );
                $schedule_name = 'rm_notify_team_entry_open';
                Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
                $schedule_name = 'rm_notify_team_entry_reminder';
                Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
                $schedule_name = 'rm_calculate_team_ratings';
                Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
            }
        }
        if ( $deleted ) {
            $competition->set_seasons( $seasons_data );
            $this->competition_repository->save( $competition );
        } else {
            throw new Competition_Not_Updated_Exception( __( 'No seasons deleted', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * Calculate team ratings.
     *
     * @param ?int $competition_id Parameter value.
     * @param ?int $season Parameter value.
     */
    public function calculate_team_ratings( ?int $competition_id, ?int $season ): void {
        $competition = $this->get_by_id( $competition_id );
        $this->is_season_valid_for_competition( $competition, $season );
        $teams            = $this->get_teams_by_query( $competition, array( 'season' => $season ) );
        $cup_league_cache = array();
        foreach ( $teams as $team ) {
            $team_points = 0;
            // set league ratings.
            $prev_season      = $season - 1;
            $league_standings = $this->league_repository->get_league_standings(
                array(
                    'season'    => $prev_season,
                    'team'      => $team->team_id,
                    'age_group' => $competition->get_age_group(),
                )
            );
            if ( $league_standings ) {
                foreach ( $league_standings as $league_standing ) {
                    $league       = empty( $league_standing->id ) ? null : $this->league_repository->find_by_id( (int) $league_standing->id );
                    $points       = League_Rating::points(
                        (bool) $competition->is_league,
                        (int) ( $competition->settings['max_teams'] ?? 10 ),
                        (string) ( $league->title ?? '' ),
                        $league_standing->rank,
                        isset( $league->event->age_limit ) ? (string) $league->event->age_limit : null,
                        $league->event->num_rubbers ?? null,
                        $league_standing->won_matches
                    );
                    $team_points += $points;
                }
            }
            if ( $competition->is_championship ) {
                // set cup rating.
                $matches = $this->get_matches_for_competition(
                    $competition,
                    array(
                        'team'     => $team->team_id,
                        'final'    => 'all',
                        'time'     => 365,
                        'complete' => true,
                    )
                );
                foreach ( $matches as $match ) {
                    $has_championship = ( isset( $match->league->championship ) && is_object( $match->league ) && null !== $match->league->championship );
                    if ( ! $has_championship ) {
                        $league_id = method_exists( $match, 'get_league_id' ) ? $match->get_league_id() : ( $match->league_id ?? $match->league?->id ?? null );
                        if ( $league_id ) {
                            $league_id = (int) $league_id;
                            if ( ! array_key_exists( $league_id, $cup_league_cache ) ) {
                                $cup_league_cache[ $league_id ] = $this->league_repository->find_by_id( $league_id );
                            }
                            if ( $cup_league_cache[ $league_id ] ) {
                                if ( method_exists( $match, 'set_league' ) ) {
                                    $match->set_league( $cup_league_cache[ $league_id ] );
                                } else {
                                    $match->league = $cup_league_cache[ $league_id ];
                                }
                            }
                        }
                    }
                    $points       = self::calculate_championship_rating( $match, $team->team_id, $this->clock->now() );
                    $team_points += $points;
                }
            }
            $league_team = empty( $team->table_id ) ? null : $this->league_team_repository->find_by_id( (int) $team->table_id );
            $league_team?->set_rating( $team_points );
        }
    }

    /**
     * Set season for tournament competition.
     *
     * @param ?int     $competition_id Parameter value.
     * @param stdClass $season Parameter value.
     */
    public function set_season_for_tournament_competition( ?int $competition_id, stdClass $season ): void {
        $competition        = $this->get_by_id( $competition_id );
        $seasons            = $competition->get_seasons();
        $competition_season = $competition->get_season_by_name( $season->name );
        if ( $competition_season ) {
            $season_data = (object) $competition_season;
            $new_season  = false;
        } else {
            $season_data                 = new stdClass();
            $season_data->season         = $season->name;
            $season_data->num_match_days = self::get_default_match_days( $competition->get_type(), $this->option_service, $this->club_repository );
            $season_data->match_dates    = array();
            $season_data->fixed_dates    = $competition->settings['fixed_dates'] ?? null;
            $season_data->home_away      = $competition->settings['home_away'] ?? null;
            $season_data->status         = 'live';
            $new_season                  = true;
        }
        $season_data->date_open        = $season->date_open;
        $season_data->date_closing     = $season->date_closing;
        $season_data->date_start       = $season->date_start;
        $season_data->date_end         = $season->date_end;
        $season_data->competition_code = $season->competition_code;
        $season_data->venue            = $season->venue;
        $season_data->num_match_days   = $season->num_match_days ?? self::get_default_match_days( $competition->get_type(), $this->option_service, $this->club_repository );
        $season_data->match_dates      = $season->match_dates ?? array();
        $seasons[ $season->name ]      = $season_data;
        if ( $new_season ) {
            ksort( $seasons );
        }
        $competition->set_seasons( $seasons );
        $this->competition_repository->save( $competition );
        $events = $this->event_repository->find_by_competition_id( $competition->id );
        foreach ( $events as $event ) {
            $event_seasons = $event->get_seasons();
            $event_season  = $event->get_season_by_name( $season->name );
            if ( ! $event_season ) {
                $event_season_data                 = new stdClass();
                $event_season_data->season         = $season->name;
                $event_season_data->num_match_days = $season_data->num_match_days;
                $event_season_data->match_dates    = array();
                $event_season_data->status         = $season_data->status;
                $event_seasons[ $season->name ]    = $event_season_data;
                ksort( $event_seasons );
                $event->set_seasons( $event_seasons );
                $this->event_repository->save( $event );
            }
        }
    }

    /**
     * Remove season for competition.
     *
     * @param ?int    $competition_id Parameter value.
     * @param ?string $season Parameter value.
     */
    public function remove_season_for_competition( ?int $competition_id, ?string $season ): void {
        try {
            $competition = $this->get_by_id( $competition_id );
        } catch ( Competition_Not_Found_Exception ) {
            return;
        }
        $competition_season = $competition->get_season_by_name( $season );
        if ( ! $competition_season ) {
            return;
        }
        $seasons = $competition->get_seasons();
        unset( $seasons[ $season ] );
        $competition->set_seasons( $seasons );
        $this->competition_repository->save( $competition );
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber
    /**
     * Set championship round dates for competition season.
     *
     * @param ?int                            $competition_id Parameter value.
     * @param ?string                         $season Parameter value.
     * @param Championship_Rounds_Request_DTO $request Parameter value.
     * @return bool|int
     * @throws Competition_Not_Found_Exception When an error occurs.
     * @throws Season_Not_Found_Exception When an error occurs.
     * @throws Validation_Failed_Exception When a round date is missing or out of order.
     */
    public function set_championship_round_dates_for_competition_season( ?int $competition_id, ?string $season, Championship_Rounds_Request_DTO $request ): bool|int {
        try {
            $competition = $this->get_competition_by_season( $competition_id, '' === (string) $season ? null : (int) $season );
        } catch ( Competition_Not_Found_Exception $e ) {
            throw new Competition_Not_Found_Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        } catch ( Season_Not_Found_Exception $e ) {
            throw new Season_Not_Found_Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $rounds   = array();
        $errors   = array();
        $messages = array();
        foreach ( $request->rounds as $r => $round ) {
            $err_field = 'rounds-' . $r . '-match_date';
            if ( empty( $round->date ) ) {
                $errors[]   = $err_field;
                $messages[] = Competition_Message_Lookup::date_missing();
            } elseif ( ! empty( $next_round_date ) && $round->date >= $next_round_date ) {
                $errors[]   = $err_field;
                $messages[] = __( 'Match date after next round date', 'racketmanager' );
            } else {
                $next_round_date = $round->date;
                $rounds[]        = $round->date;
            }
        }
        if ( ! empty( $errors ) ) {
            throw $this->validation_exception( $errors, $messages ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $season                           = (string) $request->season;
        $tournament_season                = $competition->get_season_by_name( $season );
        $tournament_season['match_dates'] = array();

        foreach ( array_reverse( $rounds ) as $match_date ) {
            $tournament_season['match_dates'][] = $match_date;
        }
        $tournament_season['num_match_days'] = count( $tournament_season['match_dates'] );
        $seasons                             = $competition->get_seasons();
        $seasons[ $season ]                  = $tournament_season;
        $competition->set_seasons( $seasons );
        return $this->competition_repository->save( $competition );
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Save a competition entity.
     *
     * @param Competition $competition parameter value.
     * @return bool|int
     */
    public function save( Competition $competition ): bool|int {
        return $this->competition_repository->save( $competition );
    }

    /**
     * Get events for a competition using the competition repository.
     *
     * @param Competition|int|string $competition Competition or competition id.
     * @param array                  $args        Query arguments.
     * @return array
     */
    public function get_events_by_query( Competition|int|string $competition, array $args = array() ): array {
        $competition_id = $competition instanceof Competition ? $competition->get_id() : (int) $competition;

        return $this->competition_repository->find_events( $competition_id, $args );
    }

    /**
     * Get the matches of a competition using the competition repository.
     *
     * @param Competition|int|string $competition Competition or competition id.
     * @param array                  $args        Query arguments.
     * @return array
     */
    public function get_matches_for_competition( Competition|int|string $competition, array $args = array() ): array {
        $competition_id = $competition instanceof Competition ? $competition->get_id() : (int) $competition;

        $matches = $this->competition_repository->find_matches( $competition_id, $args );

        return is_array( $matches ) ? $matches : array();
    }

    /**
     * Get teams for a competition using the competition repository.
     *
     * @param Competition|int|string $competition Competition or competition id.
     * @param array                  $args        Query arguments.
     * @return array
     */
    public function get_teams_by_query( Competition|int|string $competition, array $args = array() ): array {
        $competition_id = $competition instanceof Competition ? $competition->get_id() : (int) $competition;

        $teams = $this->competition_repository->find_teams( $competition_id, $args );

        return is_array( $teams ) ? $teams : array();
    }

    /**
     * Get players for a competition using the competition repository.
     *
     * @param Competition|int|string $competition Competition or competition id.
     * @param array                  $args        Query arguments.
     * @return array
     */
    public function get_players_for_competition_query( Competition|int|string $competition, array $args = array() ): array {
        if ( $competition instanceof Competition && $competition->is_player_entry ) {
            $season  = $args['season'] ?? false;
            $teams   = $this->get_teams_by_query( $competition, array( 'season' => $season ) );
            $players = array();
            foreach ( $teams as $team ) {
                if ( isset( $team->player ) && is_iterable( $team->player ) ) {
                    foreach ( $team->player as $player ) {
                        $players[] = $player;
                    }
                }
            }
            $competition_players = array_unique( $players );
            asort( $competition_players );
            return $competition_players;
        }

        $competition_id = $competition instanceof Competition ? $competition->get_id() : (int) $competition;

        $players = $this->competition_repository->find_players( $competition_id, $args );

        if ( is_array( $players ) ) {
            asort( $players );
            return $players;
        }

        return array();
    }

    /**
     * Replace the seasons of a competition and persist them when they changed.
     *
     * @param Competition  $competition Competition.
     * @param array|string $seasons     Season data as array or JSON string.
     * @return bool True when the seasons changed and were saved.
     */
    public function update_seasons( Competition $competition, array|string $seasons ): bool {
        if ( ! $competition->update_seasons( $seasons ) ) {
            return false;
        }
        $this->competition_repository->save( $competition );

        return true;
    }

    /**
     * Add a season to a competition and persist it.
     *
     * @param Competition $competition Competition.
     * @param object      $season      Season data.
     * @return bool True when the season was added and saved.
     */
    public function add_season( Competition $competition, object $season ): bool {
        if ( ! $competition->add_season( $season ) ) {
            return false;
        }
        $this->competition_repository->save( $competition );

        return true;
    }

    /**
     * Update a season of a competition and persist it.
     *
     * @param Competition $competition Competition.
     * @param array       $season      Season data.
     * @return bool True when the season changed and was saved.
     */
    public function update_season( Competition $competition, array $season ): bool {
        if ( ! $competition->update_season( $season ) ) {
            return false;
        }
        $this->competition_repository->save( $competition );

        return true;
    }

    /**
     * Get contact preview.
     *
     * @param Competition $competition Parameter value.
     * @param string      $season Parameter value.
     * @param string      $email_title Parameter value.
     * @param string      $email_intro Parameter value.
     * @param array       $email_body Parameter value.
     * @param string      $email_close Parameter value.
     */
    public function get_contact_preview( Competition $competition, string $season, string $email_title, string $email_intro, array $email_body, string $email_close ): string {
        $email_subject = $this->option_service->get_site_name() . ' - ' . $competition->name . ' ' . $season . ' - ' . __( 'Important Message', 'racketmanager' );

        return strval(
            $this->view_renderer->render_to_string(
                'email/contact-teams',
                array(
                    'competition'   => $competition,
                    'organisation'  => $this->option_service->get_site_name(),
                    'season'        => $season,
                    'title_text'    => $email_title,
                    'intro'         => $email_intro,
                    'body'          => $email_body,
                    'closing_text'  => $email_close,
                    'email_subject' => $email_subject,
                )
            )
        );
    }

    /**
     * Get default number of match days for a competition type.
     *
     * @param string                                                 $type             Competition type.
     * @param Option_Service                                         $option_service   Options service.
     * @param Club_Repository_Interface|Club_Query_Service_Interface $club_collaborator Club repository or service.
     *
     * @return int Default number of match days.
     */
    public static function get_default_match_days(
        string $type,
        Option_Service $option_service,
        Club_Repository_Interface|Club_Query_Service_Interface $club_collaborator
    ): int {
        $options                = $option_service->get_options();
        $rm_options             = $options['championship'] ?? array();
        $default_num_match_days = $rm_options['numRounds'] ?? 1;
        switch ( $type ) {
            case 'cup':
                $args      = array(
                    'count' => true,
                    'type'  => 'affiliated',
                );
                $num_clubs = $club_collaborator instanceof Club_Query_Service_Interface
                    ? $club_collaborator->get_clubs( $args )
                    : $club_collaborator->find_all( $args );
                if ( $num_clubs ) {
                    $num_match_days = (int) ceil( log( (float) $num_clubs, 2 ) );
                } else {
                    $num_match_days = (int) $default_num_match_days;
                }
                break;
            case 'tournament':
                $num_match_days = (int) $default_num_match_days;
                break;
            default:
                $num_match_days = 0;
                break;
        }
        return $num_match_days;
    }

    /**
     * Calculate championship rating for a match and team.
     *
     * @param object             $match   Match object.
     * @param int                $team_id Team identifier.
     * @param \DateTimeImmutable $now Current time.
     *
     * @return int Points calculated.
     */
    public static function calculate_championship_rating( object $match, int $team_id, \DateTimeImmutable $now ): int {
        return Championship_Rating::calculate( $match, $team_id, $now );
    }
}
