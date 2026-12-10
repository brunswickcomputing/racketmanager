<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Export;

use JetBrains\PhpStorm\NoReturn;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\RacketManager;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Driving/Delivery adapter for exporting data formats (calendar, fixtures, results, report-results).
 *
 * Dispatches export queries received via HTTP GET / admin actions by delegating
 * to the REST API layer, where the Export_Controller and Rest_Controller_Adapter
 * enforce authentication and route-level capabilities before calling Data_Exporter_Interface.
 */
class Export_Delivery_Adapter {

    protected ?RacketManager $racketmanager;

    /**
     * Initialise the instance with an HTTP request abstraction and optional racket manager.
     *
     * @param Http_Request_Interface $request       HTTP request abstraction.
     * @param ?RacketManager         $racketmanager The racket manager instance to assign, or null if none is provided.
     *
     * @return void
     * @throws Throwable This constructor does not throw exceptions.
     */
    public function __construct(
        private Http_Request_Interface $request,
        ?RacketManager $racketmanager = null
    ) {
        $this->racketmanager = $racketmanager;
    }

    /**
     * Handle an export request and delegate recognised export types to the REST export handler.
     *
     * @param ?array $query_params Optional query parameters to inspect; defaults to $this->request->query() when null.
     *
     * @return void
     * @throws Throwable If the configured WordPress die handler throws while handling an unknown export type.
     */
    public function handle_export( ?array $query_params = null ): void {
        $params = $query_params ?? $this->request->query();
        if ( ! isset( $params['racketmanager_export'] ) ) {
            return;
        }

        // Only enforce nonce for admin-side triggers if we are in admin.
        if ( is_admin() ) {
            check_admin_referer( 'racketmanager_export_nonce' );
        }

        $type = sanitize_text_field( wp_unslash( (string) $params['racketmanager_export'] ) );

        switch ( $type ) {
            case 'calendar':
                $this->delegate_to_rest( 'calendar', $params );
                return;
            case 'fixtures':
                $this->delegate_to_rest( 'fixtures', $params );
                return;
            case 'results':
                $this->delegate_to_rest( 'results', $params );
                return;
            case 'report_results':
                $this->delegate_to_rest( 'report-results', $params );
                return;
            default:
                wp_die( esc_html__( 'Export function not found', 'racketmanager' ) );
        }
    }

    /**
     * Send a file download response and terminate execution.
     *
     * @param string $content The response body content to output.
     * @param string $filename The filename to use in the attachment disposition header.
     * @param string $content_type The MIME content type for the response.
     *
     * @return void
     * @throws void No exceptions are thrown.
     */
    #[NoReturn]
    protected function send_response( string $content, string $filename, string $content_type ): void {
        if ( ! headers_sent() ) {
            header( 'Content-Type: ' . $content_type );
            header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        }

        echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        $this->terminate();
    }

    /**
     * Terminate execution.
     */
    #[NoReturn]
    protected function terminate(): void {
        exit();
    }

    /**
     * Delegate an export request to the REST API and send the resulting response.
     *
     * @param string $path REST export path segment to append to the export endpoint.
     * @param ?array $query_params Optional query parameters to pass to the REST request.
     *
     * @return void
     * @throws Throwable If the REST request handling or response sending raises an unexpected exception.
     */
    #[NoReturn]
    protected function delegate_to_rest( string $path, ?array $query_params = null ): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/export/' . $path );
        $request->set_query_params( $query_params ?? $this->request->query() );
        $response = rest_do_request( $request );

        if ( is_wp_error( $response ) ) {
            $status = (int) ( $response->get_error_data()['status'] ?? 500 );
            wp_die( esc_html( $response->get_error_message() ), '', array( 'response' => $status ) );
            return;
        }

        if ( $response instanceof WP_REST_Response && ( ( method_exists( $response, 'is_error' ) && $response->is_error() ) || $response->get_status() >= 400 ) ) {
            $data = $response->get_data();
            if ( is_array( $data ) && isset( $data['message'] ) ) {
                $message = (string) $data['message'];
            } elseif ( is_string( $data ) ) {
                $message = $data;
            } else {
                $message = __( 'Export request failed', 'racketmanager' );
            }
            $status = $response->get_status();
            wp_die( esc_html( $message ), '', array( 'response' => $status ) );
            return;
        }

        $headers      = $response->get_headers();
        $content_type = $headers['Content-Type'] ?? 'text/plain';
        $filename     = 'export';

        if ( isset( $headers['Content-Disposition'] ) && preg_match( '/filename="([^"]+)"/', $headers['Content-Disposition'], $matches ) ) {
            $filename = $matches[1];
        }

        $this->send_response( (string) $response->get_data(), $filename, $content_type );
    }
}
