<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Application\Tournament\Commands\Create_Tournament_Payment_Command;
use Racketmanager\Application\Tournament\Commands\Create_Tournament_Payment_Handler;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Entry_Command;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Entry_Handler;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Partner_Command;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Partner_Handler;
use Racketmanager\Application\Tournament\Commands\Withdraw_Tournament_Entry_Command;
use Racketmanager\Application\Tournament\Commands\Withdraw_Tournament_Entry_Handler;
use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Parser;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Application\Finance\Exceptions\Stripe_API_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception;
use RuntimeException;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Security\Target_Season_Validator;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Application\Tournament\Validators\Tournament_Entry_Input_Validator;
use Racketmanager\Application\Tournament\Validators\Tournament_Input_Validator;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Application\Tournament\Tournament_Error;
use Racketmanager\Presentation\Presenters\Tournament_Error_Presenter;
use Racketmanager\Public_Api;
use stdClass;
use function intval;
use function is_array;
use function preg_match;

/**
 * Adapter for Tournament AJAX requests.
 */
class Tournament_Ajax_Adapter {
    private const NONCE_FIELD          = 'racketmanager_nonce';
    private const DEFAULT_NONCE_FIELD  = 'security';
    private const DEFAULT_NONCE_ACTION = 'ajax-nonce';

    /**
     * Constructor.
     *
     * @param Security_Service_Interface        $security_service                  Security service.
     * @param Json_Response_Factory_Interface   $response_factory                  Response factory.
     * @param Withdraw_Tournament_Entry_Handler $withdraw_tournament_entry_handler Withdraw handler.
     * @param Create_Tournament_Payment_Handler $create_tournament_payment_handler Payment handler.
     * @param Submit_Tournament_Partner_Handler $submit_tournament_partner_handler Partner handler.
     * @param Submit_Tournament_Entry_Handler   $submit_tournament_entry_handler   Entry handler.
     * @param Tournament_Service|null           $tournament_service                Tournament service.
     */
    public function __construct(
        private Security_Service_Interface $security_service,
        private Json_Response_Factory_Interface $response_factory,
        private Withdraw_Tournament_Entry_Handler $withdraw_tournament_entry_handler,
        private Create_Tournament_Payment_Handler $create_tournament_payment_handler,
        private Submit_Tournament_Partner_Handler $submit_tournament_partner_handler,
        private Submit_Tournament_Entry_Handler $submit_tournament_entry_handler,
        private ?Tournament_Service $tournament_service = null
    ) {
    }

    /**
     * Logged out.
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
     * Logged out modal.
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
     * Maps coded entry errors to their user text; legacy text is left unchanged.
     *
     * @param Tournament_Entry_Input_Validator $validator Validator holding the errors.
     *
     * @return stdClass
     */
    private function mapped_details( Tournament_Entry_Input_Validator $validator ): stdClass {
        $details = $validator->get_details();
        foreach ( $details->err_codes ?? [] as $index => $code ) {
            if ( null !== $code ) {
                $details->err_msgs[ $index ] = Tournament_Error_Presenter::message( (string) $code, $details->err_context[ $index ] ?? [] );
            }
        }

        return $details;
    }

    /**
     * User text per field for a validation exception; coded errors go through the presenter.
     *
     * @param Validation_Failed_Exception $e Exception raised by a service.
     *
     * @return array<string,string>
     */
    private function exception_messages( Validation_Failed_Exception $e ): array {
        $messages = [];
        foreach ( $e->errors as $field => $text ) {
            $code               = Tournament_Error::tryFrom( (string) ( $e->codes[ $field ] ?? '' ) );
            $messages[ $field ] = null === $code ? (string) $text : Tournament_Error_Presenter::message_for( $code, $e->contexts[ $field ] ?? [] );
        }

        return $messages;
    }

