<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Login;

use Racketmanager\Application\Login\Queries\Get_Login_Form_Query;
use Racketmanager\Application\Login\Queries\Get_Member_Account_Form_Query;
use Racketmanager\Application\Login\Queries\Get_Password_Lost_Form_Query;
use Racketmanager\Application\Login\Queries\Get_Password_Reset_Form_Query;

/**
 * Parses HTTP request data and shortcode attributes into typed Login Application queries.
 */
final class Login_Request_Parser {
    /**
     * Parses shortcode attributes and request context into a Get_Login_Form_Query.
     *
     * @param array|string $atts Shortcode attributes.
     * @param array        $query_vars Query variables available to the request.
     * @param array        $get_params GET parameters.
     * @param array        $request_params REQUEST parameters.
     * @param array        $server_params SERVER parameters.
     * @param string|null  $action_override Optional action override.
     * @param bool         $is_logged_in Whether user is currently logged in.
     *
     * @return Get_Login_Form_Query
     */
    public static function login_form(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = [],
        array $request_params = [],
        array $server_params = [],
        ?string $action_override = null,
        bool $is_logged_in = false
    ): Get_Login_Form_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [ 'show_title' => false ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $show_title      = filter_var( $parsed['show_title'] ?? false, FILTER_VALIDATE_BOOLEAN );
        $action_override = ( null !== $action_override && '' !== trim( $action_override ) ) ? $action_override : null;
        $raw_action      = $action_override ?? ( $get_params['action'] ?? ( $request_params['action'] ?? '' ) );
        $action          = sanitize_text_field( wp_unslash( (string) $raw_action ) );

        $register_errors = isset( $request_params['register-errors'] ) ? sanitize_text_field( wp_unslash( (string) $request_params['register-errors'] ) ) : null;
        $registered      = isset( $request_params['registered'] );

        $redirect_to = isset( $request_params['redirect_to'] )
            ? ( function_exists( 'wp_unslash' ) ? wp_unslash( (string) $request_params['redirect_to'] ) : (string) $request_params['redirect_to'] )
            : null;
        $referer     = function_exists( 'wp_get_referer' ) ? wp_get_referer() : null;
        if ( false === $referer ) {
            $referer = null;
        }

        $login_errors     = isset( $request_params['login'] ) ? sanitize_text_field( wp_unslash( (string) $request_params['login'] ) ) : null;
        $checkemail       = isset( $request_params['checkemail'] ) ? sanitize_text_field( wp_unslash( (string) $request_params['checkemail'] ) ) : null;
        $password_updated = isset( $request_params['passwordUpdate'] ) && 'true' === (string) $request_params['passwordUpdate'];
        $logged_out       = isset( $request_params['logged_out'] ) && 'true' === (string) $request_params['logged_out'];

        $request_method = isset( $server_params['REQUEST_METHOD'] ) ? (string) $server_params['REQUEST_METHOD'] : 'GET';

        return new Get_Login_Form_Query(
            show_title: $show_title,
            action: $action,
            register_errors: $register_errors,
            registered: $registered,
            redirect_to: $redirect_to,
            referer: $referer,
            login_errors: $login_errors,
            checkemail: $checkemail,
            password_updated: $password_updated,
            logged_out: $logged_out,
            is_logged_in: $is_logged_in,
            request_method: $request_method
        );
    }

    /**
     * Parses shortcode attributes and authentication state into a Get_Member_Account_Form_Query.
     *
     * @param array|string $atts Shortcode attributes.
     * @param bool         $is_logged_in Whether user is currently logged in.
     * @param int|null     $user_id Current user ID.
     *
     * @return Get_Member_Account_Form_Query
     */
    public static function member_account_form(
        array|string $atts = [],
        bool $is_logged_in = false,
        ?int $user_id = null
    ): Get_Member_Account_Form_Query {
        return new Get_Member_Account_Form_Query(
            is_logged_in: $is_logged_in,
            user_id: $user_id
        );
    }

    /**
     * Parses shortcode attributes and request context into a Get_Password_Lost_Form_Query.
     *
     * @param array|string $atts Shortcode attributes.
     * @param array        $query_vars Query variables.
     * @param array        $get_params GET parameters.
     * @param array        $request_params REQUEST parameters.
     * @param bool         $is_logged_in Whether user is currently logged in.
     *
     * @return Get_Password_Lost_Form_Query
     */
    public static function password_lost_form(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = [],
        array $request_params = [],
        bool $is_logged_in = false
    ): Get_Password_Lost_Form_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [ 'show_title' => true ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $show_title = filter_var( $parsed['show_title'] ?? true, FILTER_VALIDATE_BOOLEAN );

        $errors     = isset( $request_params['errors'] ) ? sanitize_text_field( wp_unslash( (string) $request_params['errors'] ) ) : null;
        $checkemail = isset( $request_params['checkemail'] ) ? sanitize_text_field( wp_unslash( (string) $request_params['checkemail'] ) ) : null;

        return new Get_Password_Lost_Form_Query(
            show_title: $show_title,
            errors: $errors,
            checkemail: $checkemail,
            is_logged_in: $is_logged_in
        );
    }

    /**
     * Parses shortcode attributes and request context into a Get_Password_Reset_Form_Query.
     *
     * @param array|string $atts Shortcode attributes.
     * @param array        $query_vars Query variables.
     * @param array        $get_params GET parameters.
     * @param array        $request_params REQUEST parameters.
     *
     * @return Get_Password_Reset_Form_Query
     */
    public static function password_reset_form(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = [],
        array $request_params = []
    ): Get_Password_Reset_Form_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [ 'show_title' => false ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $show_title = filter_var( $parsed['show_title'] ?? false, FILTER_VALIDATE_BOOLEAN );

        $login = isset( $request_params['login'] ) ? sanitize_text_field( wp_unslash( (string) $request_params['login'] ) ) : null;
        $key   = isset( $request_params['key'] ) ? sanitize_text_field( wp_unslash( (string) $request_params['key'] ) ) : null;
        $error = isset( $request_params['error'] ) ? sanitize_text_field( wp_unslash( (string) $request_params['error'] ) ) : null;

        return new Get_Password_Reset_Form_Query(
            show_title: $show_title,
            login: $login,
            key: $key,
            error: $error
        );
    }
}
