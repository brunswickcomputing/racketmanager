<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\General;

use Racketmanager\Application\General\Queries\Get_Alert_Query;
use Racketmanager\Application\General\Queries\Get_Favourites_Query;
use Racketmanager\Application\General\Queries\Get_Invoice_Query;
use Racketmanager\Application\General\Queries\Get_Memberships_Query;
use Racketmanager\Application\General\Queries\Get_Player_Query;
use Racketmanager\Application\General\Queries\Get_Player_Search_Query;
use Racketmanager\Application\General\Queries\Get_Players_Query;
use Racketmanager\Application\General\Queries\Get_Purchase_Order_Query;
use Racketmanager\Application\General\Queries\Get_Team_Order_Query;
use Racketmanager\Domain\Shared\Seo_Slug;

use function function_exists;
use function get_query_var;
use function is_array;
use function is_numeric;
use function sanitize_text_field;
use function shortcode_atts;
use function wp_unslash;

/**
 * Parses HTTP, shortcode, and request inputs into General application queries.
 */
final class General_Request_Parser {
    /**
     * Parse get players query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @param bool                        $is_logged_in
     * @param int|null                    $user_id
     * @return Get_Players_Query
     */
    public static function players(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = [],
        bool $is_logged_in = false,
        ?int $user_id = null
    ): Get_Players_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [ 'template' => '' ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $template = ! empty( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : null;

        $search_string = null;
        if ( isset( $get_params['q'] ) && '' !== $get_params['q'] ) {
            $search_string = sanitize_text_field( wp_unslash( (string) $get_params['q'] ) );
        } elseif ( isset( $query_vars['q'] ) && '' !== $query_vars['q'] ) {
            $search_string = sanitize_text_field( wp_unslash( (string) $query_vars['q'] ) );
        }

        return new Get_Players_Query(
            template: $template,
            search_string: $search_string,
            is_logged_in: $is_logged_in,
            user_id: $user_id
        );
    }

    /**
     * Parse get player query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @return Get_Player_Query
     */
    public static function player(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = []
    ): Get_Player_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [ 'template' => '' ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $template = ! empty( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : null;

        $raw_player_name = null;
        if ( isset( $query_vars['player_id'] ) && '' !== $query_vars['player_id'] ) {
            $raw_player_name = (string) $query_vars['player_id'];
        } elseif ( isset( $get_params['player_id'] ) && '' !== $get_params['player_id'] ) {
            $raw_player_name = (string) $get_params['player_id'];
        } elseif ( function_exists( 'get_query_var' ) ) {
            $var = get_query_var( 'player_id' );
            if ( $var && '' !== $var ) {
                $raw_player_name = (string) $var;
            }
        }

        $player_name = null;
        if ( null !== $raw_player_name ) {
            $player_name = Seo_Slug::decode( $raw_player_name );
        }

        $btm = null;
        if ( isset( $query_vars['btm'] ) && '' !== $query_vars['btm'] ) {
            $btm = (string) $query_vars['btm'];
        } elseif ( isset( $get_params['btm'] ) && '' !== $get_params['btm'] ) {
            $btm = (string) $get_params['btm'];
        } elseif ( function_exists( 'get_query_var' ) ) {
            $var = get_query_var( 'btm' );
            if ( $var && '' !== $var ) {
                $btm = (string) $var;
            }
        }

        return new Get_Player_Query(
            template: $template,
            player_name: $player_name,
            btm: $btm
        );
    }

    /**
     * Parse get favourites query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @param bool                        $is_logged_in
     * @param int|null                    $user_id
     * @return Get_Favourites_Query
     */
    public static function favourites(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = [],
        bool $is_logged_in = false,
        ?int $user_id = null
    ): Get_Favourites_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [ 'template' => '' ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $template = ! empty( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : null;

        return new Get_Favourites_Query(
            template: $template,
            is_logged_in: $is_logged_in,
            user_id: $user_id
        );
    }

    /**
     * Parse get invoice query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @return Get_Invoice_Query
     */
    public static function invoice(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = []
    ): Get_Invoice_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [
            'id'       => 0,
            'template' => null,
        ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $raw_id = null;
        if ( ! empty( $parsed['id'] ) ) {
            $raw_id = $parsed['id'];
        } elseif ( ! empty( $query_vars['id'] ) ) {
            $raw_id = $query_vars['id'];
        } elseif ( ! empty( $get_params['id'] ) ) {
            $raw_id = $get_params['id'];
        } elseif ( function_exists( 'get_query_var' ) ) {
            $var = get_query_var( 'id' );
            if ( $var && '' !== $var ) {
                $raw_id = $var;
            }
        }

        $id       = ( null !== $raw_id && is_numeric( $raw_id ) ) ? (int) $raw_id : 0;
        $template = ! empty( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : null;

        return new Get_Invoice_Query(
            id: $id,
            template: $template
        );
    }

    /**
     * Parse get purchase order query from shortcode attributes, query variables, and GET data.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @return Get_Purchase_Order_Query
     */
    public static function purchase_order(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = []
    ): Get_Purchase_Order_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [
            'id'       => 0,
            'modal'    => null,
            'template' => null,
        ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $raw_id = null;
        if ( ! empty( $parsed['id'] ) ) {
            $raw_id = $parsed['id'];
        } elseif ( ! empty( $query_vars['id'] ) ) {
            $raw_id = $query_vars['id'];
        } elseif ( ! empty( $get_params['id'] ) ) {
            $raw_id = $get_params['id'];
        } elseif ( function_exists( 'get_query_var' ) ) {
            $var = get_query_var( 'id' );
            if ( $var && '' !== $var ) {
                $raw_id = $var;
            }
        }

        $id       = ( null !== $raw_id && is_numeric( $raw_id ) ) ? (int) $raw_id : 0;
        $modal    = ! empty( $parsed['modal'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['modal'] ) ) : null;
        $template = ! empty( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : null;

        return new Get_Purchase_Order_Query(
            id: $id,
            modal: $modal,
            template: $template
        );
    }

    /**
     * Parse get purchase order query from request array (Ajax).
     *
     * @param array<string, mixed> $request
     * @return Get_Purchase_Order_Query
     */
    public static function purchase_order_from_request( array $request ): Get_Purchase_Order_Query {
        $id    = isset( $request['invoiceId'] ) ? (int) $request['invoiceId'] : ( isset( $request['id'] ) ? (int) $request['id'] : 0 );
        $modal = isset( $request['modal'] ) ? sanitize_text_field( wp_unslash( (string) $request['modal'] ) ) : null;

        return new Get_Purchase_Order_Query(
            id: $id,
            modal: $modal,
            template: null
        );
    }

    /**
     * Parse get memberships query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @param bool                        $is_logged_in
     * @param int|null                    $user_id
     * @return Get_Memberships_Query
     */
    public static function memberships(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = [],
        bool $is_logged_in = false,
        ?int $user_id = null
    ): Get_Memberships_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [ 'template' => '' ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $template = ! empty( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : null;

        return new Get_Memberships_Query(
            template: $template,
            is_logged_in: $is_logged_in,
            user_id: $user_id
        );
    }

    /**
     * Parse get player search query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @return Get_Player_Search_Query
     */
    public static function player_search(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = []
    ): Get_Player_Search_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [
            'search'   => null,
            'template' => '',
        ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $search   = ! empty( $parsed['search'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['search'] ) ) : null;
        $template = ! empty( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : null;

        return new Get_Player_Search_Query(
            search: $search,
            template: $template
        );
    }

    /**
     * Parse get team order query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @return Get_Team_Order_Query
     */
    public static function team_order(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = []
    ): Get_Team_Order_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [ 'template' => '' ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $template = ! empty( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : null;

        return new Get_Team_Order_Query(
            template: $template
        );
    }

    /**
     * Parse get alert query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get_params
     * @return Get_Alert_Query
     */
    public static function alert(
        array|string $atts = [],
        array $query_vars = [],
        array $get_params = []
    ): Get_Alert_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $defaults   = [
            'msg'      => '',
            'type'     => '',
            'template' => null,
        ];
        $parsed     = shortcode_atts( $defaults, $atts_array );

        $msg      = isset( $parsed['msg'] ) ? (string) $parsed['msg'] : '';
        $type     = isset( $parsed['type'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['type'] ) ) : '';
        $template = ! empty( $parsed['template'] ) ? sanitize_text_field( wp_unslash( (string) $parsed['template'] ) ) : null;

        return new Get_Alert_Query(
            msg: $msg,
            type: $type,
            template: $template
        );
    }
}
