<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Application\Ports\Json_Result;
use Exception;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query;
use InvalidArgumentException;
use Racketmanager\Infrastructure\Wordpress\Messages\Fixture_Message_Lookup;
use Racketmanager\Application\Fixture\Ports\Fixture_Maintenance_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Manager_Interface;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Details_Handler;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Details_Query;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Update_Exception;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Date_Update_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Reset_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Result_Request_Factory;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Status_Options_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Switch_Teams_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Option_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Rubber_Status_Options_Request;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Status_Update_Request;
use Racketmanager\Domain\Fixture\Fixture_Time_Parser;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Not_Found_Exception;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Validation_Exception;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Presentation\Presenters\Query_Error_Presenter;
use Racketmanager\Presentation\Presenters\Fixture_Presenter;
use Racketmanager\Public_Api;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Services\Fixture\Fixture_Detail_Service;
use Racketmanager\Application\Fixture\Validators\Fixture_Result_Input_Validator;

/**
 * Adapter for Fixture AJAX requests
 */
readonly class Fixture_Ajax_Adapter {
    /**
     * Initialise the fixture details controller with its required services.
     *
     * @param Security_Service_Interface            $security_service Service used to handle request security and authorization.
     * @param Json_Response_Factory_Interface       $response_factory Factory used to create JSON responses.
     * @param Fixture_Detail_Service                $fixture_detail_service Service used to retrieve fixture detail data.
     * @param View_Renderer_Interface               $view_renderer Renderer used to generate view output.
     * @param Fixture_Presenter                     $presenter Presenter used to format fixture data for display.
     * @param Get_Fixture_Details_Handler           $fixture_details_handler Handler used to process fixture detail queries.
     * @param Fixture_Repository_Interface          $fixture_repository Repository used to retrieve fixtures.
     * @param Rubber_Repository_Interface           $rubber_repository Repository used to retrieve rubbers.
     * @param League_Repository_Interface           $league_repository Repository used to retrieve leagues.
     * @param Event_Repository_Interface            $event_repository Repository used to retrieve events.
     * @param Fixture_Maintenance_Service_Interface $fixture_maintenance_service Service used for fixture maintenance.
     * @param Fixture_Result_Manager_Interface      $fixture_result_manager Manager used for fixture results.
     * @param Fixture_Club_Membership_Query         $club_membership Query used to check club membership.
     * @param Current_User_Interface                $current_user Current user provider.
     *
     * @return void
     */
    public function __construct(
        private Security_Service_Interface $security_service,
        private Json_Response_Factory_Interface $response_factory,
        private Fixture_Detail_Service $fixture_detail_service,
        private View_Renderer_Interface $view_renderer,
        private Fixture_Presenter $presenter,
        private Get_Fixture_Details_Handler $fixture_details_handler,
        private Fixture_Repository_Interface $fixture_repository,
        private Rubber_Repository_Interface $rubber_repository,
        private League_Repository_Interface $league_repository,
        private Event_Repository_Interface $event_repository,
        private Fixture_Maintenance_Service_Interface $fixture_maintenance_service,
        private Fixture_Result_Manager_Interface $fixture_result_manager,
        private Fixture_Club_Membership_Query $club_membership,
        private Current_User_Interface $current_user,
    ) {}

    /**
     * Build screen to allow printing of match cards
     *
     * @param array $post post data.
     *
     * @return Json_Result
     * @throws Fixture_Not_Found_Exception Fixture not found.
     */
    public function print_match_card( array $post = [] ): Json_Result {
        if ( ! $this->security_service->verify_nonce( $post['security'] ?? '', 'ajax-nonce' ) ) {
            return $this->response_factory->create_error_response( array( 'msg' => __( 'Security check failed', 'racketmanager' ) ), 403 );
        }

        try {
            $match_id = isset( $post['matchId'] ) ? intval( $post['matchId'] ) : null;
            if ( ! $match_id ) {
                throw new Fixture_Not_Found_Exception( __( 'Match id not supplied', 'racketmanager' ), 400 );
            }

            $dto = $this->fixture_detail_service->get_fixture_with_details( $match_id );
            if ( ! $dto ) {
                throw new Fixture_Not_Found_Exception( Fixture_Message_Lookup::fixture_not_found( $match_id ), 404 );
            }

            $match    = $dto->fixture;
            $template = 'match/match-card';
            if ( ! empty( $dto->league->num_rubbers ) ) {
                $match->set_rubbers( $match->get_rubbers() );
                $template = 'match/match-card-rubbers';
            }

            $vars = $this->presenter->map_to_match_card_vars( $dto, $match );

            $output = $this->view_renderer->render_to_string(
                $template,
                $vars
            );

            $response = $this->response_factory->create_raw_response( $output );
        } catch ( Fixture_Not_Found_Exception $e ) {
            $response = $this->response_factory->create_error_response( array( 'msg' => $e->getMessage() ), $e->getCode() ?: 400 );
        }

        return $response;
    }

    /**
     * Updates a fixture result from submitted post data and returns the corresponding response.
     *
     * @param array $post Submitted fixture result data, including nonce and fixture result fields.
     *
     * @return Json_Result Success response containing the updated result read model, or an error response when validation or saving fails.
     * @throws Fixture_Not_Found_Exception When the fixture is not found.
     */
    public function update_fixture_result( array $post = [] ): Json_Result {
        if ( ! $this->security_service->verify_nonce( $post['racketmanager_nonce'] ?? '', 'scores-match' ) ) {
            return $this->response_factory->create_error_response( array( 'msg' => __( 'Security check failed', 'racketmanager' ) ), 403 );
        }

        try {
            $request    = Fixture_Result_Request_Factory::fixture_result_update( $post );
            $fixture_id = $request->fixture_id;

            $fixture_repository = $this->fixture_repository();
            $fixture            = $fixture_repository->find_by_id( $fixture_id );

            if ( ! $fixture ) {
                throw new Fixture_Not_Found_Exception( Fixture_Message_Lookup::fixture_not_found( $fixture_id ), 404 );
            }

            $result_manager  = $this->get_fixture_result_manager();
            $result_response = $result_manager->handle_fixture_result_update( $fixture, $request );

            $read_model = $this->presenter->map_to_result_read_model( $fixture, $result_response, $request );

            $response = $this->response_factory->create_success_response( $read_model->to_array() );

        } catch ( Fixture_Validation_Exception $e ) {
            $response = $this->response_factory->create_error_response(
                array(
                    'msg'      => __( 'Unable to update result', 'racketmanager' ),
                    'err_msgs' => $e->get_error_msgs(),
                    'err_flds' => $e->get_error_flds(),
                ),
                400
            );
        } catch ( Fixture_Not_Found_Exception $e ) {
            $response = $this->response_factory->create_error_response( array( 'msg' => $e->getMessage() ), $e->getCode() ?: 400 );
        } catch ( Database_Operation_Exception $e ) {
            $response = $this->response_factory->create_error_response( array( 'msg' => $e->getMessage() ?: __( 'Unable to save result', 'racketmanager' ) ), 500 );
        }

        return $response;
    }


    /**
     * Builds the fixture status options modal response after validating the request nonce,
     * parsing submitted data, loading fixture details, and rendering the status options view.
     *
     * @param array $post Submitted request data used to verify security and determine the fixture status options to render.
     *
     * @return Json_Result Raw rendered modal content on success, or an error response when validation, security, or fixture lookup fails.
     * @throws Fixture_Not_Found_Exception When the fixture is not found.
     */
    public function fixture_status_options( array $post = [] ): Json_Result {
        if ( ! $this->security_service->verify_nonce( $post['security'] ?? '', 'ajax-nonce' ) ) {
            return $this->response_factory->create_error_response( array( 'msg' => __( 'Security check failed', 'racketmanager' ) ), 403 );
        }

        try {
            $request = Fixture_Status_Options_Request::from_post( $post );
            $request->validate();

            $dto = $this->fixture_detail_service->get_fixture_with_details( $request->fixture_id );
            if ( ! $dto ) {
                throw new Fixture_Not_Found_Exception( Fixture_Message_Lookup::fixture_not_found( $request->fixture_id ), 404 );
            }

            $vars = $this->presenter->map_to_status_options( $dto, $request->match_status, $request->modal );
            $html = $this->view_renderer->render_to_string( 'match/match-status-modal', $vars );

            $response = $this->response_factory->create_raw_response( $html );

        } catch ( Fixture_Validation_Exception $e ) {
            $response = $this->response_factory->create_error_response( array( 'msg' => $e->get_error_msgs()[0] ), 400 );
        } catch ( Fixture_Not_Found_Exception $e ) {
            $response = $this->response_factory->create_error_response( array( 'msg' => $e->getMessage() ), $e->getCode() ?: 500 );
        }

        return $response;
    }


    /**
     * Builds and returns the rubber status options modal response after validating the AJAX request.
     *
     * @param array $post Posted request data used to verify security, identify the rubber, and determine status options.
     *
     * @return Json_Result Raw rendered modal response on success, or an alert response when validation, lookup, or processing fails.
     * @throws Fixture_Not_Found_Exception When the fixture is not found.
     */
    public function match_rubber_status_options( array $post = [] ): Json_Result {
        if ( ! $this->security_service->verify_nonce( $post['security'] ?? '', 'ajax-nonce' ) ) {
            return $this->create_alert_response( __( 'Security check failed', 'racketmanager' ), 403 );
        }

        try {
            $request = Rubber_Status_Options_Request::from_post( $post );
            $request->validate();

            $rubber = $this->rubber_repository()->find_by_id( $request->rubber_id );
            if ( ! $rubber ) {
                throw new Fixture_Not_Found_Exception( __( 'Rubber not found', 'racketmanager' ), 404 );
            }

            $dto = $this->fixture_detail_service->get_fixture_with_details( $rubber->match_id );
            if ( ! $dto ) {
                throw new Fixture_Not_Found_Exception( __( 'Fixture not found', 'racketmanager' ), 404 );
            }

            $vars = $this->presenter->map_to_rubber_status_options( $dto, $rubber, $request->score_status, $request->modal );
            $html = $this->view_renderer->render_to_string( 'match/rubber-status-modal', $vars );

            $response = $this->response_factory->create_raw_response( $html );

        } catch ( Fixture_Validation_Exception $e ) {
            $response = $this->create_alert_response( $e->getMessage() ?: '', 400 );
        } catch ( Fixture_Not_Found_Exception $e ) {
            $response = $this->create_alert_response( $e->getMessage(), $e->getCode() ?: 401 );
        } catch ( Exception ) {
            $response = $this->create_alert_response( __( 'An unexpected error occurred', 'racketmanager' ), 500 );
        }

        return $response;
    }

    /**
     * Updates the fixture status using the provided request data.
     *
     * @param array $post Status update data for the fixture.
     *
     * @return Json_Result Response returned after handling the fixture status update.
     */
    public function set_fixture_status( array $post = [] ): Json_Result {
        return $this->handle_status_update( 'match-status', $post );
    }

    /**
     * Renders the fixture option modal response for a validated AJAX request.
     *
     * @param array $post Posted request data containing security, fixture, option, and optional template values.
     *
     * @return Json_Result Raw modal HTML response when successful, or an alert response when validation, security, lookup, or unexpected errors occur.
     * @throws Fixture_Not_Found_Exception When the fixture is not found.
     * @throws Fixture_Validation_Exception When the request is invalid.
     */
    public function show_fixture_option( array $post = [] ): Json_Result {
        if ( ! $this->security_service->verify_nonce( $post['security'] ?? '', 'ajax-nonce' ) ) {
            return $this->create_alert_response( __( 'Security check failed', 'racketmanager' ), 403 );
        }

        try {
            $request = Fixture_Option_Request::from_post( $post );
            $request->validate();

            $dto = $this->fixture_detail_service->get_fixture_with_details( $request->match_id );
            if ( ! $dto ) {
                throw new Fixture_Not_Found_Exception( __( 'Fixture not found', 'racketmanager' ), 404 );
            }

            switch ( $request->option ) {
                case 'schedule_match':
                    $title  = __( '(Re)schedule fixture', 'racketmanager' );
                    $button = __( 'Save', 'racketmanager' );
                    $action = 'setMatchDate';
                    break;
                case 'adjust_team_score':
                    $title  = __( 'Adjust team score', 'racketmanager' );
                    $button = __( 'Change Results', 'racketmanager' );
                    $action = 'adjustTeamScore';
                    break;
                case 'switch_home':
                    $title  = __( 'Switch home and away', 'racketmanager' );
                    $button = __( 'Switch', 'racketmanager' );
                    $action = 'switchHomeAway';
                    break;
                case 'reset_fixture_result':
                    $title  = __( 'Reset result', 'racketmanager' );
                    $button = __( 'Save', 'racketmanager' );
                    $action = 'resetMatchResult';
                    break;
                default:
                    throw new Fixture_Validation_Exception( [ __( 'Invalid fixture option', 'racketmanager' ) ] );
            }

            $filename = ( ! empty( $request->template ) ) ? 'match/match-option-modal-' . $request->template : 'match/match-option-modal';

            $is_selected = $this->club_membership->is_player_in_either_club(
                $dto->fixture->get_home_team(),
                $dto->fixture->get_away_team(),
                $this->current_user->id()
            );
            $vars        = $this->presenter->map_to_fixture_option_vars( $dto, $request, $title, $button, $action, $is_selected );

            $html = $this->view_renderer->render_to_string( $filename, $vars );

            $response = $this->response_factory->create_raw_response( $html );

        } catch ( Fixture_Validation_Exception $e ) {
            $response = $this->create_alert_response( $e->getMessage() ?: '', 400 );
        } catch ( Fixture_Not_Found_Exception $e ) {
            $response = $this->create_alert_response( $e->getMessage(), $e->getCode() ?: 401 );
        } catch ( Exception ) {
            $response = $this->create_alert_response( __( 'An unexpected error occurred', 'racketmanager' ), 500 );
        }

        return $response;
    }

    /**
     * Updates the rubber status for a match using the provided post data.
     *
     * @param array $post Status update data submitted for the rubber.
     *
     * @return Json_Result Response generated after handling the rubber status update.
     */
    public function set_rubber_status( array $post = [] ): Json_Result {
        return $this->handle_status_update( 'match-rubber-status', $post );
    }

    /**
     * Updates a fixture's scheduled date after validating the submitted request and nonce.
     *
     * @param array $post Posted fixture date update data.
     *
     * @return Json_Result Success response containing the updated fixture date data, or an error response when validation, security, lookup, or update fails.
     * @throws Fixture_Not_Found_Exception When the fixture is not found.
     * @throws Fixture_Validation_Exception When fixture date validation fails.
     * @throws Fixture_Update_Exception When the fixture date update operation fails.
     */
    public function set_fixture_date( array $post = [] ): Json_Result {
        if ( ! $this->security_service->verify_nonce( $post['racketmanager_nonce'] ?? '', 'match-option' ) ) {
            return $this->create_alert_response( __( 'Security check failed', 'racketmanager' ), 403 );
        }

        try {
            $request = Fixture_Date_Update_Request::from_post( $post );
            $request->validate();

            $fixture_repository = $this->fixture_repository();
            $match              = $fixture_repository->find_by_id( $request->match_id );
            if ( ! $match ) {
                throw new Fixture_Not_Found_Exception( Fixture_Message_Lookup::fixture_not_found( $request->match_id ), 404 );
            }

            $current_match_date = $match->get_date();
            $is_date_unchanged  = false;
            if ( ! empty( $current_match_date ) && ! str_starts_with( trim( (string) $current_match_date ), '0000-00-00' ) ) {
                if ( strlen( (string) $request->schedule_date ) === 10 ) {
                    $is_date_unchanged = substr( (string) $current_match_date, 0, 10 ) === $request->schedule_date;
                } else {
                    try {
                        $is_date_unchanged = Fixture_Time_Parser::to_mysql_datetime( $request->schedule_date ) === Fixture_Time_Parser::to_mysql_datetime( $current_match_date );
                    } catch ( InvalidArgumentException ) {
                        $is_date_unchanged = false;
                    }
                }
            }

            if ( $is_date_unchanged ) {
                throw new Fixture_Validation_Exception( array( __( 'Date not changed', 'racketmanager' ) ), array( 'schedule-date' ) );
            }

            if ( strlen( (string) $request->schedule_date ) === 10 ) {
                $schedule_date_fmt = mysql2date( 'D j M', $request->schedule_date );
            } else {
                $schedule_date_fmt = mysql2date( 'j F Y H:i', $request->schedule_date );
            }

            $maintenance_service = $this->get_fixture_maintenance_service();
            $updated             = $maintenance_service->update_fixture_date( $request->match_id, (string) $request->schedule_date, $match->get_date() );
            if ( ! $updated ) {
                throw new Fixture_Update_Exception( __( 'Failed to update match schedule', 'racketmanager' ) );
            }
            $maintenance_service->update_fixture_status( $request->match_id, 5 );

            $read_model = $this->presenter->map_to_date_update_read_model( $request, $schedule_date_fmt );

            $response = $this->response_factory->create_success_response( $read_model->to_array() );
        } catch ( Fixture_Not_Found_Exception $e ) {
            $response = $this->response_factory->create_error_response(
                [
                    'msg'      => $e->getMessage(),
                    'err_flds' => $e->get_error_flds(),
                    'err_msgs' => $e->get_error_msgs(),
                ],
                400
            );
        } catch ( Fixture_Validation_Exception $e ) {
            $response = $this->response_factory->create_error_response(
                array(
                    'msg'      => __( 'Unable to set fixture date', 'racketmanager' ),
                    'err_msgs' => $e->get_error_msgs(),
                    'err_flds' => $e->get_error_flds(),
                ),
                400
            );
        } catch ( Fixture_Update_Exception $e ) {
            $response = $this->response_factory->create_error_response( [ 'msg' => $e->getMessage() ], $e->getCode() ?: 400 );
        }

        return $response;
    }

    /**
     * Switch the home and away teams for a fixture after validating the request and restoring the scheduled match date.
     *
     * @param array $post Posted request data containing the nonce and fixture switch details.
     *
     * @return Json_Result Success response with updated fixture details, or an error response when validation or processing fails.
     * @throws Fixture_Not_Found_Exception When the fixture is not found.
     * @throws Fixture_Validation_Exception When the request is invalid.
     * @throws Event_Not_Found_Exception When the event is not found.
     */
    public function switch_home_away( array $post = [] ): Json_Result {
        if ( ! $this->security_service->verify_nonce( $post['racketmanager_nonce'] ?? '', 'match-option' ) ) {
            return $this->response_factory->create_error_response( array( 'msg' => __( 'Security check failed', 'racketmanager' ) ), 403 );
        }

        try {
            $request = Fixture_Switch_Teams_Request::from_post( $post );
            $request->validate();

            $fixture_repository = $this->fixture_repository();
            $fixture            = $fixture_repository->find_by_id( $request->match_id );
            if ( ! $fixture ) {
                throw new Fixture_Not_Found_Exception( Fixture_Message_Lookup::fixture_not_found( $request->match_id ), 404 );
            }

            $league_repository = $this->league_repository();
            $league            = $league_repository->find_by_id( $fixture->get_league_id() );

            $event_repository = $this->event_repository();
            $event            = $league ? $event_repository->find_by_id( $league->get_event_id() ) : null;

            if ( ! $event ) {
                throw new Event_Not_Found_Exception( __( 'Fixture event not found', 'racketmanager' ) );
            }

            $season_dtl = $event->get_season_by_name( $fixture->get_season() );
            $match_date = $season_dtl['match_dates'][ $fixture->get_match_day() - 1 ] ?? null;

            if ( ! $match_date ) {
                throw new Fixture_Validation_Exception( [ __( 'Match day not found', 'racketmanager' ) ], [ 'schedule-date' ] );
            }

            $target_date = $match_date;
            if ( ! empty( $fixture->get_start_time() ) && strlen( trim( $match_date ) ) === 10 ) {
                $target_date = Fixture_Time_Parser::merge_time_into_date( $match_date, $fixture->get_start_time() );
            }

            $maintenance_service = $this->get_fixture_maintenance_service();
            $maintenance_service->update_fixture_date( $fixture->get_id(), $target_date );
            $maintenance_service->update_fixture_teams( $fixture->get_id(), $fixture->get_away_team(), $fixture->get_home_team() );

            $details    = $this->fixture_detail_service->get_fixture_with_details( $fixture->get_id() );
            $read_model = $this->presenter->map_to_switch_teams_read_model( $fixture, $request, $details );
            $response   = $this->response_factory->create_success_response( $read_model->to_array() );
        } catch ( Fixture_Validation_Exception $e ) {
            $response = $this->response_factory->create_error_response(
                [
                    'msg'      => $e->getMessage(),
                    'err_msgs' => $e->get_error_msgs(),
                    'err_flds' => $e->get_error_flds(),
                ],
                400
            );
        } catch ( Exception $e ) {
            $response = $this->response_factory->create_error_response( [ 'msg' => $e->getMessage() ?: __( 'Unable to update switch home and away teams', 'racketmanager' ) ], $e->getCode() ?: 400 );
        }

        return $response;
    }

    /**
     * Resets the result for a fixture from submitted request data.
     *
     * @param array $post Submitted request data containing the nonce, fixture identifier, and related reset options.
     *
     * @return Json_Result Success response with reset details, or error response when security validation fails or the fixture cannot be found.
     * @throws Fixture_Not_Found_Exception When the fixture is not found.
     */
    public function reset_fixture_result( array $post = [] ): Json_Result {
        if ( ! $this->security_service->verify_nonce( $post['racketmanager_nonce'] ?? '', 'match-option' ) ) {
            return $this->response_factory->create_error_response( array( 'msg' => __( 'Security check failed', 'racketmanager' ) ), 403 );
        }

        try {
            $request = Fixture_Reset_Request::from_post( $post );

            $fixture_repository = $this->fixture_repository();
            $fixture            = $fixture_repository->find_by_id( $request->fixture_id );

            if ( ! $fixture ) {
                throw new Fixture_Not_Found_Exception( Fixture_Message_Lookup::fixture_not_found( $request->fixture_id ), 400 );
            }

            $fixture_result_manager = $this->get_fixture_result_manager();
            $result_response        = $fixture_result_manager->reset_result( $fixture );

            $message = $this->presenter->get_reset_message( $result_response->status );

            $response = $this->response_factory->create_success_response(
                [
                    'msg'      => $message,
                    'modal'    => $request->modal,
                    'match_id' => $result_response->fixture_id,
                ]
            );

        } catch ( Fixture_Not_Found_Exception $e ) {
            $response = $this->response_factory->create_error_response( array( 'msg' => $e->getMessage() ), $e->getCode() ?: 500 );
        } catch ( Database_Operation_Exception $e ) {
            $response = $this->response_factory->create_error_response( array( 'msg' => $e->getMessage() ?: __( 'Unable to reset result', 'racketmanager' ) ), 500 );
        }

        return $response;
    }

    /**
     * Creates a validator for fixtures using configured repository dependencies when available.
     *
     * @return Fixture_Result_Input_Validator Fixture validator instance.
     */
    private function create_validator(): Fixture_Result_Input_Validator {
        return new Fixture_Result_Input_Validator(
            fixture_repository: $this->fixture_repository,
            security_service: $this->security_service
        );
    }

    /**
     * Updates and renders the fixture header for the specified match.
     *
     * Validates the request security token and match identifier, retrieves fixture
     * details, maps them to a header read model, and returns a success response with
     * the rendered header. Returns an error response when validation fails or the
     * fixture cannot be found.
     *
     * @param array $post Request data containing the security token, match ID, and optional edit mode flag.
     *
     * @return Json_Result Response containing the rendered fixture header or validation error details.
     * @throws Fixture_Update_Exception When the request security token or match identifier is invalid.
     * @throws Fixture_Not_Found_Exception When the fixture is not found.
     */
    public function update_fixture_header( array $post = [] ): Json_Result {
        $validator = $this->create_validator();
        $validator->check_security_token( 'security', 'ajax-nonce', $post );

        try {
            if ( $validator->has_errors() ) {
                throw new Fixture_Update_Exception();
            }

            $match_id = isset( $post['match_id'] ) ? intval( $post['match_id'] ) : null;
            $validator->match( $match_id );

            if ( $validator->has_errors() ) {
                throw new Fixture_Not_Found_Exception();
            }

            $edit_mode = ! empty( $post['edit_mode'] ) && filter_var( $post['edit_mode'], FILTER_VALIDATE_BOOLEAN );

            $query = new Get_Fixture_Details_Query( fixture_id: $match_id );
            $dto   = $this->fixture_details_handler->handle( $query );

            if ( ! $dto ) {
                throw new Fixture_Not_Found_Exception( Fixture_Message_Lookup::fixture_not_found(), 400 );
            }

            $model  = $this->presenter->map_to_header_read_model( $dto, $edit_mode );
            $output = $this->presenter->render_header( $model );

            $response = $this->response_factory->create_success_response( $output );
        } catch ( Fixture_Update_Exception ) {
            $return   = Query_Error_Presenter::localise_details( $validator->get_details() );
            $response = $this->response_factory->create_error_response( $return, $return->status ?: 400 );
        }

        return $response;
    }

    /**
     * Updates or confirms the result for a team match from submitted post data.
     *
     * @param array $post Submitted match result data, including the security token, match identifier, and update action.
     *
     * @return Json_Result Success response containing updated validation data, rubbers, status, and warnings, or an error response when validation or saving fails.
     * @throws Fixture_Not_Found_Exception When the fixture is not found.
     * @throws Fixture_Update_Exception When the request security token or match identifier is invalid.
     */
    public function update_team_match( array $post = [] ): Json_Result {
        $validator = $this->create_validator();
        $validator->check_security_token( 'racketmanager_nonce', 'rubbers-match', $post );

        try {
            if ( $validator->has_errors() ) {
                throw new Fixture_Update_Exception();
            }

            $request = Fixture_Result_Request_Factory::team_result_update( $post );

            $fixture_repository = $this->fixture_repository();
            $fixture            = $fixture_repository->find_by_id( $request->match_id );

            if ( ! $fixture ) {
                throw new Fixture_Not_Found_Exception( Fixture_Message_Lookup::fixture_not_found( $request->match_id ), 400 );
            }

            $result_manager  = $this->get_fixture_result_manager();
            $action          = isset( $post['updateRubber'] ) ? sanitize_text_field( wp_unslash( $post['updateRubber'] ) ) : null;
            $result_response = null;

            switch ( $action ) {
                case 'results':
                    $result_response = $result_manager->handle_team_result_update( $fixture, $request );
                    break;
                case 'confirm':
                    $request         = Fixture_Result_Request_Factory::team_result_confirmation( $post );
                    $result_response = $result_manager->handle_team_result_confirmation( $fixture, $request );
                    break;
                default:
                    break;
            }

            if ( $result_response && ! empty( $result_response->error ) ) {
                Query_Error_Presenter::localise_details( $result_response );
                $status = is_numeric( $result_response->status ) ? (int) $result_response->status : 400;
                return $this->response_factory->create_error_response( $result_response, $status );
            }

            $return           = $result_response ?? new stdClass();
            $return->rubbers  = $return->rubbers ?? array();
            $return->status   = $return->status ?? 200;
            $return->warnings = $return->warnings ?? array();

            $response = $this->response_factory->create_success_response( $return );

        } catch ( Fixture_Update_Exception $e ) {
            $return = Query_Error_Presenter::localise_details( $validator->get_details() );
            if ( ! empty( $e->getMessage() ) ) {
                $return->error = true;
                $return->msg   = $e->getMessage();
            }

            if ( empty( $return->msg ) ) {
                $return->msg = __( 'Unable to save result', 'racketmanager' );
            }
            $return->rubbers = $return->rubbers ?? array();
            $response        = $this->response_factory->create_error_response( $return, $return->status ?? 400 );
        } catch ( Database_Operation_Exception $e ) {
            $return          = Query_Error_Presenter::localise_details( $validator->get_details() );
            $return->error   = true;
            $return->status  = 500;
            $return->msg     = $e->getMessage() ?: __( 'Unable to save result', 'racketmanager' );
            $return->rubbers = $return->rubbers ?? array();
            $response        = $this->response_factory->create_error_response( $return, 500 );
        }

        return $response;
    }

    /**
     * Handles a fixture status update request and returns the corresponding response.
     *
     * @param string $nonce_action The nonce action used to verify the request.
     * @param array  $post The submitted post data used to build and validate the status update request.
     *
     * @return Json_Result The success response containing the fixture status read model, or an error response when verification, validation, or lookup fails.
     * @throws Fixture_Not_Found_Exception When the fixture is not found.
     */
    private function handle_status_update( string $nonce_action, array $post = [] ): Json_Result {
        if ( ! $this->security_service->verify_nonce( $post['racketmanager_nonce'] ?? '', $nonce_action ) ) {
            return $this->response_factory->create_error_response( array( 'msg' => __( 'Security check failed', 'racketmanager' ) ), 403 );
        }

        try {
            $request = Fixture_Status_Update_Request::from_post( $post );
            $request->validate();

            $fixture_repository = $this->fixture_repository();
            $fixture            = $fixture_repository->find_by_id( $request->fixture_id );

            if ( ! $fixture ) {
                throw new Fixture_Not_Found_Exception( Fixture_Message_Lookup::fixture_not_found(), 400 );
            }

            $league_repository = $this->league_repository();
            $league            = $league_repository->find_by_id( (int) $fixture->get_league_id() );
            $num_rubbers       = $league ? (int) $league->num_rubbers : 0;

            $read_model = $this->presenter->map_to_status_read_model( $fixture, $request, $num_rubbers );

            $response = $this->response_factory->create_success_response( $read_model->to_array() );

        } catch ( Fixture_Validation_Exception $e ) {
            $response = $this->response_factory->create_error_response(
                array(
                    'msg'      => __( 'Unable to set fixture status', 'racketmanager' ),
                    'err_msgs' => $e->get_error_msgs(),
                    'err_flds' => $e->get_error_flds(),
                ),
                400
            );
        } catch ( Fixture_Not_Found_Exception $e ) {
            $response = $this->response_factory->create_error_response( array( 'msg' => $e->getMessage() ), $e->getCode() ?: 400 );
        }

        return $response;
    }

    /**
     * Creates an unauthorised error response for users who are not logged in.
     *
     * @return Json_Result The error response indicating that login is required.
     */
    public function logged_out(): Json_Result {
        $msg = __( 'Must be logged in to access this feature', 'racketmanager' );

        return $this->response_factory->create_error_response(
            array(
                $msg,
                array(),
                array(),
            ),
            401
        );
    }

    /**
     * Creates an unauthorised error response for users who are not logged in.
     *
     * @return Json_Result The error response containing the login-required message and modal alert output.
     */
    public function logged_out_modal(): Json_Result {
        $msg    = __( 'Must be logged in to access this feature', 'racketmanager' );
        $output = Public_Api::show_alert( $msg, 'danger', 'modal' );

        return $this->response_factory->create_error_response(
            array(
                $msg,
                $output,
            ),
            401
        );
    }

    /**
     * Retrieves the fixture maintenance service.
     *
     * @return Fixture_Maintenance_Service_Interface The fixture maintenance service instance.
     */
    public function get_fixture_maintenance_service(): Fixture_Maintenance_Service_Interface {
        return $this->fixture_maintenance_service;
    }

    /**
     * Retrieves the configured fixture result manager.
     *
     * @return Fixture_Result_Manager_Interface The fixture result manager instance.
     */
    public function get_fixture_result_manager(): Fixture_Result_Manager_Interface {
        return $this->fixture_result_manager;
    }

    /**
     * Retrieves the fixture repository.
     *
     * @return Fixture_Repository_Interface The fixture repository.
     */
    private function fixture_repository(): Fixture_Repository_Interface {
        return $this->fixture_repository;
    }

    /**
     * Retrieves the rubber repository.
     *
     * @return Rubber_Repository_Interface The rubber repository.
     */
    private function rubber_repository(): Rubber_Repository_Interface {
        return $this->rubber_repository;
    }

    /**
     * Retrieves the league repository.
     *
     * @return League_Repository_Interface The league repository.
     */
    private function league_repository(): League_Repository_Interface {
        return $this->league_repository;
    }

    /**
     * Retrieves the event repository.
     *
     * @return Event_Repository_Interface The event repository.
     */
    private function event_repository(): Event_Repository_Interface {
        return $this->event_repository;
    }

    /**
     * Creates a response containing a rendered danger alert modal.
     *
     * @param string $message The alert message to display.
     * @param int    $status_code The HTTP status code for the response.
     *
     * @return Json_Result The raw response containing the rendered alert modal HTML.
     */
    private function create_alert_response( string $message, int $status_code = 200 ): Json_Result {
        $vars = $this->presenter->map_to_alert( $message, 'danger' );
        $html = $this->view_renderer->render_to_string( 'alert-modal', $vars );
        return $this->response_factory->create_raw_response( $html ?: '', $status_code );
    }
}
