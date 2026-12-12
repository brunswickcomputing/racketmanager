<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Ajax;

use Racketmanager\Infrastructure\Wordpress\Response\Response;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Ajax\Ajax_Nonce_Reader;
use Racketmanager\Public_Api;

use function function_exists;
use function status_header;
use function wp_die;

/**
 * Runtime guard that validates nonces and user capabilities before AJAX controllers execute.
 */
readonly class Ajax_Request_Guard {

    /**
     * Creates an instance with the required security, response, and nonce-reading services.
     *
     * @param Security_Service_Interface      $security_service Service used to perform security-related operations.
     * @param Json_Response_Factory_Interface $response_factory Factory used to create JSON responses.
     * @param Ajax_Nonce_Reader               $nonce_reader Reader used to retrieve AJAX nonce values.
     *
     * @return void
     */
    public function __construct(
        private Security_Service_Interface $security_service,
        private Json_Response_Factory_Interface $response_factory,
        private Ajax_Nonce_Reader $nonce_reader = new Ajax_Nonce_Reader(),
    ) {}

    /**
     * Determine whether the incoming request meets the security policy.
     *
     * @param Ajax_Action_Policy        $policy  Security policy for the target AJAX action.
     * @param array<string, mixed>|null $request Optional request snapshot; if null, defaults to global request.
     *
     * @return bool True if authorized to proceed, false if denied (and 403 response emitted).
     */
    public function allow( Ajax_Action_Policy $policy, ?array $request = null ): bool {
        $nonce = $this->nonce_reader->read_nonce( $policy->nonce_field, $request );

        if ( null === $nonce || '' === $nonce || ! $this->security_service->verify_nonce( $nonce, $policy->nonce_action ) ) {
            $message = ( null === $nonce )
                ? __( 'There was a problem with your request. Please try again or refresh the page', 'racketmanager' )
                : __( 'Sorry, the action could not be completed. The link or form you are using has expired or is invalid. Please try again, or go back to the previous page and try again', 'racketmanager' );

            $this->deny( $policy->failure, $message );
            return false;
        }

        if ( ! $policy->is_public() && ! $this->has_capability( $policy->capabilities ) ) {
            $message = __( 'You do not have permission to perform this action.', 'racketmanager' );
            $this->deny( $policy->failure, $message );
            return false;
        }

        return true;
    }

    /**
     * Check whether the current user has any required capability or the administrative override.
     *
     * @param array $capabilities Allowed capabilities list.
     *
     * @return bool True if authorized.
     */
    private function has_capability( array $capabilities ): bool {
        if ( $this->security_service->current_user_can( 'manage_racketmanager' ) ) {
            return true;
        }

        return array_any( $capabilities, fn( $capability ) => $this->security_service->current_user_can( $capability ) );
    }

    /**
     * Send an HTTP 403 Forbidden response in the format defined by policy and stop execution.
     *
     * @param Ajax_Failure_Format $format  JSON error payload or modal HTML alert.
     * @param string              $message Failure message.
     */
    private function deny( Ajax_Failure_Format $format, string $message ): void {
        if ( Ajax_Failure_Format::JSON === $format ) {
            Response::from_result( $this->response_factory->create_error_response( $message, 403 ) )->send();
        } else {
            if ( function_exists( 'status_header' ) ) {
                status_header( 403 );
            }
            echo Public_Api::show_alert( $message, 'danger', 'modal' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }

        if ( function_exists( 'wp_die' ) ) {
            wp_die( '', '', [ 'response' => 403 ] );
        }
    }
}
