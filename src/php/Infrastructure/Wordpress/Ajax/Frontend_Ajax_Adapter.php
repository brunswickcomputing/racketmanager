<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Application\Ports\Json_Result;
use DomainException;
use Exception;
use LogicException;
use Racketmanager\Application\Competition\Commands\Submit_Cup_Entry_Handler;
use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;
use Racketmanager\Infrastructure\Wordpress\Request\Ajax\Tab_Request_Parser;
use Racketmanager\Infrastructure\Wordpress\Request\Competition\Competition_Request_Parser;
use Racketmanager\Application\Competition\Commands\Submit_League_Entry_Handler;
use Racketmanager\Application\General\DTOs\Player_Search_Result;
use Racketmanager\Application\Player\Commands\Update_Player_Handler;
use Racketmanager\Application\Player\Queries\Get_Player_Details_Handler;
use Racketmanager\Application\Player\Queries\Search_Players_Handler;
use Racketmanager\Infrastructure\Wordpress\Request\Player\Player_Request_Parser;
use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Player\Player_Error;
use Racketmanager\Infrastructure\Wordpress\Messages\Player_Error_Message;
use Racketmanager\Presentation\Presenters\Query_Error_Presenter;
use Racketmanager\Domain\Shared\Not_Permitted_Exception;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Updated_Exception;
use Racketmanager\Domain\Player\Exceptions\Registration_Not_Found_Exception;
use Racketmanager\Domain\Team\Exceptions\Team_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Infrastructure\Security\Target_Season_Validator;
use Racketmanager\Application\Competition\Queries\Resolve_Valid_Target_Season;
use Racketmanager\Application\Event\Queries\Event_Allowlist_Guard;
use Racketmanager\Application\Competition\Competition_Error;
use Racketmanager\Presentation\Presenters\Competition_Error_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Application\Competition\Validators\Competition_Entry_Input_Validator;
use Racketmanager\Application\Player\Validators\Player_Input_Validator;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Shortcode_Registrar;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Public_Api;
use stdClass;
use Throwable;
use function is_user_logged_in;

/**
 * Handles frontend AJAX requests for RacketManager.
 *
 * Coordinates nonce validation, request parsing, input validation, domain services,
 * repositories, command handlers, and JSON response creation for public-facing
 * operations such as team updates, player updates, competition entries,
 * registrations, player searches, fixture data, and modal responses.
 *
 * This adapter is responsible for translating raw request data into validated
 * application commands or service calls, converting domain and validation failures
 * into structured error responses, and returning successful results through the
 * configured response factory.
 */
class Frontend_Ajax_Adapter {
    private const string NONCE_FIELD          = 'racketmanager_nonce';
    private const string DEFAULT_NONCE_FIELD  = 'security';
    private const string DEFAULT_NONCE_ACTION = 'ajax-nonce';

    /**
     * Initialises the object with the services, repositories, handlers, and optional presenters required to process competition, team, player, registration, and tournament operations.
     *
     * @param Security_Service_Interface       $security_service Security service used for authorization and request validation.
     * @param Json_Response_Factory_Interface  $response_factory Factory used to create JSON responses.
     * @param Competition_Service              $competition_service Service for competition-related operations.
     * @param Team_Service                     $team_service Service for team-related operations.
     * @param Registration_Service             $registration_service Service for registration-related operations.
     * @param Tournament_Service               $tournament_service Service for tournament-related operations.
     * @param Fixture_Repository_Interface     $fixture_repository Repository for fixture data access.
     * @param Rubber_Repository_Interface      $rubber_repository Repository for rubber data access.
     * @param Search_Players_Handler           $search_players_handler Handler for searching players.
     * @param Get_Player_Details_Handler       $get_player_details_handler Handler for retrieving player details.
     * @param Submit_Cup_Entry_Handler         $submit_cup_entry_handler Handler for submitting cup entries.
     * @param Submit_League_Entry_Handler      $submit_league_entry_handler Handler for submitting league entries.
     * @param Update_Player_Handler            $update_player_handler Handler for updating player data.
     * @param Team_Repository_Interface        $team_repository Repository for team data access.
     * @param Player_Repository_Interface      $player_repository Repository for player data access.
     * @param Resolve_Valid_Target_Season      $season_resolver Resolver for valid target seasons.
     * @param League_Repository_Interface|null $league_repository Optional repository for league data access.
     * @param Event_Repository_Interface|null  $event_repository Optional repository for event data access.
     * @param Shortcode_View_Presenter|null    $view_presenter Optional presenter for shortcode views.
     *
     * @return void
     */
    public function __construct(
        private readonly Security_Service_Interface $security_service,
        private readonly Json_Response_Factory_Interface $response_factory,
        private readonly Competition_Service $competition_service,
        private readonly Team_Service $team_service,
        private readonly Registration_Service $registration_service,
        private readonly Tournament_Service $tournament_service,
        private readonly Fixture_Repository_Interface $fixture_repository,
        private readonly Rubber_Repository_Interface $rubber_repository,
        private readonly Search_Players_Handler $search_players_handler,
        private readonly Get_Player_Details_Handler $get_player_details_handler,
        private readonly Submit_Cup_Entry_Handler $submit_cup_entry_handler,
        private readonly Submit_League_Entry_Handler $submit_league_entry_handler,
        private readonly Update_Player_Handler $update_player_handler,
        private readonly Team_Repository_Interface $team_repository,
        private readonly Player_Repository_Interface $player_repository,
        private readonly Resolve_Valid_Target_Season $season_resolver,
        private readonly ?League_Repository_Interface $league_repository = null,
        private readonly ?Event_Repository_Interface $event_repository = null,
        private readonly ?Shortcode_View_Presenter $view_presenter = null
    ) {
    }

