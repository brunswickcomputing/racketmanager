<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Domain\Shared\Utc_Year;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Application\Auth\Auth_Error_Lookup;
use Racketmanager\Presentation\Presenters\Auth_Error_Presenter;
use Racketmanager\Infrastructure\Wordpress\Messages\Email_Opt_In_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Message_Status_Lookup;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Account\Account_Request_Parser;
use Racketmanager\Domain\Communication\Ports\Message_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Public_Api;
use stdClass;

/**
 * Handles account-related AJAX requests and converts application outcomes into JSON responses.
 *
 * Provides endpoints for authentication, favourite toggling, and user message retrieval or deletion.
 * The adapter validates request nonces, reads request payloads into command objects, delegates
 * persistence operations to repositories, and returns standardised success or error responses.
 */
class Account_Ajax_Adapter {
    private const string NONCE_FIELD          = 'racketmanager_nonce';
    private const string DEFAULT_NONCE_FIELD  = 'security';
    private const string DEFAULT_NONCE_ACTION = 'ajax-nonce';

    /**
     * Initialises the service with dependencies required for security, responses, messages, users, and optional configuration.
     *
     * @param Security_Service_Interface      $security_service Security service used to perform access and authorization checks.
     * @param Json_Response_Factory_Interface $response_factory Factory used to create JSON responses.
     * @param Message_Repository_Interface    $message_repository Repository used to access message data.
     * @param User_Repository_Interface       $user_repository Repository used to access user data.
     * @param Clock_Interface                 $clock Clock port.
     * @param Option_Service|null             $option_service Optional service used to retrieve configuration options.
     *
     * @return void
     */
    public function __construct(
        private readonly Security_Service_Interface $security_service,
        private readonly Json_Response_Factory_Interface $response_factory,
        private readonly Message_Repository_Interface $message_repository,
        private readonly User_Repository_Interface $user_repository,
        private readonly Clock_Interface $clock,
        private readonly ?Option_Service $option_service = null
    ) {
    }

    /**
     * Creates an unauthorised error response for users who are not logged in.
     *
     * @return Json_Result Response indicating that authentication is required to access the requested feature.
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
     * Authenticates a user from the supplied request data and returns a JSON response for the result.
     *
     * @param array $request Request data containing nonce, login credentials, and optional redirect target.
     *
     * @return Json_Result Response containing an authentication error or the validated redirect URL after successful login.
     */
    public function login( array $request = [] ): Json_Result {
        $details = $this->verify_nonce_details( self::DEFAULT_NONCE_FIELD, self::DEFAULT_NONCE_ACTION, $request );
        if ( null !== $details ) {
            $details->status = 403;
            $details->msg    = __( 'Login failed', 'racketmanager' );

            return $this->response_factory->create_error_response( $details, 403 );
        }

        $command = Account_Request_Parser::login( $request );
        $info    = array(
            'user_login'    => $command->user_login,
            'user_password' => $command->user_password,
            'remember'      => true,
        );
        $user    = wp_signon( $info, true );

        if ( is_wp_error( $user ) ) {
            $details           = new stdClass();
            $details->error    = true;
            $details->err_flds = array();
            $details->err_msgs = array();
            foreach ( $user->errors as $field => $error ) {
                $details->err_flds[] = Auth_Error_Lookup::field( $field );
                $details->err_msgs[] = Auth_Error_Presenter::message( $field );
            }
            $details->status = 401;
            $details->msg    = __( 'Login failed', 'racketmanager' );

            return $this->response_factory->create_error_response( $details, 401 );
        }

        $redirect = $command->redirect_to ?: home_url();
        $redirect = wp_validate_redirect( $redirect, home_url() );

        return $this->response_factory->create_success_response( $redirect );
    }

