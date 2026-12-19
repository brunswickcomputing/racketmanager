<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Error_Bag_Mapper;
use Racketmanager\Presentation\Presenters\Competition_Error_Presenter;
use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\Presenters\Admin_Plan_Presenter;
use Racketmanager\Admin\View_Models\Cup_Plan_Page_View_Model;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Application\Admin\Ports\Cup_Plan_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface;
use Throwable;

/**
 * Coordinates cup planning admin requests and builds redirect or view-model responses.
 *
 * The controller enforces the required admin capability, dispatches submitted cup-planning actions,
 * converts action results into admin redirects, and resolves competition, season, venue, and flash-data
 * state before delegating page rendering data to the presenter.
 */
final readonly class Cup_Plan_Admin_Controller {

    /**
     * Creates an admin plan controller with the required services and collaborators.
     *
     * @param Competition_Event_Query_Interface       $competition_event Competition event port.
     * @param Competition_Lookup_Interface            $competition_lookup Competition lookup port.
     * @param Competition_Participant_Query_Interface $competition_participant Competition participant port.
     * @param Club_Repository_Interface               $club_repository Provides access to club data.
     * @param Admin_Plan_Presenter                    $admin_plan_presenter Builds presentation data for the admin plan view.
     * @param Cup_Plan_Action_Dispatcher_Interface    $cup_plan_action_dispatcher Dispatches cup plan actions.
     * @param Action_Guard_Interface                  $action_guard Validates whether protected actions may be performed.
     * @param Http_Request_Interface                  $request Request source used to detect HTTP method.
     *
     * @return void
     */
    public function __construct(
        private Competition_Event_Query_Interface $competition_event,
        private Competition_Lookup_Interface $competition_lookup,
        private Competition_Participant_Query_Interface $competition_participant,
        private Club_Repository_Interface $club_repository,
        private Admin_Plan_Presenter $admin_plan_presenter,
        private Cup_Plan_Action_Dispatcher_Interface $cup_plan_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Renders the plan page response data for the admin screen.
     *
     * Processes POST actions before building the view model and may return redirect metadata when an action produces a visible result.
     *
     * @param array<string, mixed> $query Current query parameters used for request handling and view model creation.
     * @param array<string, mixed> $post Submitted POST data used for action handling and context extraction.
     * @param array<string, mixed> $flash_data Flash data to pass into the view model.
     *
     * @return array{redirect: string, message: string|null, message_type: string|null, flash_data: array<string, mixed>}|array{view_model: mixed} Redirect response data for handled POST actions, or view model data for normal rendering.
     *
     * @throws Throwable If capability validation, POST handling, request context extraction, or view model creation fails.
     */
    public function plan_page( array $query, array $post, array $flash_data = array() ): array {
        $this->action_guard->assert_capability( 'edit_teams' );

        if ( $this->is_post_request() ) {
            $redirect_response = $this->handle_post_request( $query, $post );
            if ( null !== $redirect_response ) {
                return $redirect_response;
            }
        }

        $competition_id = $this->extract_competition_id( $query, $post );
        $season         = $this->extract_season( $query, $post );

        return array(
            'view_model' => $this->build_view_model( $query, $flash_data, $competition_id, $season ),
        );
    }

    /**
     * Determines whether the current HTTP request uses the POST method.
     *
     * @return bool True when the request method is POST, otherwise false.
     */
    private function is_post_request(): bool {
        return $this->request->is_post();
    }

    /**
     * Handles a plan POST action and returns redirect metadata for the admin response.
     *
     * Delegates request processing to the plan action dispatcher and converts invalid status failures into an error result instead of bubbling them.
     *
     * @param array<string, mixed> $query Current query parameters used to build the redirect URL.
     * @param array<string, mixed> $post Submitted POST data for the action.
     *
     * @return array{redirect: string, message: string|null, message_type: string|null, flash_data: array<string, mixed>}|null Redirect response data, or null when the action produced no visible result.
     */
    private function handle_post_request( array $query, array $post ): ?array {
        try {
            $result = $this->cup_plan_action_dispatcher->handle( $query, $post );
        } catch ( Invalid_Status_Exception $e ) {
            $result = new Action_Result_DTO( $e->getMessage(), Admin_Message_Type::ERROR );
        }

        if ( null === $result->message && null === $result->message_type && null === $result->tab_override && empty( $result->flash_data ) && empty( $result->query_params ) ) {
            return null;
        }

        $extra_args = array(
            'view' => 'plan',
        );
        if ( null !== $result->tab_override && '' !== $result->tab_override ) {
            $extra_args['tab'] = $result->tab_override;
        }
        $extra_args = array_merge( $extra_args, $result->query_params );

        return array(
            'redirect'     => Admin_Redirect_Url_Builder::cup_screen( $query, $extra_args ),
            'message'      => $result->message,
            'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            'flash_data'   => $result->flash_data,
        );
    }

    /**
     * Extracts the competition ID from query or post data.
     *
     * @param array<string, mixed> $query Request query parameters.
     * @param array<string, mixed> $post Request post parameters.
     *
     * @return int The extracted competition ID.
     *
     * @throws Competition_Not_Found_Exception When no valid competition ID is provided.
     */
    private function extract_competition_id( array $query, array $post ): int {
        if ( isset( $post['competition_id'] ) ) {
            $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : ( intval( $post['competition_id'] ) );
        } else {
            $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : ( null );
        }
        if ( ! $competition_id ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }
        return $competition_id;
    }

    /**
     * Extracts the season identifier from request data.
     *
     * Uses the query value before falling back to POST data, and treats missing or zero-like values as an absent season.
     *
     * @param array<string, mixed> $query Current query parameters.
     * @param array<string, mixed> $post Submitted POST data.
     *
     * @return int The extracted season identifier.
     *
     * @throws Season_Not_Found_Exception When no valid season identifier is provided.
     */
    private function extract_season( array $query, array $post ): int {
        if ( isset( $post['season'] ) ) {
            $season = isset( $query['season'] ) ? intval( $query['season'] ) : ( intval( $post['season'] ) );
        } else {
            $season = isset( $query['season'] ) ? intval( $query['season'] ) : ( null );
        }
        if ( ! $season ) {
            throw new Season_Not_Found_Exception( esc_html__( 'Season not found', 'racketmanager' ) );
        }
        return $season;
    }

    /**
     * Builds the cup plan page view model for the requested competition season.
     *
     * Extracts validation errors from flash data, loads competition data, sanitises the active tab from the query, and delegates final view-model construction to the presenter.
     *
     * @param array<string, mixed> $query Current query parameters, including an optional tab value.
     * @param array<string, mixed> $flash_data Flash data containing optional validation error fields and messages.
     * @param int                  $competition_id Competition identifier used to load season data.
     * @param int                  $season Season identifier used to scope competition data.
     *
     * @return Cup_Plan_Page_View_Model View model for rendering the cup plan page.
     *
     * @throws Throwable If competition loading, season resolution, match loading, or presentation fails.
     */
    private function build_view_model( array $query, array $flash_data, int $competition_id, int $season ): Cup_Plan_Page_View_Model {
        $err_flds = ! empty( $flash_data['err_flds'] ) && is_array( $flash_data['err_flds'] ) ? $flash_data['err_flds'] : array();
        $err_msgs = ! empty( $flash_data['err_msgs'] ) && is_array( $flash_data['err_msgs'] ) ? $flash_data['err_msgs'] : array();
        if ( ! empty( $flash_data['err_codes'] ) && is_array( $flash_data['err_codes'] ) ) {
            $err_msgs = array_map( static fn( $code ): string => Competition_Error_Presenter::message( (string) $code ), $flash_data['err_codes'] );
        }
        $errors = Admin_Error_Bag_Mapper::from_arrays( $err_flds, $err_msgs );

        $competition        = $this->competition_lookup->get_competition_by_season( $competition_id, $season );
        $competition_events = $this->competition_event->get_events_for_competition( $competition_id, $season );
        $num_events         = count( $competition_events );

        $cup_season = $this->resolve_cup_season( $competition, $season, $flash_data );

        $final_matches = $this->competition_participant->get_matches_for_competition(
            $competition,
            array(
                'season' => $season,
                'final'  => 'final',
            )
        );

        $tab = isset( $query['tab'] ) ? sanitize_text_field( wp_unslash( strval( $query['tab'] ) ) ) : 'matches';

        return $this->admin_plan_presenter->present_cup_plan(
            competition: $competition,
            cup_season: $cup_season,
            season: (string) $season,
            final_matches: $final_matches,
            tab: $tab,
            num_events: $num_events,
            errors: $errors,
        );
    }

    /**
     * Resolves and normalises cup season data for display or editing.
     *
     * Adds derived venue details, overlays flashed form values when present, and ensures expected season properties exist on the returned object.
     *
     * @param mixed                $competition Competition-like object that provides get_season_by_name().
     * @param int                  $season Season identifier or name to resolve.
     * @param array<string, mixed> $flash_data Flash data that may contain submitted form values under form_data.
     *
     * @return object Normalized cup season data.
     *
     * @throws Throwable If resolving the season or loading the venue club fails.
     */
    private function resolve_cup_season( mixed $competition, int $season, array $flash_data ): object {
        $cup_season_data        = $competition->get_season_by_name( (string) $season );
        $cup_season             = is_object( $cup_season_data ) ? $cup_season_data : ( (object) ( $cup_season_data ?? array() ) );
        $cup_season->venue_name = null;

        if ( isset( $cup_season->venue ) ) {
            $venue_club = $cup_season->venue ? $this->club_repository->find_by_id( (int) $cup_season->venue ) : null;
            if ( $venue_club ) {
                $cup_season->venue_name = $venue_club->shortcode;
            }
        }

        if ( ! empty( $flash_data['form_data'] ) && is_array( $flash_data['form_data'] ) ) {
            $form = $flash_data['form_data'];
            if ( isset( $form['startTime'] ) ) {
                $cup_season->starttime = $form['startTime'];
            }
            if ( isset( $form['timeIncrement'] ) ) {
                $cup_season->time_increment = $form['timeIncrement'];
            }
            if ( isset( $form['numCourtsAvailable'] ) ) {
                $cup_season->num_courts = $form['numCourtsAvailable'];
            }
        }

        $cup_season->orderofplay    = $cup_season->orderofplay ?? array();
        $cup_season->time_increment = $cup_season->time_increment ?? null;
        $cup_season->num_courts     = $cup_season->num_courts ?? null;
        $cup_season->starttime      = $cup_season->starttime ?? null;

        return $cup_season;
    }
}