    /**
     * Creates a competition entry input validator configured with the required team, player, and event repositories.
     *
     * @return Competition_Entry_Input_Validator Validator used to validate competition entry input data.
     */
    private function create_competition_entry_validator(): Competition_Entry_Input_Validator {
        return $this->new_entry_validator();
    }

    /**
     * Reads validator details, mapping coded errors to localised text for the client.
     *
     * @param object $validator Validator exposing get_details().
     *
     * @return stdClass
     */
    private function mapped_details( object $validator ): stdClass {
        $details = $validator->get_details();
        foreach ( $details->err_codes ?? [] as $index => $code ) {
            if ( null !== $code && null !== Competition_Error::tryFrom( (string) $code ) ) {
                $details->err_msgs[ $index ] = Competition_Error_Presenter::message( (string) $code, $details->err_context[ $index ] ?? [] );
            } elseif ( null !== $code && null !== Player_Error::tryFrom( (string) $code ) ) {
                $details->err_msgs[ $index ] = Player_Error_Message::message( (string) $code, $details->err_context[ $index ] ?? [] );
            }
        }

        return $details;
    }

    /**
     * Builds the entry validator with its repositories.
     *
     * @return Competition_Entry_Input_Validator
     */
    private function new_entry_validator(): Competition_Entry_Input_Validator {
        return new Competition_Entry_Input_Validator(
            team_repository: $this->team_repository,
            player_repository: $this->player_repository,
            event_repository: $this->event_repository,
        );
    }

    /**
     * Creates a player input validator configured with the player repository for player-related validation checks.
     *
     * @return Player_Input_Validator Validator used to validate player input data.
     */
    private function create_player_input_validator(): Player_Input_Validator {
        return new Player_Input_Validator(
            player_repository: $this->player_repository,
        );
    }

    /**
     * Creates an unauthorised error response for users who are not logged in.
     *
     * @return Json_Result Error response indicating that authentication is required to access the feature.
     */
    public function logged_out(): Json_Result {
        $msg = __( 'Must be logged in to access this feature', 'racketmanager' );

        return $this->response_factory->create_error_response(
            [
                $msg,
                [],
                [],
            ],
            401
        );
    }

    /**
     * Creates an unauthorised error response for users who are not logged in, including a modal alert message indicating that authentication is required.
     *
     * @return Json_Result Error response with a 401 status code and modal alert content for unauthenticated access.
     */
    public function logged_out_modal(): Json_Result {
        $msg    = __( 'Must be logged in to access this feature', 'racketmanager' );
        $output = Public_Api::show_alert( $msg, 'danger', 'modal' );

        return $this->response_factory->create_error_response(
            [
                $msg,
                $output,
            ],
            401
        );
    }

    /**
     * Updates a team's event entry details after validating the request nonce, event, team, captain, contact information, match day, and match time.
     *
     * @param array $request Request data containing the nonce, event ID, team ID, and team entry fields to validate and update.
     *
     * @return Json_Result Success response with the update message when the team is updated, or an error response containing validation or processing details.
     * @throws Exception When an unexpected error occurs during team update processing.
     */
    public function update_team( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( $request, self::NONCE_FIELD, 'team-update' );
        if ( $security_error ) {
            return $security_error;
        }

        $validator = $this->create_competition_entry_validator();
        $event_id  = empty( $request['event_id'] ) ? null : (int) $request['event_id'];
        $team_id   = empty( $request['team_id'] ) ? null : (int) $request['team_id'];
        $validator = $validator->event( $event_id );
        $validator = $validator->team( $team_id );

        if ( empty( $validator->error ) ) {
            $field_ref    = $event_id . '-' . $team_id;
            $team_details = $this->get_team_input( $field_ref, $request );
            $validator    = $validator->captain( ! empty( $team_details->captain_id ) ? (string) $team_details->captain_id : null, $team_details->contactno, $team_details->contactemail, $field_ref, $team_details->captain_id );
            $validator    = $validator->telephone( $team_details->contactno, $field_ref );
            $validator    = $validator->email( $team_details->contactemail, ! empty( $team_details->captain_id ) ? (int) $team_details->captain_id : null, true, $field_ref );
            $validator    = $validator->match_day( $team_details->match_day, $field_ref );
            $validator    = $validator->match_time( $team_details->match_time, $field_ref );
        }
        if ( empty( $validator->error ) ) {
            try {
                $msg = $this->team_service->update_team_event(
                    (int) $team_id,
                    $event_id,
                    (int) $team_details->captain_id,
                    (string) $team_details->contactno,
                    (string) $team_details->contactemail,
                    $team_details->match_day,
                    $team_details->match_time
                );

                return $this->response_factory->create_success_response( $msg );
            } catch ( Event_Not_Found_Exception | Team_Not_Found_Exception ) {
                $validator->mark_error( __( 'Unable to update team', 'racketmanager' ) );
            }
        }

        $return = $this->mapped_details( $validator );
        if ( empty( $return->msg ) ) {
            $return->msg = __( 'Unable to update team', 'racketmanager' );
        }

        return $this->response_factory->create_error_response( $return, (int) $return->status );
    }