    /**
     * Adds or removes a favourite item for the current user based on the request data.
     *
     * Validates the request nonce, creates an add-favourite command from the submitted data,
     * checks whether the item is already stored as a favourite, and toggles the stored user
     * metadata accordingly.
     *
     * @param array $request Request data used to validate the nonce and identify the favourite item to toggle.
     *
     * @return Json_Result Response containing either a security error or the result of the favourite toggle operation.
     */
    public function add_favourite( array $request = [] ): Json_Result {
        $security_error = $this->nonce_failure_response( self::DEFAULT_NONCE_FIELD, self::DEFAULT_NONCE_ACTION, null, $request );
        if ( $security_error ) {
            return $this->response_factory->create_error_response( $security_error->get_content()->msg, 500 );
        }

        $userid          = get_current_user_id();
        $command         = Account_Request_Parser::add_favourite( $request, $userid );
        $meta_key        = 'favourite-' . $command->type;
        $meta            = get_user_meta( $userid, $meta_key, false );
        $favourite_found = array_search( strval( $command->id ), $meta, true );

        $validator         = new stdClass();
        $validator->error  = false;
        $validator->status = 200;
        if ( ! is_numeric( $favourite_found ) ) {
            add_user_meta( $userid, $meta_key, $command->id );
            $validator->msg    = __( 'Favourite added', 'racketmanager' );
            $validator->action = 'add';
        } else {
            delete_user_meta( $userid, $meta_key, $command->id );
            $validator->msg    = __( 'Favourite removed', 'racketmanager' );
            $validator->action = 'del';
        }

        return $this->response_factory->create_success_response( $validator );
    }

    /**
     * Retrieves a user message after validating the request nonce.
     *
     * @param array $request Request data containing the nonce fields and optional message_id.
     *
     * @return Json_Result Error response when nonce validation fails, or success response containing the message status and rendered output.
     */
    public function get_user_message( array $request = [] ): Json_Result {
        $details = $this->verify_nonce_details( self::DEFAULT_NONCE_FIELD, self::DEFAULT_NONCE_ACTION, $request );
        if ( null !== $details ) {
            return $this->response_factory->create_error_response( $details->msg, (int) $details->status );
        }

        $message_id        = isset( $request['message_id'] ) ? (int) $request['message_id'] : 0;
        $message_dtl       = $message_id ? $this->message_repository->find_by_id( $message_id ) : null;
        $validator         = new stdClass();
        $validator->status = $message_dtl?->status;
        $validator->output = Template_Tag_Dispatcher::render( 'show-message', [ 'id' => $message_id ] );

        return $this->response_factory->create_success_response( $validator );
    }

    /**
     * Deletes a message after validating the request nonce and message identifier.
     *
     * @param array $request Request data containing the nonce fields and message_id.
     *
     * @return Json_Result Error response when nonce validation fails, the message_id is missing, or the message cannot be found; otherwise success response containing the deletion status and alert output.
     */
    public function delete_message( array $request = [] ): Json_Result {
        $details = $this->verify_nonce_details( self::DEFAULT_NONCE_FIELD, self::DEFAULT_NONCE_ACTION, $request );
        if ( null !== $details ) {
            return $this->response_factory->create_error_response( $details->msg, (int) $details->status );
        }

        $message_id = isset( $request['message_id'] ) ? (int) $request['message_id'] : 0;
        if ( ! $message_id ) {
            return $this->response_factory->create_error_response( __( 'No message id found in request', 'racketmanager' ), 404 );
        }

        $message_dtl = $this->message_repository->find( $message_id );
        if ( ! $message_dtl ) {
            return $this->response_factory->create_error_response( __( 'Message not found', 'racketmanager' ), 404 );
        }

        $success            = $this->message_repository->delete( $message_id );
        $alert_class        = $success ? 'success' : 'danger';
        $alert_text         = $success ? __( 'Message deleted', 'racketmanager' ) : __( 'Unable to delete message', 'racketmanager' );
        $validator          = new stdClass();
        $validator->output  = Public_Api::show_alert( $alert_text, $alert_class );
        $validator->success = $success;

        return $this->response_factory->create_success_response( $validator );
    }