    /**
     * Tournament entry request.
     *
     * @param array $request Request data.
     */
    public function tournament_entry_request( array $request = [] ): Json_Result {
        $validator   = new Tournament_Entry_Input_Validator();
        $nonce_error = $this->verify_nonce_details( self::NONCE_FIELD, 'racketmanager_tournament-entry', $request );
        if ( $nonce_error ) {
            $validator->add_error( 'nonce', $nonce_error->msg, $nonce_error->status );
            $validator->set_message( $nonce_error->msg );
        }

        if ( ! $validator->has_errors() ) {
            $validator = $validator->logged_in_entry( new \Racketmanager\Infrastructure\Wordpress\Wp_Current_User() );
            if ( ! $validator->has_errors() ) {
                $command    = Tournament_Request_Parser::submit_tournament_entry( $request );
                $tournament = null;
                if ( $command->tournament_id > 0 && $this->tournament_service ) {
                    try {
                        $tournament = $this->tournament_service->get_tournament( $command->tournament_id );
                    } catch ( Tournament_Not_Found_Exception ) {
                        $tournament = null;
                    }
                }
                if ( ! $tournament ) {
                    $validator->add_error( 'tournament', __( 'Tournament not found', 'racketmanager' ), 404 );
                    $validator->set_message( __( 'Errors in tournament entry form', 'racketmanager' ) );
                } else {
                    $submitted_event_ids = array_keys( $command->entries );
                    $unavailable_events  = $this->tournament_service
                        ? $this->tournament_service->get_unavailable_entry_events( $tournament, $submitted_event_ids )
                        : $submitted_event_ids;
                    if ( ! empty( $unavailable_events ) ) {
                        $validator->add_error( 'event', __( 'Event is not open for entry in this tournament', 'racketmanager' ), 422 );
                        $validator->set_message( __( 'Errors in tournament entry form', 'racketmanager' ) );
                    }
                }

                if ( ! $validator->has_errors() ) {
                    try {
                        $response = $this->submit_tournament_entry_handler->handle( $command );
                        $return   = array();
                        array_push( $return, $response->message, $response->message_type, $response->payment_required, $response->return_link );

                        return $this->response_factory->create_success_response( $return );
                    } catch ( Validation_Failed_Exception $e ) {
                        $validator->import_exception( $e );
                        $err_msg = $this->exception_messages( $e )['tournament'] ?? '';
                        if ( empty( $err_msg ) ) {
                            $validator->set_message( __( 'Errors in tournament entry form', 'racketmanager' ) );
                        } else {
                            $validator->set_message( $err_msg );
                        }
                    } catch ( Tournament_Not_Found_Exception ) {
                        $validator->add_error( 'tournament', __( 'Tournament not found', 'racketmanager' ), 404 );
                    }
                }
            }
        }

        $return = $this->mapped_details( $validator );
        if ( empty( $return->msg ) ) {
            $return->msg = __( 'Errors in entry form', 'racketmanager' );
        }

        return $this->response_factory->create_error_response( $return, $return->status );
    }

    /**
     * Validate partner.
     *
     * @param array $request Request data.
     */
    public function validate_partner( array $request = [] ): Json_Result {
        $nonce_error = $this->verify_nonce_details( self::NONCE_FIELD, 'racketmanager_team-partner', $request );
        if ( $nonce_error ) {
            return $this->response_factory->create_error_response( $nonce_error, $nonce_error->status );
        }

        $command = Tournament_Request_Parser::submit_tournament_partner( $request );
        try {
            $this->submit_tournament_partner_handler->handle( $command );
            $return = array();
            array_push( $return, $command->modal, $command->partner_id, $command->partner_name, $command->event_id );

            return $this->response_factory->create_success_response( $return );
        } catch ( Validation_Failed_Exception $e ) {
            $validator = Tournament_Input_Validator::from_errors(
                array_keys( $e->errors ),
                array_values( $this->exception_messages( $e ) ),
                $e->getCode() ?: 400
            );
        }

        if ( empty( $validator->get_status() ) ) {
            $status = 400;
        } else {
            $status = $validator->get_status();
        }

        $return = $validator->get_details();
        if ( empty( $return->msg ) ) {
            $return->msg = $validator->get_first_error_message() ?: __( 'Errors in partnership request', 'racketmanager' );
        }

        return $this->response_factory->create_error_response( $return, $status );
    }

    /**
     * Tournament withdrawal.
     *
     * @param array $request Request data.
     */
    public function tournament_withdrawal( array $request = [] ): Json_Result {
        $nonce_error = $this->verify_nonce_details( self::DEFAULT_NONCE_FIELD, self::DEFAULT_NONCE_ACTION, $request );
        if ( $nonce_error ) {
            return $this->response_factory->create_raw_response( (string) $nonce_error->msg );
        }

        $command = Tournament_Request_Parser::withdraw_tournament_entry( $request );
        $modal   = isset( $request['modal'] ) ? sanitize_text_field( wp_unslash( $request['modal'] ) ) : null;
        $output  = Template_Tag_Dispatcher::render(
            'tournament-withdrawal',
            [
                'id'        => (int) $command->tournament_id,
                'modal'     => $modal,
                'player_id' => $command->player_id,
            ]
        );

        return $this->response_factory->create_raw_response( $output );
    }