    /**
     * Builds a sanitised team details object from request data for the specified field reference.
     *
     * @param string $field_ref Field reference used to identify the matching request input suffix.
     * @param array  $request Request data containing team input values.
     *
     * @return object Team details object containing the parsed and sanitized input values.
     */
    private function get_team_input( string $field_ref, array $request ): object {
        $team_details               = new stdClass();
        $suffix                     = '-' . $field_ref;
        $team_details->captain_id   = empty( $request[ 'captainId' . $suffix ] ) ? null : (int) $request[ 'captainId' . $suffix ];
        $team_details->contactno    = empty( $request[ 'contactno' . $suffix ] ) ? null : sanitize_text_field( wp_unslash( (string) $request[ 'contactno' . $suffix ] ) );
        $team_details->contactemail = empty( $request[ 'contactemail' . $suffix ] ) ? null : sanitize_text_field( wp_unslash( (string) $request[ 'contactemail' . $suffix ] ) );
        $team_details->match_day    = isset( $request[ 'matchday' . $suffix ] ) ? (int) $request[ 'matchday' . $suffix ] : null;
        $team_details->match_time   = empty( $request[ 'matchtime' . $suffix ] ) ? null : sanitize_text_field( wp_unslash( (string) $request[ 'matchtime' . $suffix ] ) );

        return $team_details;
    }

    /**
     * Updates a player from the supplied request data.
     *
     * Validates the request nonce, parses the update command, and delegates the
     * update operation to the player update handler. Returns a success response
     * when the player is updated, a warning response when no update is applied, or
     * an error response containing validation details when the request cannot be
     * processed.
     *
     * @param array $request Request data used to update the player.
     *
     * @return Json_Result Response indicating success, warning, nonce failure, or validation error.
     */
    public function update_player( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( $request, self::NONCE_FIELD, 'racketmanager_update-player' );
        if ( $security_error ) {
            return $security_error;
        }

        $return    = new stdClass();
        $validator = $this->create_player_input_validator();
        $command   = Player_Request_Parser::update_player( $request );
        try {
            $this->update_player_handler->handle( $command );
            $return->msg = __( 'Player updated', 'racketmanager' );

            return $this->response_factory->create_success_response( $return );
        } catch ( Player_Not_Updated_Exception $e ) {
            $return->state = 'warning';
            $return->msg   = $e->getMessage();

            return $this->response_factory->create_success_response( $return );
        } catch ( Validation_Failed_Exception $e ) {
            $validator->import_errors( array_keys( $e->errors ), array_values( $e->errors ) );
            $validator->mark_error( __( 'Error with player details', 'racketmanager' ) );
        } catch ( Exception $e ) {
            $validator->mark_error( $e->getMessage() );
        }

        $return = $this->mapped_details( $validator );

        return $this->response_factory->create_error_response( $return, (int) $return->status );
    }

    /**
     * Retrieves the latest team information for a specified event.
     *
     * Validates the request nonce, extracts the event and team identifiers from the
     * request data, and retrieves the latest team details for the event. Returns a
     * success response containing the team information, or an error response when
     * the event or team cannot be found.
     *
     * @param array $request Request data containing the event and team identifiers.
     *
     * @return Json_Result Response containing the team information on success, or validation error details on failure.
     */
    public function get_team_event_info( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( $request );
        if ( $security_error ) {
            return $security_error;
        }

        $event_id = empty( $request['eventId'] ) ? null : (int) $request['eventId'];
        $team_id  = empty( $request['teamId'] ) ? null : (int) $request['teamId'];

        try {
            $team_details    = $this->team_service->get_latest_team_details_for_event( (int) $team_id, (int) $event_id );
            $return          = new stdClass();
            $return->message = __( 'Team information', 'racketmanager' );
            $return->info    = $team_details;

            return $this->response_factory->create_success_response( $return );
        } catch ( Event_Not_Found_Exception | Team_Not_Found_Exception $e ) {
            $validator = $this->create_competition_entry_validator();
            $validator->mark_error( $e->getMessage() );
            $return = $this->mapped_details( $validator );

            return $this->response_factory->create_error_response( $return, (int) $return->status );
        }
    }

    /**
     * Submits a cup entry from the supplied request data.
     *
     * Validates the request nonce and requires the user to be logged in before
     * parsing the cup entry command and delegating submission to the cup entry
     * handler. Returns a success response when the entry is completed, or an error
     * response containing validation details when the form cannot be processed.
     *
     * @param array $request Request data used to submit the cup entry.
     *
     * @return Json_Result Response indicating success, nonce failure, login requirement, or validation error.
     * @throws Throwable When an unexpected error occurs during cup entry submission.
     */
    public function cup_entry( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( $request, self::NONCE_FIELD, 'racketmanager_cup-entry' );
        if ( $security_error ) {
            return $security_error;
        }

        $validator = $this->create_competition_entry_validator();
        if ( ! is_user_logged_in() ) {
            $validator = $validator->logged_in_entry( new \Racketmanager\Infrastructure\Wordpress\Wp_Current_User() );
        } else {
            $command = Competition_Request_Parser::submit_cup_entry(
                $request,
                $this->security_service->get_current_user_id(),
                $this->security_service->current_user_can( 'manage_racketmanager' )
            );
            try {
                $this->submit_cup_entry_handler->handle( $command );
                $msg = __( 'Cup entry complete', 'racketmanager' );

                return $this->response_factory->create_success_response( $msg );
            } catch ( Validation_Failed_Exception $e ) {
                $validator->import_exception( $e );
                $validator->mark_error( __( 'Errors in cup entry form', 'racketmanager' ) );
            } catch ( Not_Permitted_Exception $e ) {
                $validator->import_errors( array( $e->field ), array( $this->permission_message( $e ) ) );
                $validator->mark_error( __( 'Errors in cup entry form', 'racketmanager' ) );
            } catch ( Competition_Not_Found_Exception ) {
                $validator->mark_error();
            }
            $return = $this->mapped_details( $validator );

            return $this->response_factory->create_error_response( $return, (int) $return->status );
        }

        $return = $this->mapped_details( $validator );
        if ( empty( $return->msg ) ) {
            $return->msg = __( 'Errors in entry form', 'racketmanager' );
        }

        return $this->response_factory->create_error_response( $return, (int) $return->status );
    }

