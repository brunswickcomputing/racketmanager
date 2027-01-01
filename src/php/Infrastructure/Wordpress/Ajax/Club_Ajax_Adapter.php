<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Application\Club\Ports\Club_Validator_Factory_Interface;
use Racketmanager\Application\Club\Ports\Club_Validator_Interface;
use Racketmanager\Application\Club\Validators\Club_Input_Validator;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Already_Registered_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Updated_Exception;
use Racketmanager\Domain\Player\Exceptions\Registration_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Request\Club\Club_Request_Parser;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Presentation\Presenters\Club_Error_Presenter;
use Racketmanager\Public_Api;
use Racketmanager\Application\Club\Ports\Club_Command_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Role_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Authorization_Service_Interface;
use Racketmanager\Domain\Ports\Lta_Player_Lookup_Interface;
use stdClass;

/**
 * Adapter for Club AJAX requests.
 */
class Club_Ajax_Adapter {
    private const string NONCE_FIELD          = 'racketmanager_nonce';
    private const string DEFAULT_NONCE_FIELD  = 'security';
    private const string DEFAULT_NONCE_ACTION = 'ajax-nonce';
    private const int ERROR_STATUS            = 401;

    /**
     * Initialises the service with required dependencies for security, response handling,
     * club management, registration, user access, role access, and optional repositories/validators.
     *
     * @param Security_Service_Interface            $security_service Security service used for authorization and authentication checks.
     * @param Json_Response_Factory_Interface       $response_factory Factory used to create JSON responses.
     * @param Club_Query_Service_Interface          $club_service Service used to manage club-related operations.
     * @param Club_Command_Service_Interface        $club_command_service Club command service.
     * @param Club_Role_Service_Interface           $club_role_service Club role service.
     * @param Registration_Service_Interface        $registration_service Service used to handle registration workflows.
     * @param User_Repository_Interface             $user_repository Repository used to access user data.
     * @param Club_Role_Repository_Interface        $club_role_repository Repository used to access club role data.
     * @param Lta_Player_Lookup_Interface           $lta_player_lookup Port used to look players up in the LTA system.
     * @param Club_Authorization_Service_Interface  $club_authorization Club-level authorization service.
     * @param Player_Repository_Interface           $player_repository Repository used to access player data.
     * @param Club_Repository_Interface|null        $club_repository Optional repository used to access club data.
     * @param Club_Validator_Factory_Interface|null $club_validator_factory Optional factory used to create club validators.
     *
     * @return void
     */
    public function __construct(
        private readonly Security_Service_Interface $security_service,
        private readonly Json_Response_Factory_Interface $response_factory,
        private readonly Club_Query_Service_Interface $club_service,
        private readonly Club_Command_Service_Interface $club_command_service,
        private readonly Club_Role_Service_Interface $club_role_service,
        private readonly Registration_Service_Interface $registration_service,
        private readonly User_Repository_Interface $user_repository,
        private readonly Club_Role_Repository_Interface $club_role_repository,
        private readonly Lta_Player_Lookup_Interface $lta_player_lookup,
        private readonly Club_Authorization_Service_Interface $club_authorization,
        private readonly Player_Repository_Interface $player_repository,
        private readonly ?Club_Repository_Interface $club_repository = null,
        private readonly ?Club_Validator_Factory_Interface $club_validator_factory = null
    ) {
    }

    /**
     * Creates a club validator using the configured validator factory or repositories.
     *
     * @return Club_Validator_Interface Validator instance used to validate club-related data and operations.
     */
    private function create_validator(): Club_Validator_Interface {
        if ( null !== $this->club_validator_factory ) {
            return $this->club_validator_factory->create();
        }

        return new Club_Input_Validator(
            $this->club_role_repository,
            $this->player_repository,
            $this->user_repository,
            $this->club_repository
        );
    }

