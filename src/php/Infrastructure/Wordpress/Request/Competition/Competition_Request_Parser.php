<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Competition;

use Racketmanager\Application\Competition\Commands\Submit_Cup_Entry_Command;
use Racketmanager\Application\Competition\Commands\Submit_League_Entry_Command;
use Racketmanager\Application\Competition\Queries\Get_Competition_Clubs_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Dropdown_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Events_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Overview_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Payment_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Players_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Teams_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Winners_Query;
use Racketmanager\Application\Competition\Queries\Get_Competitions_Query;
use Racketmanager\Domain\Shared\Seo_Slug;

use function function_exists;
use function htmlspecialchars;
use function is_array;
use function is_int;
use function is_numeric;
use function is_scalar;
use function is_string;
use function preg_replace;
use function shortcode_atts;
use function str_replace;
use function trim;
use function wp_strip_all_tags;
use function wp_unslash;

/**
 * Parses HTTP and shortcode inputs into Competition domain and application DTOs.
 */
final class Competition_Request_Parser {
    /**
     * Parse submit cup entry command from POST data.
     *
     * @param array<string, mixed> $post
     * @param int|null $user_id Authenticated user ID, not POST data.
     * @param bool $is_admin Authenticated admin capability.
     * @return Submit_Cup_Entry_Command
     */
    public static function submit_cup_entry( array $post, ?int $user_id = null, bool $is_admin = false ): Submit_Cup_Entry_Command {
        $dto = Competition_Entry_Request_Factory::cup( $post, user_id: $user_id, is_admin: $is_admin );

        return new Submit_Cup_Entry_Command(
            competition_id: $dto->competition_id,
            season: $dto->season,
            club_id: $dto->club_id,
            acceptance: $dto->acceptance,
            comments: $dto->comments,
            events_entered: $dto->events_entered,
            user_id: $dto->user_id,
            is_admin: $dto->is_admin
        );
    }

    /**
     * Parse submit league entry command from POST data.
     *
     * @param array<string, mixed> $post
     * @param int|null $user_id Authenticated user ID, not POST data.
     * @param bool $is_admin Authenticated admin capability.
     * @return Submit_League_Entry_Command
     */
    public static function submit_league_entry( array $post, ?int $user_id = null, bool $is_admin = false ): Submit_League_Entry_Command {
        $dto = Competition_Entry_Request_Factory::league( $post, user_id: $user_id, is_admin: $is_admin );

        return new Submit_League_Entry_Command(
            competition_id: $dto->competition_id,
            season: $dto->season,
            club_id: $dto->club_id,
            comments: $dto->comments,
            acceptance: $dto->acceptance,
            num_courts_available: $dto->num_courts_available,
            events_entered: $dto->events_entered,
            missed_event_ids: $dto->missed_event_ids,
            missed_team_ids: $dto->missed_team_ids,
            empty_event_ids: $dto->empty_event_ids,
            user_id: $dto->user_id,
            is_admin: $dto->is_admin
        );
    }