    /**
     * Submits a league entry from the supplied request data.
     *
     * Validates the request nonce and requires the user to be logged in before
     * parsing the league entry command and delegating submission to the league entry
     * handler. Returns a success response when the entry is completed, or an error
     * response containing validation details when authentication, validation, or
     * competition lookup fails.
     *
     * @param array $request Request data used to submit the league entry.
     *
     * @return Json_Result Response indicating success, nonce failure, authentication failure, or validation error.
     * @throws Throwable When an unexpected error occurs during cup entry submission.
     */
    public function league_entry( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( $request, self::NONCE_FIELD, 'racketmanager_league-entry' );
        if ( $security_error ) {
            return $security_error;
        }

        $validator = $this->create_competition_entry_validator();
        if ( ! is_user_logged_in() ) {
            $validator = $validator->logged_in_entry( new \Racketmanager\Infrastructure\Wordpress\Wp_Current_User() );
        } else {
            $command = Competition_Request_Parser::submit_league_entry(
                $request,
                $this->security_service->get_current_user_id(),
                $this->security_service->current_user_can( 'manage_racketmanager' )
            );
            try {
                $this->submit_league_entry_handler->handle( $command );
                $msg = __( 'League entry complete', 'racketmanager' );

                return $this->response_factory->create_success_response( $msg );
            } catch ( Validation_Failed_Exception $e ) {
                $validator->import_exception( $e );
                $validator->mark_error( __( 'Errors in league entry form', 'racketmanager' ) );
            } catch ( Not_Permitted_Exception $e ) {
                $validator->import_errors( array( $e->field ), array( $this->permission_message( $e ) ) );
                $validator->mark_error( __( 'Errors in league entry form', 'racketmanager' ) );
            } catch ( Competition_Not_Found_Exception $e ) {
                $validator->mark_error( $e->getMessage() );
            }
            $return = $this->mapped_details( $validator );

            return $this->response_factory->create_error_response( $return, (int) $return->status );
        }

        $return = $this->mapped_details( $validator );
        if ( empty( $return->msg ) ) {
            $return->msg = __( 'Errors in entry form', 'racketmanager' );
        }

        return $this->response_factory->create_error_response( $return, (int) $return->status );
    }

    /**
     * Searches for players using the supplied request data.
     *
     * Validates the request nonce, parses the search query, and delegates the lookup
     * to the player search handler. Renders either a players list template when
     * results are found or an alert template when an alert result is returned, then
     * returns the rendered markup as a raw response.
     *
     * @param array $request Request data used to search for players.
     *
     * @return Json_Result Raw response containing the rendered search results or alert markup, or a nonce failure response.
     *
     * @throws Plugin_Exception When the search presenter is not available.
     */
    public function search_players( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_non_modal_html_response( $request );
        if ( $security_error ) {
            return $security_error;
        }

        $query  = Player_Request_Parser::search_players( $request );
        $result = $this->search_players_handler->handle( $query );

        if ( $result instanceof Player_Search_Result ) {
            $filename = ! empty( $result->template ) ? 'players-list-' . $result->template : 'players-list';
            $vm       = Shortcode_View_Model::for_template( $filename, [ 'players' => $result->players ] );
        } else {
            // Must be Alert_Result.
            $filename = ! empty( $result->template ) ? 'alert-' . $result->template : 'alert';
            $vm       = Shortcode_View_Model::for_template(
                $filename,
                [
                    'msg'   => Player_Error_Message::message( $result->msg ),
                    'class' => $result->type,
                ]
            );
        }

        if ( ! $this->view_presenter ) {
            throw new Plugin_Exception( 'Search presenter is required for Frontend_Ajax_Adapter::search_players' );
        }

        return $this->response_factory->create_raw_response( $this->view_presenter->render( $vm ) );
    }

