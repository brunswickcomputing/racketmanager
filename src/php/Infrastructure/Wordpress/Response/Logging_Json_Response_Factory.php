<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Response;

use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Json_Result;

/**
 * Decorator for Json_Response_Factory that logs errors.
 */
class Logging_Json_Response_Factory implements Json_Response_Factory_Interface {
    /**
     * Constructor.
     *
     * @param Json_Response_Factory_Interface $factory Decorated factory.
     */
    public function __construct( private Json_Response_Factory_Interface $factory ) {
    }

    /**
     * Create a success response.
     *
     * @param mixed|null $data        Response data.
     * @param int|null   $status_code HTTP status code.
     * @return Json_Result
     */
    public function create_success_response( mixed $data = null, ?int $status_code = 200 ): Json_Result {
        return $this->factory->create_success_response( $data, $status_code );
    }

    /**
     * Create an error response and log it.
     *
     * @param mixed|null $data        Response data.
     * @param int|null   $status_code HTTP status code.
     * @return Json_Result
     */
    public function create_error_response( mixed $data = null, ?int $status_code = null ): Json_Result {
        if ( $data ) {
            error_log( 'AJAX Fixture Error: ' . wp_json_encode( $data ) ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        }
        return $this->factory->create_error_response( $data, $status_code );
    }

    /**
     * Create a raw response.
     *
     * @param string   $content     Response content.
     * @param int|null $status_code HTTP status code.
     * @return Json_Result
     */
    public function create_raw_response( string $content, ?int $status_code = 200 ): Json_Result {
        return $this->factory->create_raw_response( $content, $status_code );
    }
}