    /**
     * Deletes messages of the requested type for the current user after validating the request nonce.
     *
     * @param array $request Request data containing nonce fields and the message type to delete.
     *
     * @return Json_Result Error response when validation fails, the user cannot be resolved, or message type is missing; otherwise success response containing the deletion result, message type, and rendered alert output.
     */
    public function delete_messages( array $request = [] ): Json_Result {
        $details = $this->verify_nonce_details( self::NONCE_FIELD, 'racketmanager_delete-messages', $request );
        if ( null !== $details ) {
            return $this->response_factory->create_error_response( $details, (int) $details->status );
        }

        $userid  = get_current_user_id();
        $command = Account_Request_Parser::delete_messages( $request, $userid );

        if ( ! isset( $command->message_type ) ) {
            $details         = new stdClass();
            $details->error  = true;
            $details->msg    = __( 'You must select the type of messages to delete', 'racketmanager' );
            $details->status = 401;

            return $this->response_factory->create_error_response( $details, 401 );
        }

        if ( ! $userid ) {
            $details         = new stdClass();
            $details->error  = true;
            $details->msg    = __( 'Userid not found', 'racketmanager' );
            $details->status = 404;

            return $this->response_factory->create_error_response( $details, 404 );
        }

        $user = $this->user_repository->find( $userid );
        if ( ! $user ) {
            $details         = new stdClass();
            $details->error  = true;
            $details->msg    = __( 'User not found', 'racketmanager' );
            $details->status = 404;

            return $this->response_factory->create_error_response( $details, 404 );
        }

        $message_type_name = is_numeric( $command->message_type ) ? Message_Status_Lookup::label( (int) $command->message_type ) : (string) $command->message_type;
        $success           = $this->message_repository->delete_by_user_and_type( (int) $user->id, (string) $command->message_type );

        if ( $success ) {
            $alert_class = 'success';
            $alert_text  = __( 'Messages deleted', 'racketmanager' );
        } elseif ( 0 === $success ) {
            $alert_class = 'warning';
            $alert_text  = __( 'No messages to delete', 'racketmanager' );
        } else {
            $alert_class = 'danger';
            $alert_text  = __( 'Unable to delete messages', 'racketmanager' );
        }
        $validator          = new stdClass();
        $validator->output  = Public_Api::show_alert( $alert_text, $alert_class );
        $validator->success = $success;
        $validator->type    = $message_type_name;

        return $this->response_factory->create_success_response( $validator );
    }

    /**
     * Requests a password reset for the supplied user login after validating the request nonce.
     *
     * @param array $request Request data containing the nonce fields and user login or email address.
     *
     * @return Json_Result Error response when nonce validation fails, the user login is missing, or password reset retrieval fails; otherwise success response with password reset instructions.
     */
    public function reset_password( array $request = [] ): Json_Result {
        $details = $this->verify_nonce_details( self::NONCE_FIELD, 'reset_password', $request );
        if ( null !== $details ) {
            $expired      = __( 'Form has expired. Please refresh the page and resubmit', 'racketmanager' );
            $return       = $this->reset_password_error( $expired, array() );
            $return->msg .= '. ' . $expired;

            return $this->response_factory->create_error_response( $return, 500 );
        }

        $command = Account_Request_Parser::reset_password( $request );
        if ( ! $command->user_login ) {
            $return = $this->reset_password_error( __( 'Email address not supplied', 'racketmanager' ), array( 'reset_user_login' ) );

            return $this->response_factory->create_error_response( $return, 500 );
        }

        $reset = retrieve_password( $command->user_login );
        if ( is_wp_error( $reset ) ) {
            $return = $this->reset_password_error( $reset->get_error_message(), array( 'reset_user_login' ) );

            return $this->response_factory->create_error_response( $return, 500 );
        }

        $return = array( __( 'Check your email for a link to reset your password', 'racketmanager' ) );

        return $this->response_factory->create_success_response( $return );
    }

    /**
     * Builds a structured password reset error payload understood by the front-end error handler.
     *
     * @param string $message Error message to display.
     * @param array  $fields  Field identifiers to mark as invalid.
     *
     * @return stdClass Error details containing msg, err_msgs, err_flds and status.
     */
    private function reset_password_error( string $message, array $fields ): stdClass {
        $details           = new stdClass();
        $details->error    = true;
        $details->msg      = __( 'Unable to request password reset', 'racketmanager' );
        $details->err_msgs = array( $message );
        $details->err_flds = $fields;
        $details->status   = 500;

        return $details;
    }