    /**
     * Retrieves rendered tab content for the requested target.
     *
     * Validates the request nonce, resolves the requested target type and identifier,
     * validates the requested tab and optional link and season values, then renders the
     * matching tab via Template_Tag_Dispatcher::render(). Returns raw response content
     * containing the rendered tab output or an error message when the target, tab, link ID, or
     * target reference is invalid or missing.
     *
     * @param array $request Request data containing the target reference, target ID, tab name, and optional link or season values.
     *
     * @return Json_Result Raw response containing rendered tab content or an error message.
     * @throws Plugin_Exception When the target, tab, link ID, or target reference is invalid or missing.
     */
    public function tab_data( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_plain_text_response( $request );
        if ( $security_error ) {
            return $security_error;
        }

        $target     = null;
        $output     = null;
        $target_ref = isset( $request['target'] ) ? sanitize_text_field( wp_unslash( (string) $request['target'] ) ) : null;
        if ( $target_ref ) {
            $target_id = isset( $request['targetId'] ) ? (int) $request['targetId'] : ( isset( $request['id'] ) ? (int) $request['id'] : 0 );
            switch ( $target_ref ) {
                case 'competition':
                    try {
                        $target = $this->competition_service->get_by_id( $target_id );
                    } catch ( Competition_Not_Found_Exception $e ) {
                        $output = $e->getMessage();
                    }
                    break;
                case 'event':
                    try {
                        $target = $this->competition_service->get_event_by_id( $target_id );
                    } catch ( Event_Not_Found_Exception $e ) {
                        $output = $e->getMessage();
                    }
                    break;
                case 'league':
                    $target = $target_id ? $this->league_repository()->find_by_id( $target_id ) : null;
                    break;
                case 'tournament':
                    try {
                        $target = $this->tournament_service->get_tournament( $target_id );
                    } catch ( Tournament_Not_Found_Exception $e ) {
                        $output = $e->getMessage();
                    }
                    break;
                default:
                    $output = __( 'Invalid target', 'racketmanager' );
            }
            if ( $target ) {
                $tab = isset( $request['tab'] ) ? sanitize_text_field( wp_unslash( (string) $request['tab'] ) ) : null;
                if ( $tab ) {
                    $valid_tabs = [ 'clubs', 'draws', 'events', 'matches', 'players', 'teams', 'standings', 'crosstable', 'winners', 'overview', 'order_of_play', 'draw' ];
                    $tab_pos    = array_search( $tab, $valid_tabs, true );
                    $tab_name   = false !== $tab_pos ? $valid_tabs[ $tab_pos ] : null;

                    if ( ! $tab_name ) {
                        $output = __( 'Tab not valid', 'racketmanager' );
                    } else {
                        $args    = [];
                        $link_id = isset( $request['link_id'] ) ? sanitize_text_field( wp_unslash( (string) $request['link_id'] ) ) : null;
                        if ( null !== $link_id && '' !== $link_id ) {
                            if ( preg_match( '/^[A-Za-z0-9 _-]+$/', $link_id ) ) {
                                $args[ $tab ] = $link_id;
                            } else {
                                $output = __( 'Invalid link ID', 'racketmanager' );
                            }
                        }
                        if ( empty( $output ) ) {
                            $season = Tab_Request_Parser::season( $request );
                            if ( in_array( $target_ref, [ 'competition', 'tournament' ], true ) ) {
                                $valid_season = $this->season_resolver->resolve( $target, $season );
                            } elseif ( ! empty( $season ) ) {
                                $valid_season = Target_Season_Validator::validate( $target, $target_ref, $season, $this->event_repository );
                            } else {
                                $valid_season = null;
                            }
                            if ( ! empty( $valid_season ) ) {
                                $args['season'] = $valid_season;
                            }
                            if ( 'event' === $target_ref && ! Event_Allowlist_Guard::is_event_allowed( $target, $args['season'] ?? null, $this->competition_service ) ) {
                                return $this->response_factory->create_raw_response( __( 'Event not found for competition', 'racketmanager' ) );
                            }
                            $target_id_for_function = $target->id ?? ( method_exists( $target, 'get_id' ) ? $target->get_id() : $target_id );
                            $tag_args               = $args;
                            switch ( $target_ref ) {
                                case 'competition':
                                    if ( 'order_of_play' === $tab_name ) {
                                        $tag_name                   = 'orderofplay';
                                        $tag_args['competition_id'] = $target_id_for_function;
                                    } else {
                                        $tag_name       = 'competition-' . $tab_name;
                                        $tag_args['id'] = $target_id_for_function;
                                    }
                                    break;
                                case 'event':
                                    $tag_name       = ( 'draw' === $tab_name || 'draws' === $tab_name ) ? 'event-draw' : 'event-' . $tab_name;
                                    $tag_args['id'] = $target_id_for_function;
                                    break;
                                case 'tournament':
                                    if ( 'order_of_play' === $tab_name ) {
                                        $tag_name       = 'orderofplay';
                                        $tag_args['id'] = $target_id_for_function;
                                    } elseif ( 'draw' === $tab_name || 'draws' === $tab_name ) {
                                        $tag_name       = 'tournament-draws';
                                        $tag_args['id'] = $target_id_for_function;
                                    } else {
                                        $tag_name       = 'tournament-' . $tab_name;
                                        $tag_args['id'] = $target_id_for_function;
                                    }
                                    break;
                                case 'league':
                                    $league_tag_map        = [
                                        'standings'  => 'standings',
                                        'matches'    => 'matches',
                                        'crosstable' => 'crosstable',
                                        'teams'      => 'teams',
                                        'players'    => 'league-players',
                                    ];
                                    $tag_name              = $league_tag_map[ $tab_name ] ?? ( 'league-' . $tab_name );
                                    $tag_args['league_id'] = $target_id_for_function;
                                    break;
                                default:
                                    throw new Plugin_Exception( 'Unexpected value' );
                            }

                            if ( in_array( $tag_name, array_column( Shortcode_Registrar::SHORTCODE_DEFINITIONS, 0 ), true ) ) {
                                $output = Template_Tag_Dispatcher::render( $tag_name, $tag_args );
                            } else {
                                $output = __( 'Tab not valid', 'racketmanager' );
                            }
                        }
                    }
                } else {
                    $output = __( 'Tab not found', 'racketmanager' );
                }
            } elseif ( empty( $output ) ) {
                $output = __( 'Target not found', 'racketmanager' );
            }
        } else {
            $output = __( 'Target ref not found', 'racketmanager' );
        }

        return $this->response_factory->create_raw_response( (string) $output );
    }

    /**
     * Displays the team order players output for the requested event and club.
     *
     * Validates the request nonce, extracts the club and event identifiers from the
     * request data, generates the team order players content, and returns it as a
     * raw response.
     *
     * @param array $request Request data containing the club and event identifiers.
     *
     * @return Json_Result Raw response containing the generated team order players output, or a nonce failure response.
     */
    public function show_team_order_players( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_non_modal_html_response( $request );
        if ( $security_error ) {
            return $security_error;
        }

        $club_id  = isset( $request['clubId'] ) ? sanitize_text_field( wp_unslash( (string) $request['clubId'] ) ) : null;
        $event_id = isset( $request['eventId'] ) ? (int) $request['eventId'] : 0;
        $output   = Template_Tag_Dispatcher::render(
            'team-order-players',
            [
                'id'      => $event_id,
                'club_id' => $club_id,
            ]
        );

        return $this->response_factory->create_raw_response( $output );
    }

