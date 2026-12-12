<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Response;

use Racketmanager\Application\Ports\Json_Result;

/**
 * Maps an Application Json_Result to WordPress output.
 */
final readonly class Response {
    /**
     * Constructor.
     *
     * @param Json_Result $result Result to send.
     */
    public function __construct( private Json_Result $result ) {
    }

    /**
     * Map a result to a sendable response.
     *
     * @param Json_Result $result Result to send.
     * @return self
     */
    public static function from_result( Json_Result $result ): self {
        return new self( $result );
    }

    /**
     * Send the response and headers.
     *
     * @return void
     */
    public function send(): void {
        $content     = $this->result->content;
        $status_code = $this->result->status_code;
        if ( is_array( $content ) && isset( $content['success'] ) ) {
            $data = $content['data'] ?? null;
            if ( $content['success'] ) {
                wp_send_json_success( $data, $status_code );
            } else {
                wp_send_json_error( $data, $status_code );
            }
        }

        foreach ( $this->result->headers as $name => $value ) {
            header( "$name: $value" );
        }

        if ( $status_code ) {
            status_header( $status_code );
        }

        if ( is_array( $content ) || is_object( $content ) ) {
            if ( ! headers_sent() ) {
                header( 'Content-Type: application/json; charset=UTF-8' );
            }
            echo wp_json_encode( $content );
        } else {
            echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
    }
}
