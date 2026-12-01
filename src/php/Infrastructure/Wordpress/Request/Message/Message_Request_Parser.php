<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Message;

use Racketmanager\Application\Message\Queries\Get_Message_Query;
use Racketmanager\Application\Message\Queries\Get_Messages_Query;

use function is_array;
use function is_numeric;
use function sanitize_text_field;
use function shortcode_atts;
use function wp_unslash;

/**
 * Parses HTTP and shortcode inputs into Message application queries.
 */
final class Message_Request_Parser {
    /**
     * Parse get single message query from shortcode attributes, query variables, and GET parameters.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @param bool                        $is_logged_in
     * @param int|null                    $user_id
     * @return Get_Message_Query
     */
    public static function message(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = [],
        bool $is_logged_in = false,
        ?int $user_id = null
    ): Get_Message_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [
            'id'       => 0,
            'template' => '',
        ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $raw_id = null;
        if ( ! empty( $parsed['id'] ) ) {
            $raw_id = $parsed['id'];
        } elseif ( ! empty( $query_vars['message_id'] ) ) {
            $raw_id = $query_vars['message_id'];
        } elseif ( ! empty( $query_vars['id'] ) ) {
            $raw_id = $query_vars['id'];
        } elseif ( ! empty( $get_params['id'] ) ) {
            $raw_id = $get_params['id'];
        } elseif ( ! empty( $get_params['message_id'] ) ) {
            $raw_id = $get_params['message_id'];
        } elseif ( ! empty( $get_params['message'] ) ) {
            $raw_id = $get_params['message'];
        }

        $message_id = ( null !== $raw_id && is_numeric( $raw_id ) ) ? (int) $raw_id : null;
        $template   = isset( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : '';

        return new Get_Message_Query(
            message_id: $message_id,
            template: $template,
            is_logged_in: $is_logged_in,
            user_id: $user_id
        );
    }

    /**
     * Parse get messages query from shortcode attributes, query variables, and GET parameters.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @param bool                        $is_logged_in
     * @param int|null                    $user_id
     * @return Get_Messages_Query
     */
    public static function messages(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = [],
        bool $is_logged_in = false,
        ?int $user_id = null
    ): Get_Messages_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [ 'template' => '' ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $template = isset( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : '';

        return new Get_Messages_Query(
            template: $template,
            is_logged_in: $is_logged_in,
            user_id: $user_id
        );
    }
}