    /**
     * Validates the playing order for a team's match selection.
     *
     * Checks the request nonce, loads the related event, validates selected rubber
     * players, prevents duplicate player selections, calculates rubber WTN totals,
     * and verifies that the rubbers are in a valid playing order. When requested,
     * attempts to assign the validated players to the matching fixture team.
     *
     * @param array $request Request data containing event, team, match, rubber, player, WTN, and optional team assignment values.
     *
     * @return Json_Result Response containing validation results, updated rubber details, assignment status, or validation errors.
     */
    public function validate_team_order( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( $request );
        if ( $security_error ) {
            return $security_error;
        }

        $validator = $this->create_competition_entry_validator();
        $event_id  = isset( $request['eventId'] ) ? (int) $request['eventId'] : null;
        $team_id   = isset( $request['teamId'] ) ? (int) $request['teamId'] : null;
        $match_id  = isset( $request['matchId'] ) ? (int) $request['matchId'] : null;
        $set_team  = ! empty( $request['setTeam'] ) && sanitize_text_field( wp_unslash( (string) $request['setTeam'] ) );
        $event     = null;

        if ( $event_id ) {
            try {
                $event = $this->competition_service->get_event_by_id( $event_id );
            } catch ( Event_Not_Found_Exception $e ) {
                $validator->set_errors( 'event_id', $e->getMessage(), 404 );
            }
        } else {
            $validator->set_errors( 'event_id', __( 'Event id not supplied', 'racketmanager' ), 404 );
        }

        if ( empty( $validator->error ) ) {
            $rubber_nums = isset( $request['rubber_num'] ) ? (array) wp_unslash( $request['rubber_num'] ) : [];
            $players     = isset( $request['players'] ) ? (array) wp_unslash( $request['players'] ) : [];
            $wtns        = isset( $request['wtn'] ) ? (array) wp_unslash( $request['wtn'] ) : [];
            $rubbers     = [];
            foreach ( $rubber_nums as $rubber_num ) {
                $new_rubber             = new stdClass();
                $new_rubber->num        = $rubber_num;
                $new_rubber->players    = $players[ $rubber_num ] ?? [];
                $new_rubber->wtn        = $wtns[ $rubber_num ] ?? 0;
                $new_rubber->status     = null;
                $rubbers[ $rubber_num ] = $new_rubber;
            }
            $match_type    = substr( $event->type ?? '', 1, 1 );
            $match_players = [];
            foreach ( $rubbers as $rubber ) {
                $team_wtn = 0;
                foreach ( (array) $rubber->players as $player_ref => $player_id ) {
                    if ( $player_id ) {
                        try {
                            $player       = $this->registration_service->get_registration( (int) $player_id );
                            $player_found = in_array( $player_id, $match_players, true );
                            if ( $player_found ) {
                                $validator->set_errors( 'players_' . $rubber->num . '_' . $player_ref, __( 'Player already selected', 'racketmanager' ) );
                            } else {
                                $team_wtn       += empty( $player->wtn[ $match_type ] ) ? 40.9 : $player->wtn[ $match_type ];
                                $match_players[] = $player_id;
                            }
                        } catch ( Registration_Not_Found_Exception $e ) {
                            $validator->set_errors( 'players_' . $rubber->num . '_' . $player_ref, $e->getMessage() );
                        }
                    } else {
                        $validator->set_errors( 'players_' . $rubber->num . '_' . $player_ref, __( 'Player not selected', 'racketmanager' ) );
                    }
                }
                $rubber->wtn = round( $team_wtn, 1 );
            }
        }
        if ( empty( $validator->error ) ) {
            $valid_order = $this->check_player_order( $rubbers );
            if ( $valid_order ) {
                if ( ! empty( $set_team ) ) {
                    $updates = false;
                    if ( $match_id ) {
                        $match = $this->fixture_repository->find_by_id( $match_id );
                        if ( $match && $team_id ) {
                            if ( $team_id === (int) $match->home_team ) {
                                $opponent = 'home';
                            } elseif ( $team_id === (int) $match->away_team ) {
                                $opponent = 'away';
                            } else {
                                $opponent = null;
                            }
                            if ( $opponent ) {
                                $match_rubbers = $this->rubber_repository->find_by_fixture_id( (int) $match->get_id() );
                                $match->set_rubbers( $match_rubbers );
                                try {
                                    foreach ( $match_rubbers as $match_rubber ) {
                                        $rubber = $rubbers[ $match_rubber->rubber_number ] ?? null;
                                        if ( $rubber ) {
                                            $rubber_players              = $match_rubber->get_players();
                                            $rubber_players[ $opponent ] = $rubber->players;
                                            $match->assign_rubber_players( $match_rubber, $rubber_players );
                                            $updates = true;
                                        }
                                    }
                                    if ( $updates ) {
                                        $saved = $this->fixture_repository->save_with_rubbers( $match );
                                        if ( false === $saved ) {
                                            $return        = new stdClass();
                                            $return->msg   = __( 'Unable to set team players', 'racketmanager' );
                                            $return->error = true;

                                            return $this->response_factory->create_error_response( $return, 500 );
                                        }
                                    }
                                } catch ( DomainException $e ) {
                                    $return        = new stdClass();
                                    $return->msg   = $e->getMessage();
                                    $return->error = true;

                                    return $this->response_factory->create_error_response( $return, 422 );
                                } catch ( Database_Operation_Exception ) {
                                    $return        = new stdClass();
                                    $return->msg   = __( 'Unable to set team players', 'racketmanager' );
                                    $return->error = true;

                                    return $this->response_factory->create_error_response( $return, 500 );
                                }
                            }
                        }
                    }
                    $msg = $updates ? __( 'Team players set', 'racketmanager' ) : __( 'Valid playing order but unable to set team', 'racketmanager' );
                } else {
                    $msg = __( 'Valid playing order', 'racketmanager' );
                }
            } else {
                $msg = __( 'Invalid playing order', 'racketmanager' );
            }
            $return          = new stdClass();
            $return->rubbers = $rubbers;
            $return->msg     = $msg;
            $return->valid   = $valid_order;

            return $this->response_factory->create_success_response( $return );
        }

        if ( empty( $validator->msg ) ) {
            $validator->set_message( __( 'Unable to validate match', 'racketmanager' ) );
        }

        return $this->response_factory->create_error_response( $validator, (int) $validator->status );
    }