    /**
     * Creates an unauthorised error response for requests made by users who are not logged in.
     *
     * @return Json_Result Error response indicating that authentication is required.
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
     * Creates an error response for unauthenticated access to a protected feature.
     *
     * @return Json_Result Error response containing a logged-out alert message and HTTP 401 status.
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
     * Updates an existing club from request data after nonce verification and validation.
     *
     * @param array $request Request data containing the club identifier, contact details, facilities, founded year, website, address, and match secretary details.
     *
     * @return Json_Result JSON response indicating whether the club was updated, nothing changed, or validation/security failed.
     */
    public function update_club( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( self::NONCE_FIELD, 'club-update', __( 'Serious error in club update', 'racketmanager' ), $request );
        if ( $security_error ) {
            return $security_error;
        }

        $command   = Club_Request_Parser::update_club( $request );
        $validator = $this->create_validator();
        $validator = $validator->club( null !== $command->club_id ? (string) $command->club_id : null );
        $validator = $validator->address( $command->address );
        $validator = $validator->telephone( $command->match_secretary_contact_no, 'matchSecretaryContactNo', true );
        $validator = $validator->email( $command->match_secretary_email, $command->match_secretary_id, true, 'matchSecretaryEmail', true );
        $validator = $validator->match_secretary( $command->match_secretary_id, 'matchSecretaryName' );
        if ( $validator->has_errors() ) {
            $return      = $this->mapped_details( $validator );
            $return->msg = __( 'Error in club update', 'racketmanager' );

            return $this->response_factory->create_error_response( $return, $validator->get_status() );
        }

        $club         = $this->club_service->get_club( $command->club_id );
        $club_updated = clone $club;
        $club_updated->set_contact_no( $command->contact_no );
        $club_updated->set_facilities( $command->facilities );
        $club_updated->set_founded( $command->founded );
        $club_updated->set_website( $command->website );
        $club_updated->set_address( $command->address );
        $club_updated->set_match_secretary( $command->match_secretary() );
        $club_updated = $this->club_command_service->update_club( $club->id, $club_updated );

        if ( $club_updated ) {
            $return = array(
                'msg'    => __( 'Club updated', 'racketmanager' ),
                'status' => 'success',
            );
        } else {
            $return = array(
                'msg'    => __( 'Nothing to update', 'racketmanager' ),
                'status' => 'warning',
            );
        }

        return $this->response_factory->create_success_response( $return );
    }

    /**
     * Looks up a player by LTA tennis number, locally first, then in the LTA system.
     *
     * @param array $request Request data containing the LTA tennis number.
     *
     * @return Json_Result Player details, or an error when not found.
     */
    public function club_player_lookup( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( self::NONCE_FIELD, 'club-player-request', null, $request );
        if ( $security_error ) {
            return $security_error;
        }
        $club_id = isset( $request['club'] ) ? absint( $request['club'] ) : 0;
        if ( 0 === $club_id || ! $this->club_authorization->can_user_update_players( $club_id ) ) {
            return $this->lookup_error( __( 'You do not have permission to add players to this club', 'racketmanager' ), 403 );
        }
        $btm = isset( $request['btm'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( (string) $request['btm'] ) ) ) : '';
        if ( empty( $btm ) ) {
            return $this->lookup_error( __( 'LTA tennis number is required', 'racketmanager' ), 401, array( 'btm' ) );
        }
        $user = $this->player_repository->find_by_btm( $btm );
        if ( ! empty( $user->ID ) ) {
            $player = $this->player_repository->find( (int) $user->ID );
            if ( $player && $this->registration_service->is_player_registered( $club_id, (int) $player->id ) ) {
                return $this->lookup_error( __( 'Player already registered to this club', 'racketmanager' ), 401, array( 'btm' ) );
            }
            if ( $player ) {
                return $this->response_factory->create_success_response(
                    (object) array(
                        'source'        => 'local',
                        'status'        => 'success',
                        'btm'           => $btm,
                        'player_id'     => (int) $player->id,
                        'firstname'     => (string) $player->firstname,
                        'surname'       => (string) $player->surname,
                        'gender'        => (string) $player->gender,
                        'year_of_birth' => $player->get_year_of_birth(),
                        'msg'           => __( 'Player found', 'racketmanager' ),
                    )
                );
            }
        }
        if ( $this->lookup_rate_limited() ) {
            return $this->lookup_error( __( 'Too many lookups. Please wait a minute and try again', 'racketmanager' ), 429 );
        }
        $result = $this->lta_player_lookup->find_player_by_btm( $btm );
        if ( ! empty( $result['status'] ) ) {
            return $this->response_factory->create_success_response(
                (object) array(
                    'source'        => 'lta',
                    'status'        => 'success',
                    'btm'           => $btm,
                    'firstname'     => $result['firstname'] ?? '',
                    'surname'       => $result['surname'] ?? '',
                    'year_of_birth' => $result['year_of_birth'] ?? null,
                    'gender'        => '',
                    'msg'           => __( 'Player found in LTA system', 'racketmanager' ),
                )
            );
        }
        return $this->lookup_error( $result['message'] ?? __( 'Player not found', 'racketmanager' ), 404, array( 'btm' ) );
    }

