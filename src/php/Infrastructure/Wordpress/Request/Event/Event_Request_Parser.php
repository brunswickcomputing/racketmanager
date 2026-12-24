<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Event;

use Racketmanager\Application\Event\Queries\Get_Event_Clubs_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Draw_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Dropdown_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Matches_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Partner_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Players_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Standings_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Team_Matches_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Teams_Query;
use Racketmanager\Application\Event\Queries\Get_Team_Order_Players_Query;
use Racketmanager\Domain\Shared\Seo_Slug;

use function function_exists;
use function get_query_var;
use function get_the_ID;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function str_replace;
use function wp_strip_all_tags;
use function wp_unslash;

/**
 * Parses HTTP and shortcode inputs into Event application queries.
 */
final class Event_Request_Parser {
    /**
     * Resolves event ID and event name from shortcode attributes and query variables.
     *
     * @param array<string, mixed> $atts Shortcode attributes.
     * @param array<string, mixed> $query_vars Query variables.
     * @return array{0: int|null, 1: string|null}
     */
    private static function resolve_event_identifier( array $atts, array $query_vars ): array {
        $event_id = null;
        if ( isset( $atts['id'] ) && is_numeric( $atts['id'] ) && (int) $atts['id'] > 0 ) {
            $event_id = (int) $atts['id'];
        } elseif ( isset( $atts['event_id'] ) && is_numeric( $atts['event_id'] ) && (int) $atts['event_id'] > 0 ) {
            $event_id = (int) $atts['event_id'];
        }

        $event_name = null;
        if ( ! $event_id ) {
            if ( ! empty( $atts['event_name'] ) ) {
                $event_name = (string) $atts['event_name'];
            } elseif ( ! empty( $atts['event'] ) ) {
                $event_name = (string) $atts['event'];
            } elseif ( ! empty( $query_vars['event'] ) ) {
                $event_name = str_replace( '-', ' ', (string) $query_vars['event'] );
            }
        }

        return [ $event_id, $event_name ];
    }

    /**
     * Resolves the season from shortcode attributes.
     *
     * @param array<string, mixed> $atts Shortcode attributes.
     * @return string|null
     */
    private static function resolve_season( array $atts ): ?string {
        return ! empty( $atts['season'] ) ? (string) $atts['season'] : null;
    }

    /**
     * Resolves the template from shortcode attributes.
     *
     * @param array<string, mixed> $atts Shortcode attributes.
     * @return string
     */
    private static function resolve_template( array $atts ): string {
        return ! empty( $atts['template'] ) ? (string) $atts['template'] : '';
    }

    /**
     * Helper to convert numeric or string values.
     *
     * @param mixed $value Value to convert.
     * @return int|string|null
     */
    private static function to_int_or_string( mixed $value ): int|string|null {
        if ( null === $value || '' === $value ) {
            return null;
        }
        if ( is_numeric( $value ) ) {
            return (int) $value;
        }
        return (string) $value;
    }

    /**
     * Parse get event query from shortcode attributes, query variables, and GET data.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @param array<string, mixed>        $get HTTP GET data.
     * @return Get_Event_Query
     */
    public static function event( array|string $atts = [], array $query_vars = [], array $get = [] ): Get_Event_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        $season      = self::resolve_season( $atts_array );
        $is_singular = false;
        $raw_tab     = ! empty( $get['tab'] ) ? (string) $get['tab'] : ( ! empty( $atts_array['tab'] ) ? (string) $atts_array['tab'] : ( ! empty( $query_vars['tab'] ) ? (string) $query_vars['tab'] : null ) );
        $tab         = null !== $raw_tab ? wp_strip_all_tags( wp_unslash( $raw_tab ) ) : null;
        if ( empty( $tab ) ) {
            if ( isset( $query_vars['player_id'] ) || isset( $get['player_id'] ) ) {
                $is_singular = true;
                $tab         = 'players';
            } elseif ( isset( $query_vars['club_name'] ) || isset( $get['club_name'] ) ) {
                $is_singular = true;
                $tab         = 'clubs';
            } elseif ( isset( $query_vars['team'] ) || isset( $get['team'] ) ) {
                $is_singular = true;
                $tab         = 'teams';
            }
        }

        $post_id = $atts_array['post_id'] ?? ( $query_vars['post_id'] ?? ( function_exists( 'get_the_ID' ) ? get_the_ID() : '' ) );
        if ( ! is_int( $post_id ) && ! is_string( $post_id ) ) {
            $post_id = '';
        }

        $pagename = $atts_array['pagename'] ?? ( $query_vars['pagename'] ?? ( function_exists( 'get_query_var' ) ? get_query_var( 'pagename' ) : '' ) );
        if ( ! is_string( $pagename ) && ! is_int( $pagename ) ) {
            $pagename = '';
        }