    /**
     * Checks whether rubbers are ordered by player WTN in ascending sequence.
     *
     * Compares each rubber with adjacent rubbers and marks each rubber with a status
     * and status class indicating whether its position is valid. Returns false when
     * any rubber is out of order.
     *
     * @param array $rubbers List of rubber objects to validate.
     *
     * @return bool True when all rubbers are in valid WTN order, otherwise false.
     */
    private function check_player_order( array $rubbers ): bool {
        $valid_order = true;
        foreach ( $rubbers as $rubber_num => $rubber ) {
            if ( isset( $rubbers[ $rubber_num + 1 ] ) ) {
                if ( $rubber->wtn <= $rubbers[ $rubber_num + 1 ]->wtn ) {
                    $rubber->status       = 'W';
                    $rubber->status_class = 'winner';
                } else {
                    $valid_order          = false;
                    $rubber->status       = 'L';
                    $rubber->status_class = 'loser';
                }
            }
            if ( empty( $rubbers[ $rubber_num - 1 ] ) ) {
                continue;
            }
            if ( $rubber->wtn >= $rubbers[ $rubber_num - 1 ]->wtn ) {
                if ( 'L' !== $rubber->status ) {
                    $rubber->status       = 'W';
                    $rubber->status_class = 'winner';
                }
            } else {
                $valid_order          = false;
                $rubber->status       = 'L';
                $rubber->status_class = 'loser';
            }
        }

        return $valid_order;
    }

    /**
     * Displays the team edit modal for the supplied request data.
     *
     * Validates the request nonce, extracts the team, event, and modal identifiers
     * from the request, renders the team edit modal content, and returns it as a raw
     * response.
     *
     * @param array $request Request data used to determine the team edit modal content.
     *
     * @return Json_Result Raw response containing the rendered team edit modal content, or a nonce failure response.
     */
    public function show_team_edit_modal( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_html_response( $request );
        if ( $security_error ) {
            return $security_error;
        }

        $team_id  = isset( $request['teamId'] ) ? (int) $request['teamId'] : 0;
        $event_id = isset( $request['eventId'] ) ? (int) $request['eventId'] : null;
        $modal    = isset( $request['modal'] ) ? sanitize_text_field( wp_unslash( (string) $request['modal'] ) ) : null;
        $output   = Template_Tag_Dispatcher::render(
            'team-edit',
            [
                'id'       => $team_id,
                'event_id' => $event_id,
                'modal'    => $modal,
            ]
        );

        return $this->response_factory->create_raw_response( $output );
    }

    /**
     * Retrieves the team match dropdown markup for an event.
     *
     * Validates the request nonce, extracts the event and team identifiers from the
     * supplied request data, and generates the matching event team match dropdown
     * output. Returns the generated markup as a raw response, or a nonce failure
     * response when validation fails.
     *
     * @param array $request Request data containing the event and optional team identifiers.
     *
     * @return Json_Result Raw response containing the dropdown markup, or a nonce failure response.
     */
    public function get_event_team_match_dropdown( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_non_modal_html_response( $request );
        if ( $security_error ) {
            return $security_error;
        }

        $team_id  = isset( $request['teamId'] ) ? (int) $request['teamId'] : null;
        $event_id = isset( $request['eventId'] ) ? (int) $request['eventId'] : 0;
        $output   = Template_Tag_Dispatcher::render(
            'event-team-matches',
            [
                'id'      => $event_id,
                'team_id' => $team_id,
            ]
        );

        return $this->response_factory->create_raw_response( $output );
    }

    /**
     * Retrieves player details for the supplied request data.
     *
     * Validates the request nonce, parses the player details query, and delegates
     * retrieval to the player details handler. Returns a success response containing
     * the JSON-encoded player details, or an empty JSON array when encoding fails.
     *
     * @param array $request Request data used to retrieve player details.
     *
     * @return Json_Result Response containing player details or a nonce failure response.
     */
    public function get_player_details( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( $request );
        if ( $security_error ) {
            return $security_error;
        }

        $query   = Player_Request_Parser::player_details( $request );
        $players = $this->get_player_details_handler->handle( $query );
        $encoded = wp_json_encode( $players );

        return $this->response_factory->create_success_response( false === $encoded ? '[]' : $encoded );
    }

    /**
     * Retrieves the configured league repository.
     *
     * Ensures a league repository dependency is available before returning it.
     * Throws a logic exception when the repository has not been configured.
     *
     * @return League_Repository_Interface League repository used to resolve league targets.
     *
     * @throws LogicException When the league repository has not been configured.
     */
    private function league_repository(): League_Repository_Interface {
        if ( null === $this->league_repository ) {
            throw new LogicException( 'Frontend_Ajax_Adapter requires a League_Repository_Interface to resolve league targets.' );
        }

        return $this->league_repository;
    }