    /**
     * Throttle outbound LTA lookups per user (bounded by a short-lived transient).
     *
     * @return bool True when the limit has been reached.
     */
    private function lookup_rate_limited(): bool {
        $key   = 'rm_lta_lookup_' . get_current_user_id();
        $count = (int) get_transient( $key );
        if ( $count >= 10 ) {
            return true;
        }
        set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
        return false;
    }

    /**
     * Builds a lookup error response.
     *
     * @param string $msg      Message.
     * @param int    $status   HTTP status.
     * @param array  $err_flds Fields in error.
     *
     * @return Json_Result
     */
    private function lookup_error( string $msg, int $status, array $err_flds = array() ): Json_Result {
        return $this->response_factory->create_error_response(
            (object) array(
                'error'    => true,
                'status'   => $status,
                'err_flds' => $err_flds,
                'err_msgs' => array( $msg ),
                'msg'      => $msg,
            ),
            $status
        );
    }

    /**
     * Handles a club player registration request, validates security nonce data,
     * attempts to register the current user as a player for the requested club,
     * and returns a success or error response based on the registration outcome.
     *
     * @param array $request Request data used to create the club player registration command and perform validation.
     *
     * @return Json_Result Response indicating whether the player registration request succeeded or failed.
     */
    public function club_player_request( array $request = [] ): Json_Result {
        $result = $this->nonce_failure_response( self::NONCE_FIELD, 'club-player-request', null, $request );
        if ( ! $result ) {
            $command = Club_Request_Parser::club_player_request( $request, wp_get_current_user()->ID );
            if ( empty( $command->club_id ) || ! $this->club_authorization->can_user_update_players( $command->club_id ) ) {
                return $this->registration_error_response( __( 'You do not have permission to add players to this club', 'racketmanager' ), array(), array( __( 'You do not have permission to add players to this club', 'racketmanager' ) ) );
            }
            try {
                $message = $this->registration_service->register_player_to_club( $command->club_id, $command->user_id, $request );
                $result  = $this->response_factory->create_success_response(
                    (object) array(
                        'msg'    => $message,
                        'status' => 'success',
                    )
                );
            } catch ( Validation_Failed_Exception $e ) {
                $result = $this->registration_error_response( __( 'Error in player registration', 'racketmanager' ), array_keys( $e->errors ), array_values( $e->errors ) );
            } catch ( Club_Not_Found_Exception | Player_Already_Registered_Exception | Registration_Not_Found_Exception | Player_Not_Found_Exception | Player_Not_Updated_Exception $e ) {
                $result = $this->registration_error_response( $e->getMessage(), array(), array( $e->getMessage() ) );
            }
        }
        return $result;
    }

