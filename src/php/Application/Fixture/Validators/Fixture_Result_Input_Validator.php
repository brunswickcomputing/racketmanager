<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Validators;

use LogicException;
use Racketmanager\Application\Fixture\Ports\Fixture_Validator_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use stdClass;

/**
 * Validates input related to fixture result submission and confirmation workflows.
 *
 * Provides chainable validation for fixture identifiers, result confirmation decisions,
 * challenge comments, and request security tokens. The validator records failed fields,
 * translated error messages, an optional HTTP-style status code, and a primary message
 * that can be returned to callers or converted into a details object.
 *
 * Match validation requires a configured fixture repository. Security token validation
 * requires a configured security service and marks the request invalid when the token is
 * missing, expired, or otherwise invalid.
 *
 * @implements Fixture_Validator_Interface
 */
final class Fixture_Result_Input_Validator implements Fixture_Validator_Interface {

    public private(set) bool $error     = false;
    public private(set) array $err_flds = [];
    public private(set) array $err_msgs = [];
    public private(set) ?int $status    = null;
    public private(set) ?string $msg    = null;

    /**
     * Initialises the service with optional fixture repository and security service dependencies.
     *
     * @param Fixture_Repository_Interface|null $fixture_repository Repository used for fixture access, or null if unavailable.
     * @param Security_Service_Interface|null   $security_service Security service used for access control, or null if unavailable.
     *
     * @return void
     */
    public function __construct(
        private readonly ?Fixture_Repository_Interface $fixture_repository = null,
        private readonly ?Security_Service_Interface $security_service = null,
    ) {
    }

    /**
     * Creates a validator instance populated with error fields, messages, status, and summary message.
     *
     * @param array       $err_flds Field-specific validation errors.
     * @param array       $err_msgs Validation error messages.
     * @param int|null    $status Optional status code associated with the validation result.
     * @param bool|null   $error Optional explicit error state, or null to determine it from provided data.
     * @param string|null $msg Optional summary message, or null to use the first error message when available.
     *
     * @return self Validator instance containing the provided error data.
     */
    public static function from_errors(
        array $err_flds = [],
        array $err_msgs = [],
        ?int $status = null,
        ?bool $error = null,
        ?string $msg = null
    ): self {
        $validator           = new self();
        $validator->error    = $error ?? ( ! empty( $err_flds ) || ! empty( $err_msgs ) || ( null !== $status && $status >= 400 ) || null !== $msg );
        $validator->err_flds = $err_flds;
        $validator->err_msgs = $err_msgs;
        $validator->status   = $status;
        $validator->msg      = $msg ?? ( $err_msgs[0] ?? null );

        return $validator;
    }

    /**
     * Validates that a match ID has been provided and that the corresponding match exists.
     *
     * @param int|null $match_id Match ID to validate.
     * @param string   $error_field Field name to associate with any validation error.
     *
     * @return self Validator instance for method chaining.
     * @throws LogicException If the fixture repository has not been configured on this Fixture_Result_Input_Validator instance.
     */
    public function match( ?int $match_id, string $error_field = 'match' ): self {
        if ( empty( $match_id ) ) {
            $this->add_error( $error_field, __( 'Match id not supplied', 'racketmanager' ), 404 );
            return $this;
        }

        if ( null === $this->fixture_repository ) {
            throw new LogicException( 'Fixture repository has not been configured on this Fixture_Result_Input_Validator instance.' );
        }

        $match = $this->fixture_repository->find_by_id( $match_id );
        if ( ! $match ) {
            $this->add_error( $error_field, __( 'Match not found', 'racketmanager' ), 404 );
        }

        return $this;
    }