        return new Get_Event_Query(
            event_id: $event_id,
            event_name: $event_name,
            season: $season,
            tab: $tab,
            post_id: $post_id,
            pagename: (string) $pagename,
            is_singular: $is_singular
        );
    }

    /**
     * Parse get event standings query.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @return Get_Event_Standings_Query
     */
    public static function event_standings( array|string $atts = [], array $query_vars = [] ): Get_Event_Standings_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        return new Get_Event_Standings_Query(
            event_id: $event_id,
            event_name: $event_name,
            template: self::resolve_template( $atts_array ),
            season: self::resolve_season( $atts_array )
        );
    }

    /**
     * Parse get event draw query.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @return Get_Event_Draw_Query
     */
    public static function event_draw( array|string $atts = [], array $query_vars = [] ): Get_Event_Draw_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        return new Get_Event_Draw_Query(
            event_id: $event_id,
            event_name: $event_name,
            template: self::resolve_template( $atts_array ),
            season: self::resolve_season( $atts_array )
        );
    }

    /**
     * Parse get event matches query.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @return Get_Event_Matches_Query
     */
    public static function event_matches( array|string $atts = [], array $query_vars = [] ): Get_Event_Matches_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        return new Get_Event_Matches_Query(
            event_id: $event_id,
            event_name: $event_name,
            template: self::resolve_template( $atts_array ),
            season: self::resolve_season( $atts_array )
        );
    }

    /**
     * Parse get event clubs query.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @return Get_Event_Clubs_Query
     */
    public static function event_clubs( array|string $atts = [], array $query_vars = [] ): Get_Event_Clubs_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        $club_id = $atts_array['clubs'] ?? ( $atts_array['club_id'] ?? null );
        if ( empty( $club_id ) && ! empty( $query_vars['club_name'] ) ) {
            $club_id = str_replace( '-', ' ', (string) $query_vars['club_name'] );
        }

        return new Get_Event_Clubs_Query(
            event_id: $event_id,
            event_name: $event_name,
            club_id: $club_id,
            template: self::resolve_template( $atts_array ),
            season: self::resolve_season( $atts_array )
        );
    }

    /**
     * Parse get event teams query.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @return Get_Event_Teams_Query
     */
    public static function event_teams( array|string $atts = [], array $query_vars = [] ): Get_Event_Teams_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        $team = $atts_array['team'] ?? ( $atts_array['team_id'] ?? ( $atts_array['teams'] ?? null ) );
        if ( empty( $team ) && ! empty( $query_vars['team'] ) ) {
            $team = str_replace( '-', ' ', (string) $query_vars['team'] );
        }

        return new Get_Event_Teams_Query(
            event_id: $event_id,
            event_name: $event_name,
            season: self::resolve_season( $atts_array ),
            template: self::resolve_template( $atts_array ),
            team: $team
        );
    }

    /**
     * Parse get event players query.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @return Get_Event_Players_Query
     */
    public static function event_players( array|string $atts = [], array $query_vars = [] ): Get_Event_Players_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        $player_id = $atts_array['players'] ?? ( $atts_array['player_id'] ?? null );
        if ( empty( $player_id ) && ! empty( $query_vars['player_id'] ) ) {
            $player_id = Seo_Slug::decode( (string) $query_vars['player_id'] );
        }

        return new Get_Event_Players_Query(
            event_id: $event_id,
            event_name: $event_name,
            season: self::resolve_season( $atts_array ),
            player_id: $player_id
        );
    }

    /**
     * Parse get event partner query.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @return Get_Event_Partner_Query
     */
    public static function event_partner( array|string $atts = [], array $query_vars = [] ): Get_Event_Partner_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        return new Get_Event_Partner_Query(
            event_id: $event_id,
            event_name: $event_name,
            season: self::resolve_season( $atts_array ),
            player_id: self::to_int_or_string( $atts_array['player'] ?? ( $atts_array['player_id'] ?? null ) ),
            gender: ! empty( $atts_array['gender'] ) ? (string) $atts_array['gender'] : null,
            date_end: ! empty( $atts_array['date_end'] ) ? (string) $atts_array['date_end'] : null,
            modal: ! empty( $atts_array['modal'] ) ? (string) $atts_array['modal'] : null,
            partner_id: self::to_int_or_string( $atts_array['partner_id'] ?? null ),
            tournament_id: self::to_int_or_string( $atts_array['tournament_id'] ?? null ),
            template: self::resolve_template( $atts_array )
        );
    }

    /**
     * Parse get event team matches query.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @return Get_Event_Team_Matches_Query
     */
    public static function event_team_matches( array|string $atts = [], array $query_vars = [] ): Get_Event_Team_Matches_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        $team_id = $atts_array['team_id'] ?? ( $atts_array['team'] ?? null );

        return new Get_Event_Team_Matches_Query(
            event_id: $event_id,
            event_name: $event_name,
            team_id: $team_id,
            template: self::resolve_template( $atts_array ),
            season: self::resolve_season( $atts_array )
        );
    }

    /**
     * Parse get team order players query.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @return Get_Team_Order_Players_Query
     */
    public static function team_order_players( array|string $atts = [], array $query_vars = [] ): Get_Team_Order_Players_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        $club_id = $atts_array['club_id'] ?? ( $atts_array['club'] ?? ( $atts_array['clubs'] ?? null ) );

        return new Get_Team_Order_Players_Query(
            event_id: $event_id,
            event_name: $event_name,
            club_id: $club_id,
            season: self::resolve_season( $atts_array )
        );
    }

    /**
     * Parse get event dropdown query.
     *
     * @param array<string, mixed>|string $atts Shortcode attributes.
     * @param array<string, mixed>        $query_vars Query variables.
     * @return Get_Event_Dropdown_Query
     */
    public static function event_dropdown( array|string $atts = [], array $query_vars = [] ): Get_Event_Dropdown_Query {
        $atts_array                = is_array( $atts ) ? $atts : [];
        [ $event_id, $event_name ] = self::resolve_event_identifier( $atts_array, $query_vars );

        return new Get_Event_Dropdown_Query(
            event_id: $event_id,
            event_name: $event_name,
            template: self::resolve_template( $atts_array ),
            season: self::resolve_season( $atts_array )
        );
    }
}