    /**
     * Build a standard error response for player registration failures.
     *
     * @param string   $message      Headline error message.
     * @param string[] $error_fields Names of fields in error.
     * @param string[] $error_msgs   Error messages matching the fields.
     * @return Json_Result
     */
    private function registration_error_response( string $message, array $error_fields, array $error_msgs ): Json_Result {
        return $this->response_factory->create_error_response(
            (object) array(
                'error'    => true,
                'status'   => self::ERROR_STATUS,
                'err_flds' => $error_fields,
                'err_msgs' => $error_msgs,
                'msg'      => $message,
            ),
            self::ERROR_STATUS
        );
    }

    /**
     * Removes one or more players from a club registration request after validating the nonce.
     *
     * @param array $request Request data containing the nonce and player registration identifiers to remove.
     *
     * @return Json_Result Success response indicating whether players were removed or no players were selected.
     */
    public function club_player_remove( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( self::NONCE_FIELD, 'club-player-remove', null, $request );
        if ( $security_error ) {
            return $security_error;
        }

        $command = Club_Request_Parser::club_players_remove( $request, wp_get_current_user()->ID );
        $deleted = 0;
        foreach ( $command->club_player_ids as $club_player_id ) {
            $this->registration_service->remove_registration( $club_player_id, $command->user_id );
            ++$deleted;
        }

        if ( $deleted ) {
            $msg = _n( 'Player removed', 'Players removed', $deleted, 'racketmanager' );
        } else {
            $msg = __( 'No players selected for removal', 'racketmanager' );
        }

        return $this->response_factory->create_success_response( $msg );
    }

    /**
     * Displays a club role modal after validating the request nonce and preparing request data.
     *
     * @param array $request Request data containing the club role identifier and modal name.
     *
     * @return Json_Result Raw response containing the rendered club role modal, or a security error response when nonce validation fails.
     */
    public function show_club_role_modal( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_html_response( self::DEFAULT_NONCE_FIELD, self::DEFAULT_NONCE_ACTION, $request );
        if ( $security_error ) {
            return $security_error;
        }

        $club_role_id = isset( $request['clubRoleId'] ) ? intval( $request['clubRoleId'] ) : null;
        $modal        = isset( $request['modal'] ) ? sanitize_text_field( wp_unslash( $request['modal'] ) ) : null;
        $output       = Template_Tag_Dispatcher::render(
            'club-role-modal',
            [
                'id'    => (int) $club_role_id,
                'modal' => $modal,
            ]
        );

        return $this->response_factory->create_raw_response( $output );
    }

    /**
     * Sets or updates a club role assignment from request data, including nonce validation,
     * command validation, optional user reassignment, and contact detail updates.
     *
     * @param array $request Request data containing nonce, club role, club, user, contact number, and email values.
     *
     * @return Json_Result JSON response indicating whether the club role was updated, no changes were made, or validation/security failed.
     */
    public function set_club_role( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( self::NONCE_FIELD, 'racketmanager_club-role-update', null, $request );
        if ( $security_error ) {
            return $security_error;
        }

        $command   = Club_Request_Parser::set_club_role( $request );
        $validator = $this->create_validator();
        $validator = $validator->club( null !== $command->club_id ? (string) $command->club_id : null );
        $validator = $validator->club_role( $command->club_role_id );
        $validator = $validator->user( $command->user_id );
        $validator = $validator->telephone( $command->contact_no, 'contactno', true );
        $validator = $validator->email( $command->email, $command->user_id, true, 'contactemail', true );
        if ( $validator->has_errors() ) {
            $return = $this->mapped_details( $validator );
            if ( empty( $return->msg ) ) {
                $return->msg = __( 'Unable to set club role', 'racketmanager' );
            }

            return $this->response_factory->create_error_response( $return, $validator->get_status() );
        }

        $updates   = false;
        $user      = $this->user_repository->find( (int) $command->user_id );
        $club_role = $this->club_role_repository->find( (int) $command->club_role_id );
        if ( $club_role && $club_role->user->id !== $command->user_id ) {
            $club_role = $this->club_role_service->reassign_role_user( $command->club_role_id, $command->user_id );
            if ( $club_role ) {
                $updates = true;
            }
        }
        if ( $user ) {
            $user_updates = $this->user_repository->update_contact(
                $user,
                $command->contact_no ?? '',
                $command->email ?? ''
            );
            if ( $user_updates ) {
                $updates = true;
            }
        }

        $return         = new stdClass();
        $return->msg    = $updates ? __( 'Club role updated', 'racketmanager' ) : __( 'No updates', 'racketmanager' );
        $return->status = $updates ? 'success' : 'warning';

        return $this->response_factory->create_success_response( $return );
    }