    /**
     * Validates the selected result confirmation action and any required challenge comments.
     *
     * @param string|null $result_confirm Result confirmation option to validate.
     * @param string|null $comments Comments provided when challenging the result.
     *
     * @return self Validator instance for method chaining.
     */
    public function result_confirm( ?string $result_confirm, ?string $comments ): self {
        if ( empty( $result_confirm ) ) {
            $this->add_error( 'resultConfirm', __( 'Either confirm or challenge result', 'racketmanager' ), 400 );
            $this->err_flds[] = 'resultChallenge';
        } elseif ( 'C' === $result_confirm ) {
            if ( empty( $comments ) ) {
                $this->add_error( 'resultConfirmComments', __( 'You must enter a reason for challenging the result', 'racketmanager' ), 400 );
            }
        } elseif ( 'A' !== $result_confirm ) {
            $this->add_error( 'resultConfirm', __( 'Invalid option selected', 'racketmanager' ), 400 );
            $this->err_flds[] = 'resultChallenge';
        }
        return $this;
    }

    /**
     * Checks that the request contains a valid security token for the specified action.
     *
     * Validates the token found in the request field against the expected action. If the
     * token is missing, empty, or invalid, the current instance is marked with a forbidden
     * status and the related error message and field are recorded.
     *
     * @param string $field Request field name containing the security token.
     * @param string $action Action name used when validating the security token.
     * @param array  $request Request data to check for the security token.
     *
     * @return self Current instance after the security token check has been applied.
     */
    public function check_security_token( string $field, string $action, array $request = [] ): self {
        $token = $request[ $field ] ?? null;

        if ( ! is_string( $token ) || '' === $token ) {
            $this->error      = true;
            $this->status     = 403;
            $this->msg        = __( 'There was a problem with your request. Please try again or refresh the page', 'racketmanager' );
            $this->err_msgs[] = $this->msg;
            $this->err_flds[] = $field;
            return $this;
        }

        $is_valid = $this->security_service && $this->security_service->verify_nonce( $token, $action );

        if ( ! $is_valid ) {
            $this->error      = true;
            $this->status     = 403;
            $this->msg        = __( 'Sorry, the action could not be completed. The link or form you are using has expired or is invalid. Please try again, or go back to the previous page and try again', 'racketmanager' );
            $this->err_msgs[] = $this->msg;
            $this->err_flds[] = $field;
        }

        return $this;
    }

    /**
     * Determines whether the current instance has recorded any errors.
     *
     * @return bool True if an error has been recorded, false otherwise.
     */
    public function has_errors(): bool {
        return $this->error;
    }

    /**
     * Gets the field names associated with recorded errors.
     *
     * @return array Error field names.
     */
    public function get_error_fields(): array {
        return $this->err_flds;
    }

    /**
     * Gets the recorded error messages.
     *
     * @return array Error messages stored for the current instance.
     */
    public function get_error_messages(): array {
        return $this->err_msgs;
    }

    /**
     * Gets the current status code.
     *
     * @return int|null Current status code, or null if no status has been set.
     */
    public function get_status(): ?int {
        return $this->status;
    }

    /**
     * Gets the first recorded error message.
     *
     * @return string|null First error message, or null when no error messages are recorded.
     */
    public function get_first_error_message(): ?string {
        return $this->err_msgs[0] ?? null;
    }

    /**
     * Gets the current result details as a response object.
     *
     * Builds an object containing the current error state, related fields,
     * error messages, status code, and primary message.
     *
     * @return object Current result details.
     */
    public function get_details(): object {
        $details           = new stdClass();
        $details->error    = $this->error;
        $details->err_flds = $this->err_flds;
        $details->err_msgs = $this->err_msgs;
        $details->msg      = $this->msg ?? ( $this->err_msgs[0] ?? null );
        $details->status   = $this->status;

        return $details;
    }

    /**
     * Adds an error message for the specified field and optionally sets the response status.
     *
     * Marks the current instance as having an error, records the affected field and message,
     * and sets the status when one is provided and no status has already been assigned.
     *
     * @param string   $field Field name associated with the error.
     * @param string   $message Error message to record.
     * @param int|null $status Optional status code to assign when no status is currently set.
     *
     * @return void
     */
    private function add_error( string $field, string $message, ?int $status = null ): void {
        $this->error      = true;
        $this->err_flds[] = $field;
        $this->err_msgs[] = $message;

        if ( null === $this->status && null !== $status ) {
            $this->status = $status;
        }
    }
}