    /**
     * Creates an error response when nonce verification fails.
     *
     * Verifies the nonce details for the supplied request, field, and action. Returns
     * null when nonce verification succeeds. When verification fails, optionally
     * replaces the failure message before creating the error response.
     *
     * @param array       $request Request data containing the nonce value.
     * @param string      $field Request field name containing the nonce.
     * @param string      $action Nonce action used for verification.
     * @param string|null $override_msg Optional message used to replace the default nonce failure message.
     *
     * @return Json_Result|null Error response for nonce failure, or null when the nonce is valid.
     */
    private function nonce_failure_response( array $request = [], string $field = self::DEFAULT_NONCE_FIELD, string $action = self::DEFAULT_NONCE_ACTION, ?string $override_msg = null ): ?Json_Result {
        $details = $this->verify_nonce_details( $request, $field, $action );
        if ( null === $details ) {
            return null;
        }
        if ( null !== $override_msg ) {
            $details->msg = $override_msg;
        }

        return $this->response_factory->create_error_response( $details, (int) $details->status );
    }

    /**
     * Creates a non-modal HTML response when nonce verification fails.
     *
     * Verifies the nonce details for the supplied request, field, and action. Returns
     * null when nonce verification succeeds, or a raw alert response when verification
     * fails.
     *
     * @param array  $request Request data containing the nonce value.
     * @param string $field Request field name used to locate the nonce.
     * @param string $action Nonce action used for verification.
     *
     * @return Json_Result|null Raw HTML error response for a nonce failure, or null when the nonce is valid.
     */
    private function nonce_failure_non_modal_html_response( array $request = [], string $field = self::DEFAULT_NONCE_FIELD, string $action = self::DEFAULT_NONCE_ACTION ): ?Json_Result {
        $details = $this->verify_nonce_details( $request, $field, $action );
        if ( null === $details ) {
            return null;
        }

        $output = Public_Api::show_alert( (string) $details->msg, 'danger' );

        return $this->response_factory->create_raw_response( $output, 200 );
    }

    /**
     * Creates a plain text response for a failed nonce validation.
     *
     * Verifies the nonce details for the supplied request, field, and action. Returns
     * null when the nonce is valid, or a raw plain text response containing the
     * failure message when validation fails.
     *
     * @param array  $request Request data containing the nonce value.
     * @param string $field Request field name used to locate the nonce.
     * @param string $action Nonce action used during verification.
     *
     * @return Json_Result|null Plain text nonce failure response, or null when the nonce is valid.
     */
    private function nonce_failure_plain_text_response( array $request = [], string $field = self::DEFAULT_NONCE_FIELD, string $action = self::DEFAULT_NONCE_ACTION ): ?Json_Result {
        $details = $this->verify_nonce_details( $request, $field, $action );
        if ( null === $details ) {
            return null;
        }

        $output = (string) $details->msg;

        return $this->response_factory->create_raw_response( $output, 200 );
    }

    /**
     * Creates an HTML response for a failed nonce validation.
     *
     * Verifies the nonce details for the supplied request, field, and action. Returns
     * null when nonce validation succeeds, or a raw response containing an alert message
     * when validation fails.
     *
     * @param array  $request Request data containing the nonce value to verify.
     * @param string $field Request field name containing the nonce value.
     * @param string $action Nonce action used during verification.
     *
     * @return Json_Result|null Raw HTML error response for nonce failure, or null when the nonce is valid.
     */
    private function nonce_failure_html_response( array $request = [], string $field = self::DEFAULT_NONCE_FIELD, string $action = self::DEFAULT_NONCE_ACTION ): ?Json_Result {
        $details = $this->verify_nonce_details( $request, $field, $action );
        if ( null === $details ) {
            return null;
        }

        $output = Public_Api::show_alert( (string) $details->msg, 'danger', 'modal' );

        return $this->response_factory->create_raw_response( $output, (int) $details->status );
    }

    /**
     * Verifies the nonce value supplied in the request.
     *
     * Checks whether the configured nonce field is present, sanitises the submitted
     * nonce value, and validates it against the specified action. Returns null when
     * the nonce is valid, or a details object describing the nonce failure when the
     * nonce is missing, expired, or invalid.
     *
     * @param array  $request Request data containing the nonce field.
     * @param string $field Request field name containing the nonce value.
     * @param string $action Nonce action used for verification.
     *
     * @return stdClass|null Null when verification succeeds, or nonce failure details when verification fails.
     */
    private function verify_nonce_details( array $request = [], string $field = self::DEFAULT_NONCE_FIELD, string $action = self::DEFAULT_NONCE_ACTION ): ?stdClass {
        $nonce_set = isset( $request[ $field ] );
        $nonce     = $request[ $field ] ?? '';
        $nonce     = is_string( $nonce ) ? sanitize_text_field( wp_unslash( $nonce ) ) : '';
        if ( '' !== $nonce && $this->security_service->verify_nonce( $nonce, $action ) ) {
            return null;
        }

        $details           = new stdClass();
        $details->error    = true;
        $details->err_flds = [];
        $details->err_msgs = [];
        $details->status   = 403;
        $details->msg      = ! $nonce_set
            ? __( 'There was a problem with your request. Please try again or refresh the page', 'racketmanager' )
            : __( 'Sorry, the action could not be completed. The link or form you are using has expired or is invalid. Please try again, or go back to the previous page and try again', 'racketmanager' );

        return $details;
    }

    /**
     * Maps a permission exception to user-visible text.
     *
     * @param Not_Permitted_Exception $e Exception.
     *
     * @return string
     */
    private function permission_message( Not_Permitted_Exception $e ): string {
        $code = null === $e->error_code ? null : Query_Error::tryFrom( $e->error_code );

        return null === $code ? $e->getMessage() : Query_Error_Presenter::message_for( $code );
    }
}
