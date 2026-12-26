<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Entry_Link_Presenter;
use Racketmanager\Admin\View_Models\Cup_Overview_Page_View_Model;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Draw_Size_Policy;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Event_League_Club_Query_Interface;
use Racketmanager\Application\League\Ports\League_Season_Match_Count_Interface;
use Racketmanager\Application\League\Ports\League_Season_Entry_Count_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface;
use Throwable;

/**
 * Coordinates the WordPress admin cup overview workflow and builds the page view model.
 *
 * The controller enforces the required admin capability, resolves competition and season input,
 * loads related events, leagues, draw sizes, overview data, entries, and entry links, and may
 * populate league data back onto event objects while preparing the response.
 */
final readonly class Cup_Overview_Admin_Controller {

    /**
     * Initialises the service with required competition, club, event, league, presentation, and action guard dependencies.
     *
     * @param Competition_Event_Query_Interface    $competition_event Competition event port.
     * @param Competition_Lookup_Interface         $competition_lookup Competition lookup port.
     * @param Competition_Overview_Query_Interface $competition_overview Competition overview port.
     * @param Club_Query_Service_Interface         $club_service Club service dependency.
     * @param Event_League_Club_Query_Interface    $event_query_service Event query service dependency.
     * @param League_Season_Match_Count_Interface  $match_counts Season match count port.
     * @param Admin_Entry_Link_Presenter           $entry_link_presenter Admin entry link presenter dependency.
     * @param Action_Guard_Interface               $action_guard Action guard dependency.
     * @param League_Season_Entry_Count_Interface  $entry_counts Season entry count port.
     * @param Clock_Interface                      $clock Clock port.
     *
     * @return void
     */
    public function __construct(
        private Competition_Event_Query_Interface $competition_event,
        private Competition_Lookup_Interface $competition_lookup,
        private Competition_Overview_Query_Interface $competition_overview,
        private Club_Query_Service_Interface $club_service,
        private Event_League_Club_Query_Interface $event_query_service,
        private League_Season_Match_Count_Interface $match_counts,
        private Admin_Entry_Link_Presenter $entry_link_presenter,
        private Action_Guard_Interface $action_guard,
        private League_Season_Entry_Count_Interface $entry_counts,
        private Clock_Interface $clock,
    ) {
    }

    /**
     * Builds the cup overview page view model from the request query.
     *
     * @param array<string, mixed> $query Request query parameters used to resolve the competition and season.
     * @param array<string, mixed> $post Request post data; ignored by this action.
     *
     * @return array{view_model: Cup_Overview_Page_View_Model} Page data containing the cup overview view model.
     *
     * @throws Throwable If capability validation, request extraction, data lookup, event population, or entry URL generation fails.
     */
    public function overview_page( array $query, array $post ): array {
        unset( $post );

        $this->action_guard->assert_capability( 'edit_leagues' );

        $competition_id = $this->extract_competition_id( $query );
        $season         = $this->extract_season( $query );

        $competition        = $this->competition_lookup->get_competition_by_season( $competition_id, $season );
        $competition_events = $this->competition_event->get_events_for_competition( $competition_id, $season );
        $draw_sizes         = array();
        $entry_counts       = array();
        $this->populate_events_and_resolve_draw_sizes( $competition, $competition_events, $season, $draw_sizes, $entry_counts );

        $cup_season           = $this->prepare_cup_season( $competition, $competition_id, $season );
        $competition_overview = $this->competition_overview->get_competition_overview( $competition_id, $season );
        $entry_urls           = $this->entry_link_presenter->club_entry_urls( $competition, (string) $season, $cup_season->entries );

        $vm = new Cup_Overview_Page_View_Model(
            competition: $competition,
            season: (string) $season,
            cup_season: $cup_season,
            competition_overview: $competition_overview,
            competition_events: $competition_events,
            draw_sizes: $draw_sizes,
            entry_urls: $entry_urls,
            tab: 'overview',
            entry_counts: $entry_counts,
        );

        return array(
            'view_model' => $vm,
        );
    }

    /**
     * Extracts and validates the competition identifier from query parameters.
     *
     * @param array $query Request query parameters.
     * @return int Validated competition ID.
     * @throws Competition_Not_Found_Exception If competition ID is missing or invalid.
     */
    private function extract_competition_id( array $query ): int {
        $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : null;
        if ( ! $competition_id ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }

        return $competition_id;
    }

    /**
     * Extracts and validates the season identifier from query parameters.
     *
     * @param array $query Request query parameters.
     * @return int Validated season identifier.
     * @throws Season_Not_Found_Exception If season is missing or invalid.
     */
    private function extract_season( array $query ): int {
        $season = isset( $query['season'] ) ? intval( $query['season'] ) : null;
        if ( ! $season ) {
            throw new Season_Not_Found_Exception( esc_html__( 'Season is required', 'racketmanager' ) );
        }

        return $season;
    }

    /**
     * Populates leagues on competition events and calculates draw sizes for each league.
     *
     * @param object                   $competition Competition for the requested season.
     * @param array                    $competition_events List of competition events.
     * @param int                      $season Requested season.
     * @param array<int|string,string> $draw_sizes Map of league IDs to draw sizes (output).
     * @param array<int|string,int>    $entry_counts Map of league IDs to season entry counts (output).
     * @return void
     */
    private function populate_events_and_resolve_draw_sizes( object $competition, array $competition_events, int $season, array &$draw_sizes, array &$entry_counts ): void {

        foreach ( $competition_events as $event ) {
            $leagues = $this->get_event_leagues( $event );
            if ( ! empty( $leagues ) ) {
                foreach ( $leagues as $league ) {
                    $league_id = is_object( $league ) ? ( $league->id ?? null ) : ( $league['id'] ?? null );
                    if ( null !== $league_id ) {
                        $entry_counts[ $league_id ] = $this->entry_counts->count_for_season( (int) $league_id, (string) $season );
                        $draw_sizes[ $league_id ]   = $this->resolve_league_draw_size( $league, $competition, $season, $entry_counts[ $league_id ] );
                    }
                }
                $this->assign_event_leagues( $event, $leagues );
            }
        }
    }

    /**
     * Retrieves leagues associated with a given event.
     *
     * @param mixed $event Event entity or object.
     * @return array List of leagues.
     */
    private function get_event_leagues( mixed $event ): array {
        if ( $event instanceof Event ) {
            return $this->event_query_service->get_leagues( $event );
        }

        if ( method_exists( $event, 'get_leagues' ) ) {
            return $event->get_leagues();
        }

        return $event->leagues ?? array();
    }

    /**
     * Assigns populated leagues back to an event.
     *
     * @param mixed $event Event entity or object.
     * @param array $leagues List of leagues.
     * @return void
     */
    private function assign_event_leagues( mixed $event, array $leagues ): void {
        if ( $event instanceof Event ) {
            $event->set_leagues( $leagues );
        } else {
            $event->leagues = $leagues;
        }
    }

    /**
     * Resolves the draw size string for a given league.
     *
     * @param object|array $league League object or array data.
     * @param object       $competition Competition for the requested season.
     * @param int          $season Requested season.
     * @param int          $entry_count Entry count for the requested season.
     * @return string Draw size representation.
     */
    private function resolve_league_draw_size( object|array $league, object $competition, int $season, int $entry_count ): string {
        if ( is_object( $league ) ) {
            if ( ! empty( $league->is_championship ) ) {
                $season_config  = $competition->get_season_by_name( (string) $season );
                $season_config  = (array) ( $season_config ?? array() );
                $num_match_days = (int) ( $season_config['num_match_days'] ?? 0 );
                $phase          = Competition::calculate_phase( $season_config, $this->clock->now() );
                $progression    = Draw_Size_Policy::standard_progression(
                    $entry_count,
                    $num_match_days,
                    false,
                    in_array( $phase, array( 'end', 'complete' ), true )
                );

                return (string) $progression['num_teams_first_round'];
            }

            return (string) $this->match_counts->count_for_season( (int) $league->id, (string) $season );
        }

        return (string) ( $league['num_matches_total'] ?? '' );
    }

    /**
     * Prepares and populates cup season metadata, status flags, venue, and entries.
     *
     * @param object $competition Competition entity.
     * @param int    $competition_id Competition identifier.
     * @param int    $season Season identifier.
     * @return object Populated cup season object.
     */
    private function prepare_cup_season( object $competition, int $competition_id, int $season ): object {
        $cup_season_data = $competition->get_season_by_name( (string) $season );
        $cup_season      = (object) ( $cup_season_data ?? array() );

        $cup_season->is_active  = isset( $cup_season->date_closing ) && $cup_season->date_closing <= gmdate( 'Y-m-d' );
        $cup_season->is_open    = false;
        $cup_season->venue_name = ! empty( $cup_season->venue ) ? $this->resolve_venue_name( (int) $cup_season->venue ) : null;
        $cup_season->entries    = $this->competition_overview->get_clubs_for_competition( $competition_id, $season );

        return $cup_season;
    }

    /**
     * Resolves club venue shortcode for a given venue identifier.
     *
     * @param int $venue Venue club identifier.
     *
     * @return string|null Club shortcode or null if not found.
     */
    private function resolve_venue_name( int $venue ): ?string {
        try {
            $venue_club = $this->club_service->get_club( $venue );
            return $venue_club->shortcode;
        } catch ( Club_Not_Found_Exception ) {
            return null;
        }
    }
}
