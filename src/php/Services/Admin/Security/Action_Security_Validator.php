<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Admin\Security;

use Racketmanager\Infrastructure\Wordpress\Request\Request_Context;
use stdClass;
use function current_user_can;
use function sanitize_text_field;
use function wp_unslash;
use function wp_verify_nonce;

/**
 * Validates nonces and user capabilities for admin security guards.
 */
final class Action_Security_Validator {

    public bool $error     = false;
    public string $msg     = '';
    public ?int $status    = null;
    public array $err_flds = [];
    public array $err_msgs = [];

    /**
     * Checks the request security token against the expected nonce action.
     *
     * Validates the nonce value from the supplied request data, or from the current
     * request context when no request array is provided. If the nonce field is
     * missing or the nonce is invalid, marks the response as an error and sets the
     * appropriate status, message, error field, and error message.
     *
     * @param string     $nonce_field Request field name containing the nonce value.
     * @param string     $nonce_action Expected nonce action used for verification.
     * @param array|null $request Optional request data to validate. Uses the current request context when null.
     *
     * @return self Current instance.
     */
    public function check_security_token( string $nonce_field = 'security', string $nonce_action = 'ajax-nonce', ?array $request = null ): self {
        $source = $request ?? Request_Context::request();
        if ( ! isset( $source[ $nonce_field ] ) ) {
            $this->error      = true;
            $this->msg        = __( 'There was a problem with your request. Please try again or refresh the page', 'racketmanager' );
            $this->status     = 403;
            $this->err_flds[] = 'security';
            $this->err_msgs[] = $this->msg;
        } elseif ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $source[ $nonce_field ] ) ), $nonce_action ) ) {
            $this->error      = true;
            $this->msg        = __( 'Sorry, the action could not be completed. The link or form you are using has expired or is invalid. Please try again, or go back to the previous page and try again', 'racketmanager' );
            $this->status     = 403;
            $this->err_flds[] = 'security';
            $this->err_msgs[] = $this->msg;
        }
        return $this;
    }

    /**
     * Checks whether the current user has the required capability.
     *
     * Validates that a capability has been provided and verifies that the current
     * user is permitted to perform the requested task. If the capability is missing
     * or the user does not have permission, marks the response as an error and sets
     * the appropriate status, message, error field, and error message.
     *
     * @param string|null $capability Capability required to perform the task.
     *
     * @return self Current instance.
     */
    public function capability( ?string $capability ): self {
        if ( empty( $capability ) ) {
            $this->error      = true;
            $this->msg        = __( 'Capability not provided', 'racketmanager' );
            $this->status     = 401;
            $this->err_flds[] = 'capability';
            $this->err_msgs[] = $this->msg;
        } elseif ( ! current_user_can( $capability ) ) {
            $this->error      = true;
            $this->msg        = __( 'You do not have permission to perform this task', 'racketmanager' );
            $this->status     = 401;
            $this->err_flds[] = 'capability';
            $this->err_msgs[] = $this->msg;
        }
        return $this;
    }

    /**
     * Gets the current response details.
     *
     * Builds and returns an object containing the response error state, status code,
     * message, error fields, and error messages.
     *
     * @return stdClass Response details object.
     */
    public function get_details(): stdClass {
        $details           = new stdClass();
        $details->error    = $this->error;
        $details->status   = $this->status;
        $details->msg      = $this->msg;
        $details->err_flds = $this->err_flds;
        $details->err_msgs = $this->err_msgs;
        return $details;
    }
}
