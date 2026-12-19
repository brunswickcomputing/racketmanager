<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\League_Constitution_Page_View_Model;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Application\Admin\Ports\League_Constitution_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Competition\Ports\Event_Constitution_Query_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Standing_Status_Lookup;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Season_Service_Interface;
use Throwable;

/**
 * Handles the league constitution administration page workflow.
 *
 * Coordinates permission checks, event lookup, constitution action dispatch,
 * redirect payload construction, and view model preparation for the league
 * constitution screen.
 */
final readonly class League_Constitution_Admin_Controller {

    /**
     * Initialises the service with required repositories, query services, guards, and dispatchers.
     *
     * @param Event_Repository_Interface                      $event_repository Event repository used for event persistence operations.
     * @param Season_Service_Interface                        $season_service Service used to manage season-related operations.
     * @param Event_Constitution_Query_Interface              $event_query_service Service used to query event data.
     * @param League_Query_Service_Interface                  $league_query_service Service used to query league data.
     * @param Action_Guard_Interface                          $action_guard Guard used to validate whether actions are permitted.
     * @param League_Constitution_Action_Dispatcher_Interface $league_constitution_dispatcher Dispatcher used for league constitution actions.
     *
     * @return void
     */
    public function __construct(
        private Event_Repository_Interface $event_repository,
        private Season_Service_Interface $season_service,
        private Event_Constitution_Query_Interface $event_query_service,
        private League_Query_Service_Interface $league_query_service,
        private Action_Guard_Interface $action_guard,
        private League_Constitution_Action_Dispatcher_Interface $league_constitution_dispatcher,
    ) {
    }

    /**
     * Builds the league constitution page response for the requested event, handling constitution mutations when submitted.
     *
     * @param array $query Query parameters used to identify the event, selected season, and redirect context.
     * @param array $post Posted form data used to trigger constitution actions such as saving, deleting, promotion, relegation, adding teams, or generating matches.
     *
     * @return array Response data containing either redirect and flash message details after a mutation, or a view model for rendering the constitution page.
     * @throws Event_Not_Found_Exception|Throwable When the requested event is not found.
     */
    public function constitution_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_leagues' );

        $event = $this->resolve_event( $query, $post );

        if ( $this->has_constitution_action( $post ) ) {
            return $this->handle_post_action( $query, $post, $event );
        }

        $season = $this->resolve_season( $query );

        $seasons       = $this->season_service->get_all_seasons();
        $leagues       = $this->event_query_service->get_leagues( $event );
        $event_seasons = ( method_exists( $event, 'get_seasons' ) ) ? $event->get_seasons() : array();

        $num_teams           = 0;
        $league_active_teams = array();
        $teams               = array();
        $constitution_action = 'update';
        $constitution_exists = false;
        $updates_allowed     = false;
        $latest_season       = '';
        $latest_event_season = '';
        $standing_status     = Standing_Status_Lookup::all();

        $has_content = ! ( ( empty( $event->is_box ) && empty( $seasons ) ) || ( empty( $event->leagues ) && empty( $leagues ) ) || empty( $event_seasons ) );

        if ( $has_content ) {
            $num_teams = $this->event_query_service->get_teams(
                $event,
                array(
                    'count'  => true,
                    'season' => $season,
                )
            );

            foreach ( $leagues as $l ) {
                $league_active_teams[ $l->id ] = $this->league_query_service->get_num_teams( $l, 'active', true );
            }

            $latest_season_dtls = $event->get_season_by_name( $season ) ?? array();
            $latest_season      = ! empty( $latest_season_dtls['name'] ) ? $latest_season_dtls['name'] : $season;
            $latest_competition = $this->resolve_latest_competition( $event, $latest_season );
            $updates_allowed    = $this->are_updates_allowed( $latest_competition );

            $latest_event_season = $this->get_previous_event_season( $event_seasons, $latest_season );

            $teams = $this->event_query_service->get_constitution(
                $event,
                array(
                    'season'    => $latest_season,
                    'oldseason' => $latest_event_season,
                )
            );

            $constitution_exists = true;
            if ( ! $teams ) {
                $teams               = $this->event_query_service->build_constitution( $event, array( 'season' => $latest_event_season ) );
                $constitution_action = 'insert';
                $constitution_exists = false;
            }
        }

        $vm = new League_Constitution_Page_View_Model(
            event: $event,
            season: $season,
            seasons: $seasons,
            leagues: $leagues,
            event_seasons: $event_seasons,
            num_teams: (int) $num_teams,
            league_active_teams: $league_active_teams,
            teams: (array) $teams,
            constitution_action: $constitution_action,
            constitution_exists: $constitution_exists,
            updates_allowed: $updates_allowed,
            latest_season: $latest_season,
            latest_event_season: $latest_event_season,
            standing_status: $standing_status,
            has_content: $has_content,
            event_id: $event->id,
        );

        return array(
            'view_model' => $vm,
        );
    }

    /**
     * Determines whether the submitted data contains a constitution-related action.
     *
     * @param array<string, mixed> $post Submitted request data to inspect.
     *
     * @return bool True when a constitution action is present; otherwise false.
     */
    private function has_constitution_action( array $post ): bool {
        return ( isset( $post['doActionConstitution'] ) && isset( $post['action'] ) && 'delete' === $post['action'] )
               || isset( $post['saveConstitution'] )
               || isset( $post['promoteRelegate'] )
               || ( isset( $post['action'] ) && 'addTeamsToLeague' === $post['action'] )
               || isset( $post['generate_matches'] );
    }

    /**
     * Resolves the event referenced by the request data.
     *
     * @param array<string, mixed> $query Query parameters that may contain the event ID.
     * @param array<string, mixed> $post Submitted request data that may contain the event ID.
     *
     * @return Event The resolved event.
     *
     * @throws Event_Not_Found_Exception When no event ID is provided or the event cannot be found.
     */
    private function resolve_event( array $query, array $post ): Event {
        $event_id_post = isset( $post['event_id'] ) ? intval( $post['event_id'] ) : null;
        $event_id      = isset( $query['event_id'] ) ? intval( $query['event_id'] ) : $event_id_post;
        if ( ! $event_id ) {
            throw new Event_Not_Found_Exception( esc_html__( 'Event not found', 'racketmanager' ) );
        }

        $event = $this->event_repository->find_by_id( $event_id );
        if ( ! $event ) {
            throw new Event_Not_Found_Exception( esc_html__( 'Event not found', 'racketmanager' ) );
        }

        return $event;
    }

    /**
     * Handles a submitted league constitution action and prepares the admin redirect response.
     *
     * Delegates the action to the league constitution dispatcher, then maps the dispatcher result into the legacy response structure expected by the admin screen.
     *
     * @param array<string, mixed> $query Current request query parameters.
     * @param array<string, mixed> $post Submitted request data.
     * @param Event                $event Event being managed.
     *
     * @return array{redirect: string, message: string, message_type: string, flash_data: mixed} Redirect and message data for the admin response.
     *
     * @throws Throwable When the dispatcher, redirect builder, or message mapper fails.
     */
    private function handle_post_action( array $query, array $post, Event $event ): array {
        $result = $this->league_constitution_dispatcher->handle( $query, $post, $event );

        $extra_args = array(
            'view' => 'constitution',
        );
        if ( null !== $result->tab_override && '' !== $result->tab_override ) {
            $extra_args['tab'] = $result->tab_override;
        }
        $extra_args = array_merge( $extra_args, $result->query_params );

        $redirect = Admin_Redirect_Url_Builder::league_screen( $query, $extra_args );

        return array(
            'redirect'     => $redirect,
            'message'      => $result->message,
            'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            'flash_data'   => $result->flash_data,
        );
    }

    /**
     * Resolves the latest season data from the event competition when supported.
     *
     * @param Event $event Event whose competition may provide season lookup.
     * @param mixed $latest_season Season identifier or name to resolve.
     *
     * @return array|null Season data when found or resolvable; otherwise null.
     *
     * @throws Throwable If the competition lookup implementation throws while resolving the season.
     */
    private function resolve_latest_competition( Event $event, mixed $latest_season ): array|null {
        return ( isset( $event->competition ) && method_exists( $event->competition, 'get_season_by_name' ) ) ? $event->competition->get_season_by_name( $latest_season ) : null;
    }

    /**
     * Determines whether updates are allowed before the latest competition starts.
     *
     * @param array<string, mixed>|null $latest_competition Latest competition data, or null when no competition is available.
     *
     * @return bool True when the competition has a future start date; otherwise false.
     */
    private function are_updates_allowed( ?array $latest_competition ): bool {
        $today = gmdate( 'Y-m-d' );
        return ! empty( $latest_competition['date_start'] ) && $latest_competition['date_start'] > $today;
    }

    /**
     * Resolves the season value from the query parameters.
     *
     * @param array<string, mixed> $query Query parameters to inspect.
     *
     * @return string Sanitized season value, or an empty string when none is provided.
     */
    private function resolve_season( array $query ): string {
        return isset( $query['season'] ) ? sanitize_text_field( wp_unslash( strval( $query['season'] ) ) ) : '';
    }

    /**
     * Finds the event season immediately preceding the latest season.
     *
     * @param array<int, array{name?: string}|string> $event_seasons Event seasons to search, either as names or arrays containing a name.
     * @param mixed                                   $latest_season Season name used as the reference point for the lookup.
     *
     * @return string Previous event season name, or an empty string when no previous season is found.
     */
    private function get_previous_event_season( array $event_seasons, mixed $latest_season ): string {
        $stop_next = false;
        foreach ( array_reverse( $event_seasons ) as $ev_season ) {
            $ev_season_name = is_array( $ev_season ) ? ( $ev_season['name'] ?? '' ) : ( (string) $ev_season );
            if ( $stop_next ) {
                $latest_event_season = $ev_season_name;
                break;
            }
            if ( $latest_season === $ev_season_name ) {
                $stop_next = true;
            }
        }
        return (string) ( $latest_event_season ?? '' );
    }
}