    /**
     * Confirm tournament withdrawal.
     *
     * @param array $request Request data.
     */
    public function confirm_tournament_withdrawal( array $request = [] ): Json_Result {
        $nonce_error = $this->verify_nonce_details( self::DEFAULT_NONCE_FIELD, self::DEFAULT_NONCE_ACTION, $request );
        if ( $nonce_error ) {
            return $this->response_factory->create_error_response( $nonce_error, $nonce_error->status );
        }

        $command = Tournament_Request_Parser::withdraw_tournament_entry( $request );
        try {
            $response = $this->withdraw_tournament_entry_handler->handle( $command );
            $output   = $response
                ? __( 'Tournament withdrawal successful and refund will be issued when tournament starts', 'racketmanager' )
                : __( 'Tournament withdrawal successful', 'racketmanager' );

            return $this->response_factory->create_success_response( $output );
        } catch ( Tournament_Not_Found_Exception | Player_Not_Found_Exception $e ) {
            $validator = Tournament_Input_Validator::from_errors( [ 'tournament' ], [ $e->getMessage() ], 404 );
        } catch ( Tournament_Withdrawal_Failed_Exception $e ) {
            $validator = Tournament_Input_Validator::from_errors( [ 'tournament' ], [ $e->getMessage() ], 500 );
        } catch ( RuntimeException ) {
            $validator = Tournament_Input_Validator::from_errors( [ 'tournament' ], [ __( 'Tournament withdrawal could not be processed', 'racketmanager' ) ], 500 );
        }

        $return = $validator->get_details();
        if ( empty( $return->msg ) ) {
            $return->msg = $validator->get_first_error_message() ?: __( 'Errors in withdrawal request', 'racketmanager' );
        }

        return $this->response_factory->create_error_response( $return, $validator->get_status() ?: 400 );
    }

    /**
     * Team partner.
     *
     * @param array $request Request data.
     */
    public function team_partner( array $request = [] ): Json_Result {
        $nonce_error = $this->verify_nonce_details( self::DEFAULT_NONCE_FIELD, self::DEFAULT_NONCE_ACTION, $request );
        if ( $nonce_error ) {
            $output = Public_Api::show_alert( (string) $nonce_error->msg, 'danger', 'modal' );

            return $this->response_factory->create_raw_response( $output, (int) $nonce_error->status );
        }

        $event_id              = isset( $request['eventId'] ) ? intval( $request['eventId'] ) : 0;
        $args                  = array();
        $args['player']        = isset( $request['playerId'] ) ? intval( $request['playerId'] ) : null;
        $args['gender']        = isset( $request['gender'] ) ? sanitize_text_field( wp_unslash( $request['gender'] ) ) : null;
        $season_raw            = isset( $request['season'] ) ? sanitize_text_field( wp_unslash( (string) $request['season'] ) ) : null;
        $args['date_end']      = isset( $request['dateEnd'] ) ? intval( $request['dateEnd'] ) : null;
        $args['modal']         = isset( $request['modal'] ) ? sanitize_text_field( wp_unslash( $request['modal'] ) ) : null;
        $args['partner_id']    = isset( $request['partnerId'] ) ? intval( $request['partnerId'] ) : null;
        $tournament_id         = isset( $request['tournament_id'] ) ? intval( $request['tournament_id'] ) : ( isset( $request['tournamentId'] ) ? intval( $request['tournamentId'] ) : null );
        $args['tournament_id'] = $tournament_id;

        $valid_season = null;
        if ( null !== $season_raw ) {
            if ( $tournament_id ) {
                $tournament = null;
                if ( $this->tournament_service ) {
                    try {
                        $tournament = $this->tournament_service->get_tournament( $tournament_id );
                    } catch ( Tournament_Not_Found_Exception ) {
                        $tournament = null;
                    }
                }
                if ( $tournament ) {
                    $valid_season = Target_Season_Validator::validate( $tournament, 'tournament', $season_raw );
                }
            }
            if ( null === $valid_season && null === $tournament_id && preg_match( '/^[A-Za-z0-9 _-]+$/', $season_raw ) ) {
                $valid_season = $season_raw;
            }
        }
        $args['season'] = $valid_season;
        $args['id']     = $event_id;

        $output = Template_Tag_Dispatcher::render( 'event-partner', $args );

        return $this->response_factory->create_raw_response( $output );
    }

    /**
     * Tournament payment create.
     *
     * @param array $request Request data.
     */
    public function tournament_payment_create( array $request = [] ): Json_Result {
        $command = Tournament_Request_Parser::create_tournament_payment( $request );
        try {
            $client_secret = $this->create_tournament_payment_handler->handle( $command );

            return $this->response_factory->create_success_response( $client_secret );
        } catch ( Tournament_Not_Found_Exception | Player_Not_Found_Exception | Stripe_API_Exception | Invoice_Not_Found_Exception $e ) {
            return $this->response_factory->create_error_response( array( 'error' => $e->getMessage() ), 500 );
        }
    }

    /**
     * Verify nonce details.
     *
     * @param string $field Nonce field.
     * @param string $action Nonce action.
     * @param array  $request Request data.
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