    /**
     * Updates the current user's account after validating the request nonce and submitted profile data.
     *
     * @param array $request Request data containing nonce fields and account profile values.
     *
     * @return Json_Result Error response when nonce validation fails, the user cannot be found, or validation errors are present; otherwise a success response indicating whether the user was updated.
     */
    public function update_account( array $request = [] ): Json_Result {
        $details = $this->verify_nonce_details( self::NONCE_FIELD, 'member_account', $request );
        if ( null !== $details ) {
            return $this->response_factory->create_error_response( $details, (int) $details->status );
        }

        $current_user = wp_get_current_user();
        $user         = $this->user_repository->find( $current_user->ID );
        if ( ! $user ) {
            $details         = new stdClass();
            $details->error  = true;
            $details->msg    = __( 'User not found', 'racketmanager' );
            $details->status = 404;

            return $this->response_factory->create_error_response( $details, 404 );
        }

        $command = Account_Request_Parser::update_account( $request );

        $valid   = true;
        $err_fld = array();
        $err_msg = array();
        if ( empty( $command->username ) ) {
            $valid     = false;
            $err_fld[] = 'username';
            $err_msg[] = Auth_Error_Presenter::message( 'empty_username' );
        }
        if ( empty( $command->firstname ) ) {
            $valid     = false;
            $err_fld[] = 'firstname';
            $err_msg[] = Auth_Error_Presenter::message( 'firstname_field_empty' );
        }
        if ( empty( $command->lastname ) ) {
            $valid     = false;
            $err_fld[] = 'lastname';
            $err_msg[] = Auth_Error_Presenter::message( 'lastname_field_empty' );
        }
        if ( empty( $command->gender ) ) {
            $valid     = false;
            $err_fld[] = 'gender';
            $err_msg[] = Auth_Error_Presenter::message( 'gender_field_empty' );
        }
        if ( empty( $command->btm ) ) {
            $player_options = $this->option_service ? $this->option_service->get_options( 'rosters' ) : [];
            if ( isset( $player_options['btm'] ) && '1' === $player_options['btm'] ) {
                $valid     = false;
                $err_fld[] = 'btm';
                $err_msg[] = Auth_Error_Presenter::message( 'btm_field_empty' );
            }
        }
        if ( $command->password !== $command->re_password ) {
            $valid     = false;
            $err_fld[] = 'password';
            $err_msg[] = Auth_Error_Presenter::message( 'password_reset_mismatch' );
        }

        $validator = new stdClass();

        if ( ! $valid ) {
            $validator->err_flds = $err_fld;
            $validator->err_msgs = $err_msg;
            $validator->error    = true;
            $validator->status   = 401;
            $validator->msg      = __( 'Errors found', 'racketmanager' );

            return $this->response_factory->create_error_response( $validator, 401 );
        }

        $user->update_profile(
            $command->username ?? '',
            $command->firstname ?? '',
            $command->lastname ?? '',
            $command->contactno,
            $command->gender,
            $command->btm,
            $command->year_of_birth,
            Utc_Year::of( $this->clock->now() ),
            $command->password ?? '',
            $command->re_password ?? '',
            $this->normalize_opt_ins( $command->opt_ins )
        );

        $saved = $this->user_repository->save( $user );

        $validator->msg   = $saved ? __( 'User updated', 'racketmanager' ) : __( 'No updates', 'racketmanager' );
        $validator->class = $saved ? 'success' : 'warning';

        return $this->response_factory->create_success_response( $validator );
    }

    /**
     * Normalises submitted email opt-in values against the available opt-in choices.
     *
     * @param mixed $opt_ins Opt-in data as a list of choice values or an associative array keyed by choice.
     *
     * @return array Normalized list of valid, unique opt-in choice keys.
     */
    private function normalize_opt_ins( mixed $opt_ins ): array {
        if ( ! is_array( $opt_ins ) || [] === $opt_ins ) {
            return array();
        }
        $choices    = array_map( 'strval', array_keys( Email_Opt_In_Lookup::all() ) );
        $normalized = array();
        if ( array_is_list( $opt_ins ) ) {
            foreach ( $opt_ins as $value ) {
                $value = (string) $value;
                if ( in_array( $value, $choices, true ) ) {
                    $normalized[] = $value;
                }
            }
            return array_values( array_unique( $normalized ) );
        }
        foreach ( $choices as $choice ) {
            if ( ! empty( $opt_ins[ $choice ] ) ) {
                $normalized[] = $choice;
            }
        }
        return $normalized;
    }

    /**
     * Creates an error response when nonce verification fails.
     *
     * @param string      $field Nonce field name to validate.
     * @param string      $action Nonce action to validate against.
     * @param string|null $override_msg Optional message used to replace the default nonce failure message.
     * @param array       $request Request data containing the nonce value.
     *
     * @return Json_Result|null Error response when nonce validation fails, or null when validation succeeds.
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
     * Validates a nonce value from the request and returns error details when validation fails.
     *
     * @param string $field Request field name containing the nonce value.
     * @param string $action Nonce action used for verification.
     * @param array  $request Request data to inspect for the nonce field.
     *
     * @return stdClass|null Null when the nonce is valid, or error details when the nonce is missing, expired, or invalid.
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
}
