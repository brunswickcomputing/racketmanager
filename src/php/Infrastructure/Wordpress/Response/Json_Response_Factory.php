<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Response;

use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Json_Result;

/**
 * Factory for creating and sending JSON responses for WordPress AJAX
 */
class Json_Response_Factory implements Json_Response_Factory_Interface {
    /**
     * Create a success response
     *
     * @param mixed|null $data        Response data.
     * @param int|null   $status_code HTTP status code.
     * @return Json_Result
     */
    public function create_success_response( mixed $data = null, ?int $status_code = 200 ): Json_Result {
        $response = [
            'success' => true,
        ];

        if ( isset( $data ) ) {
            $response['data'] = $data;
        }

        return new Json_Result( $response, $status_code );
    }

    /**
     * Create an error response
     *
     * @param mixed|null $data        Response data.
     * @param int|null   $status_code HTTP status code.
     * @return Json_Result
     */
    public function create_error_response( mixed $data = null, ?int $status_code = null ): Json_Result {
        $response = [
            'success' => false,
        ];

        if ( is_wp_error( $data ) ) {
            $error_data = [];
            foreach ( $data->get_error_codes() as $code ) {
                $error_data[ $code ] = $data->get_error_messages( $code );
            }
            $response['data'] = $error_data;
        } elseif ( isset( $data ) ) {
            $response['data'] = $data;
        }

        return new Json_Result( $response, $status_code ?? 400 );
    }

    /**
     * Create a raw response
     *
     * @param string   $content     Response content.
     * @param int|null $status_code HTTP status code.
     * @return Json_Result
     */
    public function create_raw_response( string $content, ?int $status_code = 200 ): Json_Result {
        return new Json_Result( $content, $status_code );
    }
}
