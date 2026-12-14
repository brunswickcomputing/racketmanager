<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_League_Schedule_Presenter;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Application\Admin\Ports\League_Schedule_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Throwable;

/**
 * Handles the WordPress admin league schedule page workflow.
 *
 * The controller enforces the required admin capability, dispatches submitted schedule actions into redirect responses with flash data, and assembles competition event schedule counts for presentation on read requests.
 */
final readonly class League_Schedule_Admin_Controller {

    /**
     * Initialises the league schedule handler with its required services.
     *
     * @param Competition_Event_Query_Interface           $competition_event Competition event port.
     * @param Competition_Lookup_Interface                $competition_lookup Competition lookup port.
     * @param Event_Repository_Interface                  $event_repository Retrieves and persists event data.
     * @param Admin_League_Schedule_Presenter             $admin_league_schedule_presenter Formats league schedule data for the admin interface.
     * @param League_Schedule_Action_Dispatcher_Interface $league_schedule_dispatcher Dispatches league schedule actions.
     * @param Action_Guard_Interface                      $action_guard Authorizes protected actions.
     * @param Http_Request_Interface                      $request Request source used to detect HTTP method.
     *
     * @return void
     */
    public function __construct(
        private Competition_Event_Query_Interface $competition_event,
        private Competition_Lookup_Interface $competition_lookup,
        private Event_Repository_Interface $event_repository,
        private Admin_League_Schedule_Presenter $admin_league_schedule_presenter,
        private League_Schedule_Action_Dispatcher_Interface $league_schedule_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Builds the league schedule page response or handles a submitted schedule action.
     *
     * Authorises the request, resolves the competition and season, and returns either a redirect payload after a POST action or a view model for rendering the schedule page.
     *
     * @param array<string, mixed> $query Request query parameters, including the competition identifier and optional season.
     * @param array<string, mixed> $post Submitted form data, including the competition identifier and optional schedule action.
     * @param array<string, mixed> $flash_data Flash data from a previous schedule action to include in the schedule report.
     *
     * @return array{redirect: string, message: mixed, message_type: mixed, flash_data: array<string, mixed>}|array{view_model: mixed}
     *
     * @throws Competition_Not_Found_Exception|Throwable When no valid competition identifier is provided.
     */
    public function schedule_page( array $query, array $post, array $flash_data = array() ): array {
        $this->action_guard->assert_capability( 'edit_leagues' );

        $competition_id = $this->resolve_competition_id( $query, $post );
        $competition    = $this->competition_lookup->get_competition( $competition_id );

        if ( $this->is_post_request() && isset( $post['scheduleAction'] ) ) {
            return $this->handle_schedule_action( $query, $post );
        }

        $season      = $this->resolve_season( $query, $competition );
        $events_data = $this->build_events_data( $competition_id, $season );

        $vm = $this->admin_league_schedule_presenter->present(
            competition: $competition,
            season: $season,
            events: $events_data,
            schedule_report: $flash_data,
        );

        return array(
            'view_model' => $vm,
        );
    }

    /**
     * Handles a league schedule action and builds the corresponding admin redirect response.
     *
     * Delegates schedule processing to the dispatcher, then normalises the result into the legacy
     * response shape expected by the admin controller, including redirect arguments and flash data.
     *
     * @param array<string, mixed> $query Request query parameters used to identify the league screen context.
     * @param array<string, mixed> $post Submitted form data for the schedule action.
     *
     * @return array{redirect: string, message: mixed, message_type: mixed, flash_data: mixed} Redirect response data for the admin screen.
     *
     * @throws Throwable If schedule dispatching, redirect URL building, or message mapping fails.
     */
    private function handle_schedule_action( array $query, array $post ): array {
        $result = $this->league_schedule_dispatcher->handle( $query, $post );

        $extra_args = array(
            'view' => 'plan',
        );

        if ( null !== $result->tab_override && '' !== $result->tab_override ) {
            $extra_args['tab'] = $result->tab_override;
        }

        $extra_args = array_merge( $extra_args, $result->query_params );

        return array(
            'redirect'     => Admin_Redirect_Url_Builder::league_screen( $query, $extra_args ),
            'message'      => $result->message,
            'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            'flash_data'   => $result->flash_data,
        );
    }

    /**
     * Resolves the competition identifier from request query or post data.
     *
     * @param array<string, mixed> $query Request query parameters.
     * @param array<string, mixed> $post Request post parameters.
     *
     * @return int The resolved competition ID.
     *
     * @throws Competition_Not_Found_Exception When no valid competition ID is provided.
     */
    private function resolve_competition_id( array $query, array $post ): int {
        $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : intval( $post['competition_id'] ?? 0 );

        if ( ! $competition_id ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }

        return $competition_id;
    }

    /**
     * Resolves the selected season from the request query or competition fallback.
     *
     * @param array<string, mixed> $query Request query parameters that may contain a season value.
     * @param object               $competition Competition object providing the current season fallback.
     *
     * @return string The sanitized season name, or an empty string when no season is available.
     */
    private function resolve_season( array $query, object $competition ): string {
        $season = isset( $query['season'] ) ? sanitize_text_field( wp_unslash( strval( $query['season'] ) ) ) : '';

        if ( '' === $season ) {
            $season = (string) ( $competition->current_season['name'] ?? '' );
        }

        return $season;
    }

    /**
     * Builds normalised event data for a competition and season.
     *
     * Accepts event objects or event IDs returned by the competition service, resolves IDs through the
     * repository, falls back to each event's season when no season is provided, and includes match totals.
     *
     * @param int    $competition_id Competition identifier used to load related events.
     * @param string $season Season value to apply to each event, or an empty string to use the event season.
     *
     * @return list<array{id: int, name: string, season: string, match_count: int, match_completion_count: int}> Normalized event data with match counts.
     *
     * @throws Throwable If loading events, resolving event IDs, reading event data, or counting matches fails.
     */
    private function build_events_data( int $competition_id, string $season ): array {
        $raw_events  = $this->competition_event->get_events_for_competition( $competition_id );
        $events_data = array();

        foreach ( ( $raw_events ) as $event_item ) {
            $event = is_object( $event_item )
                ? $event_item
                : $this->event_repository->find_by_id( (int) $event_item );

            if ( ! $event ) {
                continue;
            }

            $event_id     = (int) ( method_exists( $event, 'get_id' ) ? $event->get_id() : ( $event->id ?? 0 ) );
            $event_name   = (string) ( method_exists( $event, 'get_name' ) ? $event->get_name() : ( $event->name ?? '' ) );
            $event_season = $season;

            if ( '' === $event_season ) {
                $event_season = (string) ( method_exists( $event, 'get_season' ) ? $event->get_season() : ( $event->season ?? '' ) );
            }

            $events_data[] = array(
                'id'                     => $event_id,
                'name'                   => $event_name,
                'season'                 => $event_season,
                'match_count'            => $this->event_repository->count_by_event_season( $event_id, $event_season ),
                'match_completion_count' => $this->event_repository->count_by_event_season( $event_id, $event_season, true ),
            );
        }

        return $events_data;
    }

    /**
     * Checks if current request is a POST request.
     *
     * @return bool
     */
    private function is_post_request(): bool {
        return $this->request->is_post();
    }
}
