<?php
declare( strict_types=1 );
/**
 * League Event Admin Controller
 *
 * Handles display and actions for league event screen.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\League_Event_Page_View_Model;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Application\Admin\Ports\League_Event_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Competition\Ports\Event_League_Reader_Interface;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Season_Entry_Count_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;

/**
 * Handles the league administration screen for a specific event.
 *
 * Coordinates capability checks, league-related form actions, event lookup,
 * league lookup, season resolution, match-count preparation, redirect response
 * creation, and view-model construction for the event leagues tab.
 */
final readonly class League_Event_Admin_Controller {

    /**
     * @param Event_Repository_Interface               $event_repository Repository used to retrieve event data.
     * @param League_Service_Interface                 $league_service Service used to retrieve and manage league data.
     * @param Event_League_Reader_Interface            $event_query_service Service used to build event query data.
     * @param League_Match_Query_Interface             $league_match_queries Service used to build league query data.
     * @param Action_Guard_Interface                   $action_guard Guard used to enforce required permissions.
     * @param League_Event_Action_Dispatcher_Interface $league_event_dispatcher Dispatcher used to handle league event actions.
     * @param League_Season_Entry_Count_Interface      $entry_counts Season entry count port.
     *
     * @return void
     */
    public function __construct(
        private Event_Repository_Interface $event_repository,
        private League_Service_Interface $league_service,
        private Event_League_Reader_Interface $event_query_service,
        private League_Match_Query_Interface $league_match_queries,
        private Action_Guard_Interface $action_guard,
        private League_Event_Action_Dispatcher_Interface $league_event_dispatcher,
        private League_Season_Entry_Count_Interface $entry_counts,
    ) {
    }

    /**
     * Builds the league event page response, handling league actions when submitted or preparing the view model for display.
     *
     * @param array $query Query parameters for the current event page request.
     * @param array $post Posted form data for the current event page request.
     *
     * @return array Response data containing either action handling results or the league event page view model.
     */
    public function event_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_leagues' );

        if ( $this->has_league_action( $post ) ) {
            return $this->handle_league_action( $query, $post );
        }

        $event   = $this->resolve_event( $query );
        $season  = $this->resolve_season( $event, $query );
        $leagues = $this->event_query_service->get_leagues( $event );

        [ $league_id, $league_edit, $league_name ] = $this->resolve_league_edit_state( $query );

        $vm = new League_Event_Page_View_Model(
            event: $event,
            season: $season,
            leagues: $leagues,
            league_matches_map: $this->build_league_matches_map( $leagues ),
            league_id: $league_id,
            league_name: $league_name,
            league_edit: $league_edit,
            tab: 'leagues',
            entry_counts: $this->build_entry_counts( $leagues, $season ),
        );

        return array(
            'view_model' => $vm,
        );
    }

    /**
     * Builds season entry counts keyed by league id.
     *
     * @param array  $leagues Leagues for the event.
     * @param string $season Requested season.
     *
     * @return array<int, int>
     */
    private function build_entry_counts( array $leagues, string $season ): array {
        $counts = array();
        foreach ( $leagues as $league ) {
            $counts[ (int) $league->id ] = $this->entry_counts->count_for_season( (int) $league->id, $season );
        }

        return $counts;
    }

    /**
     * Handles a league action request and builds the response data used for redirecting and displaying feedback.
     *
     * @param array $query Query parameters for the current league admin screen.
     * @param array $post Posted form data for the league action.
     *
     * @return array Response data containing the redirect URL, message, legacy message type, and flash data.
     */
    private function handle_league_action( array $query, array $post ): array {
        $result = $this->league_event_dispatcher->handle( $query, $post );

        $extra_args = array(
            'view' => 'event',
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
     * Determines whether the submitted form data contains a league action.
     *
     * Checks for a league creation request or a league deletion request submitted through the bulk action controls.
     *
     * @param array $post Posted form data to inspect for league action fields.
     *
     * @return bool True when a league add or delete action is present, false otherwise.
     */
    private function has_league_action( array $post ): bool {
        return isset( $post['addLeague'] )
               || ( isset( $post['doActionLeague'], $post['action'] ) && 'delete' === $post['action'] );
    }

    /**
     * Resolves the event identified by the request query parameters.
     *
     * Extracts the event ID from the query data, loads the corresponding event from the repository, and ensures that a valid event instance is returned.
     *
     * @param array $query Request query parameters containing the event identifier.
     *
     * @return Event The resolved event.
     *
     * @throws Event_Not_Found_Exception When the event ID is missing, invalid, or does not match an existing event.
     */
    private function resolve_event( array $query ): Event {
        $event_id = isset( $query['event_id'] ) ? intval( $query['event_id'] ) : null;
        if ( ! $event_id ) {
            throw new Event_Not_Found_Exception( esc_html__( 'Event not found', 'racketmanager' ) );
        }

        $event = $this->event_repository->find_by_id( $event_id );
        if ( ! $event instanceof Event ) {
            throw new Event_Not_Found_Exception( esc_html__( 'Event not found', 'racketmanager' ) );
        }

        return $event;
    }

    /**
     * Resolves the selected season for an event from request query parameters or the event current season.
     *
     * Uses the sanitised season value from the query when provided; otherwise, falls back to the event's current season name or an empty string when unavailable.
     *
     * @param Event $event Event used to determine the fallback current season.
     * @param array $query Request query parameters that may contain a season value.
     *
     * @return string Resolved season name.
     */
    private function resolve_season( Event $event, array $query ): string {
        if ( isset( $query['season'] ) ) {
            return sanitize_text_field( wp_unslash( strval( $query['season'] ) ) );
        }

        return (string) ( $event->current_season['name'] ?? '' );
    }

    /**
     * Resolves the league edit state from request query parameters.
     *
     * Reads the requested league identifier, loads the corresponding league when present, and determines the display name to use while editing.
     *
     * @param array $query Request query parameters that may contain the edit_league value.
     *
     * @return array Tuple containing the league ID, the loaded league object or null, and the resolved league name.
     */
    private function resolve_league_edit_state( array $query ): array {
        if ( ! isset( $query['edit_league'] ) ) {
            return array( null, null, '' );
        }

        $league_id   = intval( $query['edit_league'] );
        $league_edit = $this->league_service->get_league( $league_id );
        $league_name = '';

        if ( $league_edit ) {
            $name        = ( is_object( $league_edit ) && method_exists( $league_edit, 'get_name' ) ) ? $league_edit->get_name() : '';
            $league_name = '' !== $name ? $name : (string) ( $league_edit->name ?? $league_edit->title ?? '' );
        }

        return array( $league_id, $league_edit, $league_name );
    }

    /**
     * Builds a map of non-championship league IDs to their total number of matches.
     *
     * @param array $leagues League items used to populate the matches map.
     *
     * @return array Map of league IDs to total match counts.
     */
    private function build_league_matches_map( array $leagues ): array {
        $map = array();
        foreach ( $leagues as $league_item ) {
            if ( ! ( $league_item->is_championship ?? false ) ) {
                if ( $league_item instanceof League ) {
                    $this->league_match_queries->set_num_matches( $league_item, true );
                }
                $map[ $league_item->id ] = $league_item->num_matches_total ?? 0;
            }
        }
        return $map;
    }
}