    /**
     * Creates an error response for a failed nonce verification.
     *
     * @param string      $field The request field containing the nonce value.
     * @param string      $action The nonce action to verify against.
     * @param string|null $override_msg Optional message to use instead of the default failure message.
     * @param array       $request Optional request data used during nonce verification.
     *
     * @return Json_Result|null Error response when nonce verification fails, or null when verification succeeds.
     */
    private function nonce_failure_response( string $field, string $action, ?string $override_msg = null, array $request = [] ): ?Json_Result {
        $details = $this->verify_nonce_details( $field, $action, $request );
        if ( null === $details ) {
            return null;
        }
        if ( null !== $override_msg ) {
            $details->msg = $override_msg;
        }

        return $this->response_factory->create_error_response( $details, $details->status );
    }

    /**
     * Creates an HTML alert response for a failed nonce verification.
     *
     * @param string $field The request field containing the nonce value.
     * @param string $action The nonce action to verify against.
     * @param array  $request Optional request data used during nonce verification.
     *
     * @return Json_Result|null Raw HTML response when nonce verification fails, or null when verification succeeds.
     */
    private function nonce_failure_html_response( string $field, string $action, array $request = [] ): ?Json_Result {
        $details = $this->verify_nonce_details( $field, $action, $request );
        if ( null === $details ) {
            return null;
        }

        $output = Public_Api::show_alert( (string) $details->msg, 'danger', 'modal' );

        return $this->response_factory->create_raw_response( $output, (int) $details->status );
    }

    /**
     * Verifies nonce request details and builds failure information when validation fails.
     *
     * @param string $field The request field expected to contain the nonce value.
     * @param string $action The nonce action to validate against.
     * @param array  $request Optional request data containing the nonce field.
     *
     * @return stdClass|null Failure details when the nonce is missing or invalid, or null when verification succeeds.
     */
    private function verify_nonce_details( string $field, string $action, array $request = [] ): ?stdClass {
        $nonce_set = isset( $request[ $field ] );
        $nonce     = $request[ $field ] ?? '';
        $nonce     = is_string( $nonce ) ? sanitize_text_field( wp_unslash( $nonce ) ) : '';
        if ( '' !== $nonce && $this->security_service->verify_nonce( $nonce, $action ) ) {
            return null;
        }

        $details           = new stdClass();
        $details->error    = true;
        $details->err_flds = array();
        $details->err_msgs = array();
        $details->status   = 403;
        $details->msg      = ! $nonce_set
            ? __( 'There was a problem with your request. Please try again or refresh the page', 'racketmanager' )
            : __( 'Sorry, the action could not be completed. The link or form you are using has expired or is invalid. Please try again, or go back to the previous page and try again', 'racketmanager' );

        return $details;
    }

    /**
     * Reads validator details, mapping coded errors to localised text for the client.
     *
     * @param Club_Validator_Interface $validator Club validator.
     *
     * @return stdClass
     */
    private function mapped_details( Club_Validator_Interface $validator ): stdClass {
        $details = $validator->get_details();
        foreach ( $details->err_msgs ?? array() as $index => $code ) {
            $details->err_msgs[ $index ] = Club_Error_Presenter::message( (string) $code, $details->err_context[ $index ] ?? array() );
        }

        return $details;
    }
}