    /**
     * Parse get competitions query from shortcode attributes, query variables, and GET data.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @param int|null                    $user_id
     * @return Get_Competitions_Query
     */
    public static function competitions(
        array|string $atts,
        array $query_vars = [],
        array $get = [],
        ?int $user_id = null
    ): Get_Competitions_Query {
        $atts      = is_array( $atts ) ? $atts : [];
        $type      = $atts['type'] ?? null;
        $age_group = $atts['age_group'] ?? null;
        if ( ! $type ) {
            if ( isset( $get['competition_type'] ) && ! empty( $get['type'] ) ) {
                $type = htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['type'] ) ) );
            } else {
                $type = $query_vars['type'] ?? null;
            }
        }
        if ( isset( $query_vars['age_group'] ) ) {
            $age_group = $query_vars['age_group'];
        }

        return new Get_Competitions_Query(
            type: is_scalar( $type ) && $type ? (string) $type : null,
            age_group: is_scalar( $age_group ) && $age_group ? (string) $age_group : null,
            user_id: $user_id && $user_id > 0 ? $user_id : null
        );
    }

    /**
     * Parse get competition query from shortcode attributes, query variables, and GET data.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Competition_Query
     */
    public static function competition(
        array|string $atts,
        array $query_vars = [],
        array $get = []
    ): Get_Competition_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $comp_val   = $atts_array['competition'] ?? null;

        if ( ! $comp_val ) {
            if ( ! empty( $get['competition'] ) ) {
                $comp_val = htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['competition'] ) ) );
            } elseif ( isset( $query_vars['competition'] ) ) {
                $comp_val = $query_vars['competition'];
            }
        }

        $competition_id   = is_numeric( $comp_val ) ? (int) $comp_val : null;
        $competition_name = ! is_numeric( $comp_val ) && ! empty( $comp_val ) ? (string) $comp_val : null;

        $season   = $atts_array['season'] ?? null;
        $template = $atts_array['template'] ?? '';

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
                $tab         = 'team';
            } else {
                $tab = 'overview';
            }
        }

        $post_id = $atts_array['post_id'] ?? ( $query_vars['post_id'] ?? ( function_exists( 'get_the_ID' ) && false !== \get_the_ID() ? (int) \get_the_ID() : '' ) );
        if ( ! is_int( $post_id ) && ! is_string( $post_id ) ) {
            $post_id = '';
        }

        $pagename = $atts_array['pagename'] ?? '';
        if ( ! is_string( $pagename ) && ! is_int( $pagename ) ) {
            $pagename = '';
        }

        return new Get_Competition_Query(
            competition_id: $competition_id,
            competition_name: $competition_name,
            season: $season ? (string) $season : null,
            template: (string) $template,
            tab: $tab,
            is_singular: $is_singular,
            post_id: $post_id,
            pagename: (string) $pagename
        );
    }

    /**
     * Resolve competition identifier from attributes, GET parameters or query variables.
     *
     * @param array $atts
     * @param array $get
     * @param array $query_vars
     * @return array{?int, ?string}
     */
    private static function resolve_competition( array $atts, array $get, array $query_vars ): array {
        $comp_val = $atts['id'] ?? $atts['competition'] ?? null;
        if ( ! $comp_val ) {
            if ( ! empty( $get['competition'] ) ) {
                $comp_val = htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['competition'] ) ) );
            } elseif ( ! empty( $get['id'] ) ) {
                $comp_val = htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['id'] ) ) );
            } elseif ( isset( $query_vars['competition'] ) ) {
                $comp_val = $query_vars['competition'];
            } elseif ( isset( $query_vars['competition_id'] ) ) {
                $comp_val = $query_vars['competition_id'];
            } elseif ( isset( $query_vars['competition_name'] ) ) {
                $comp_val = $query_vars['competition_name'];
            }
        }
        return [
            is_numeric( $comp_val ) ? (int) $comp_val : null,
            ! is_numeric( $comp_val ) && ! empty( $comp_val ) ? (string) $comp_val : null,
        ];
    }

    /**
     * Resolve season from attributes or query variables.
     *
     * @param array $atts
     * @param array $query_vars
     * @return int|null
     */
    private static function resolve_season( array $atts, array $query_vars ): ?int {
        $season_val = $atts['season'] ?? ( $query_vars['season'] ?? null );
        return ( null !== $season_val && '' !== trim( (string) $season_val ) && false !== $season_val && is_numeric( $season_val ) ) ? (int) $season_val : null;
    }

    /**
     * Parse get competition overview query from shortcode attributes.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Competition_Overview_Query
     */
    public static function competition_overview(
        array|string $atts,
        array $query_vars = [],
        array $get = []
    ): Get_Competition_Overview_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        [ $competition_id, $competition_name ] = self::resolve_competition( $atts_array, $get, $query_vars );

        return new Get_Competition_Overview_Query(
            competition_id: $competition_id,
            competition_name: $competition_name,
            season: self::resolve_season( $atts_array, $query_vars ),
            template: (string) ( $atts_array['template'] ?? '' )
        );
    }

    /**
     * Parse get competition events query from shortcode attributes, query variables, and GET data.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Competition_Events_Query
     */
    public static function competition_events(
        array|string $atts,
        array $query_vars = [],
        array $get = []
    ): Get_Competition_Events_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        [ $competition_id, $competition_name ] = self::resolve_competition( $atts_array, $get, $query_vars );

        return new Get_Competition_Events_Query(
            competition_id: $competition_id,
            competition_name: $competition_name,
            season: self::resolve_season( $atts_array, $query_vars ),
            template: (string) ( $atts_array['template'] ?? '' )
        );
    }

    /**
     * Parse get competition teams query from shortcode attributes, query variables, and GET data.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Competition_Teams_Query
     */
    public static function competition_teams(
        array|string $atts,
        array $query_vars = [],
        array $get = []
    ): Get_Competition_Teams_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        [ $competition_id, $competition_name ] = self::resolve_competition( $atts_array, $get, $query_vars );

        return new Get_Competition_Teams_Query(
            competition_id: $competition_id,
            competition_name: $competition_name,
            season: self::resolve_season( $atts_array, $query_vars ),
            template: (string) ( $atts_array['template'] ?? '' )
        );
    }

    /**
     * Parse get competition clubs query from shortcode attributes, query variables, and GET data.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Competition_Clubs_Query
     */
    public static function competition_clubs(
        array|string $atts,
        array $query_vars = [],
        array $get = []
    ): Get_Competition_Clubs_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        [ $competition_id, $competition_name ] = self::resolve_competition( $atts_array, $get, $query_vars );

        $club_val = $atts_array['clubs'] ?? null;
        if ( ! $club_val && isset( $query_vars['club_name'] ) ) {
            $club_val = str_replace( '-', ' ', (string) $query_vars['club_name'] );
        }

        return new Get_Competition_Clubs_Query(
            competition_id: $competition_id,
            competition_name: $competition_name,
            season: self::resolve_season( $atts_array, $query_vars ),
            club_identifier: $club_val ? (string) $club_val : null,
            template: (string) ( $atts_array['template'] ?? '' )
        );
    }

    /**
     * Parse get competition players query from shortcode attributes, query variables, and GET data.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Competition_Players_Query
     */
    public static function competition_players(
        array|string $atts,
        array $query_vars = [],
        array $get = []
    ): Get_Competition_Players_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        [ $competition_id, $competition_name ] = self::resolve_competition( $atts_array, $get, $query_vars );

        $player_val = $atts_array['players'] ?? null;
        if ( ! $player_val && isset( $query_vars['player_id'] ) ) {
            $player_val = (string) $query_vars['player_id'];
        }

        return new Get_Competition_Players_Query(
            competition_id: $competition_id,
            competition_name: $competition_name,
            season: self::resolve_season( $atts_array, $query_vars ),
            player_identifier: $player_val ? (string) $player_val : null,
            template: (string) ( $atts_array['template'] ?? '' )
        );
    }

    /**
     * Parse get competition winners query from shortcode attributes, query variables, and GET data.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Competition_Winners_Query
     */
    public static function competition_winners(
        array|string $atts,
        array $query_vars = [],
        array $get = []
    ): Get_Competition_Winners_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        [ $competition_id, $competition_name ] = self::resolve_competition( $atts_array, $get, $query_vars );

        return new Get_Competition_Winners_Query(
            competition_id: $competition_id,
            competition_name: $competition_name,
            season: self::resolve_season( $atts_array, $query_vars ),
            template: (string) ( $atts_array['template'] ?? '' )
        );
    }

    /**
     * Parse get competition entry query from shortcode attributes and query variables.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param int                         $user_id
     * @param bool                        $is_admin
     * @param string|null                 $entry_level
     * @return Get_Competition_Entry_Query
     */
    public static function competition_entry(
        array|string $atts = [],
        array $query_vars = [],
        int $user_id = 0,
        bool $is_admin = false,
        ?string $entry_level = null
    ): Get_Competition_Entry_Query {
        $args = shortcode_atts(
            [
                'template' => '',
            ],
            is_array( $atts ) ? $atts : []
        );

        $competition_name = $query_vars['competition_name'] ?? null;
        if ( $competition_name ) {
            $competition_name = Seo_Slug::decode( (string) $competition_name );
        }

        $type = isset( $query_vars['competition_type'] ) ? (string) $query_vars['competition_type'] : null;

        $tournament_name = null;
        if ( $competition_name && 'tournament' === $type ) {
            $tournament_name = $competition_name;
        } elseif ( ! empty( $query_vars['tournament'] ) ) {
            $tournament_name = Seo_Slug::decode( (string) $query_vars['tournament'] );
        }

        $season    = isset( $query_vars['season'] ) ? (string) $query_vars['season'] : null;
        $club_name = ! empty( $query_vars['club_name'] ) ? Seo_Slug::decode( (string) $query_vars['club_name'] ) : null;
        $player_id = ! empty( $query_vars['player_id'] ) ? Seo_Slug::decode( (string) $query_vars['player_id'] ) : null;

        return new Get_Competition_Entry_Query(
            competition_name: $competition_name,
            tournament_name: $tournament_name,
            competition_type: $type,
            season: $season,
            club_name: $club_name,
            player_id: $player_id,
            user_id: $user_id,
            is_admin: $is_admin,
            entry_level: $entry_level,
            template: (string) $args['template']
        );
    }

    /**
     * Parse get competition payment query from shortcode attributes, query variables, and billing options.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param int                         $player_id
     * @param array<string, mixed>        $billing_options
     * @param bool                        $complete
     * @return Get_Competition_Payment_Query
     */
    public static function competition_payment(
        array|string $atts,
        array $query_vars,
        int $player_id,
        array $billing_options = [],
        bool $complete = false
    ): Get_Competition_Payment_Query {
        $atts     = is_array( $atts ) ? $atts : [];
        $template = is_string( $atts['template'] ?? null )
            ? ( preg_replace( '/[^A-Za-z0-9_-]/', '', $atts['template'] ) ?? '' )
            : '';
        $template = $complete ? '' : $template;

        return new Get_Competition_Payment_Query(
            competition_type: (string) ( $query_vars['competition_type'] ?? '' ),
            tournament_name: (string) ( $query_vars['tournament'] ?? '' ),
            player_id: $player_id,
            template: $template,
            billing_options: $billing_options,
            complete: $complete
        );
    }

    /**
     * Parse get competition dropdown query from shortcode attributes.
     *
     * @param array<string, mixed>|string $atts
     * @return Get_Competition_Dropdown_Query
     */
    public static function competition_dropdown( array|string $atts ): Get_Competition_Dropdown_Query {
        $atts     = is_array( $atts ) ? $atts : [];
        $id       = $atts['id'] ?? null;
        $template = is_string( $atts['template'] ?? null )
            ? ( preg_replace( '/[^A-Za-z0-9_-]/', '', $atts['template'] ) ?? '' )
            : '';

        return new Get_Competition_Dropdown_Query(
            competition_id: is_scalar( $id ) && is_numeric( $id ) && (int) $id > 0 ? (int) $id : null,
            template: $template,
            season: is_scalar( $atts['season'] ?? null ) && '' !== trim( wp_strip_all_tags( (string) $atts['season'] ) ) ? trim( wp_strip_all_tags( (string) $atts['season'] ) ) : null
        );
    }
}
