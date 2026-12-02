<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\League;

use Racketmanager\Application\League\Queries\Get_League_Archive_Query;
use Racketmanager\Application\League\Queries\Get_League_Championship_Query;
use Racketmanager\Application\League\Queries\Get_League_Crosstable_Query;
use Racketmanager\Application\League\Queries\Get_League_Last_Five_Query;
use Racketmanager\Application\League\Queries\Get_League_Match_Dropdown_Query;
use Racketmanager\Application\League\Queries\Get_League_Matches_Query;
use Racketmanager\Application\League\Queries\Get_League_Players_Query;
use Racketmanager\Application\League\Queries\Get_League_Season_Dropdown_Query;
use Racketmanager\Application\League\Queries\Get_League_Standings_Query;
use Racketmanager\Application\League\Queries\Get_League_Teams_Query;
use Racketmanager\Domain\Shared\Seo_Slug;

use function is_array;
use function str_replace;

/**
 * Parses HTTP and shortcode inputs into League application queries.
 */
final class League_Request_Parser {
    /**
     * Parse get league championship query.
     *
     * @param array<string, mixed>|string $atts
     * @param int|null                    $default_league_id
     * @return Get_League_Championship_Query
     */
    public static function league_championship( array|string $atts, ?int $default_league_id = null ): Get_League_Championship_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $league_id  = isset( $atts_array['league_id'] ) ? (int) $atts_array['league_id'] : ( isset( $atts_array['id'] ) ? (int) $atts_array['id'] : $default_league_id );
        $template   = isset( $atts_array['template'] ) ? (string) $atts_array['template'] : '';
        $season     = isset( $atts_array['season'] ) && false !== $atts_array['season'] && '' !== $atts_array['season'] ? (string) $atts_array['season'] : null;

        return new Get_League_Championship_Query(
            league_id: $league_id,
            template: $template,
            season: $season
        );
    }

    /**
     * Parse get league archive query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param string|null                 $default_league_name
     * @param array<string, mixed>        $get_params
     * @return Get_League_Archive_Query
     */
    public static function league_archive(
        array|string $atts,
        array $query_vars = [],
        ?string $default_league_name = null,
        array $get_params = []
    ): Get_League_Archive_Query {
        $atts_array  = is_array( $atts ) ? $atts : [];
        $league_name = isset( $atts_array['league_name'] ) && '' !== $atts_array['league_name'] ? (string) $atts_array['league_name'] : null;
        if ( ! $league_name && isset( $atts_array['league'] ) && '' !== $atts_array['league'] ) {
            $league_name = (string) $atts_array['league'];
        }
        if ( ! $league_name && isset( $query_vars['league_name'] ) ) {
            $league_name = str_replace( '-', ' ', (string) $query_vars['league_name'] );
        }
        if ( ! $league_name && isset( $query_vars['league'] ) ) {
            $league_name = str_replace( '-', ' ', (string) $query_vars['league'] );
        }
        if ( ! $league_name && $default_league_name ) {
            $league_name = $default_league_name;
        }

        $match_day = isset( $query_vars['match_day'] ) ? (string) $query_vars['match_day'] : ( isset( $get_params['match_day'] ) ? (string) $get_params['match_day'] : null );
        if ( '0' === $match_day ) {
            $match_day = '-1';
        }
        $team_id   = isset( $query_vars['team_id'] ) ? (string) $query_vars['team_id'] : ( isset( $get_params['team_id'] ) ? (string) $get_params['team_id'] : null );
        $player_id = isset( $query_vars['player_id'] ) ? (string) $query_vars['player_id'] : ( isset( $get_params['player_id'] ) ? (string) $get_params['player_id'] : null );
        $team      = isset( $query_vars['team'] ) ? (string) $query_vars['team'] : ( isset( $get_params['team'] ) ? (string) $get_params['team'] : null );

        $tab = isset( $atts_array['tab'] ) ? (string) $atts_array['tab'] : ( isset( $query_vars['tab'] ) ? (string) $query_vars['tab'] : ( isset( $get_params['tab'] ) ? (string) $get_params['tab'] : null ) );

        if ( empty( $tab ) ) {
            if ( ! empty( $match_day ) || ! empty( $team_id ) ) {
                $tab = 'matches';
            } elseif ( ! empty( $player_id ) ) {
                $tab = 'players';
            } elseif ( ! empty( $team ) ) {
                $tab = 'teams';
            } else {
                $tab = 'standings';
            }
        } elseif ( ! empty( $match_day ) || ! empty( $team_id ) ) {
            $tab = 'matches';
        }

        $post_id = $atts_array['post_id'] ?? ( $query_vars['post_id'] ?? null );

        return new Get_League_Archive_Query(
            league_name: $league_name,
            standings: (string) ( $atts_array['standings'] ?? 'last5' ),
            crosstable: (string) ( $atts_array['crosstable'] ?? '' ),
            matches: (string) ( $atts_array['matches'] ?? '' ),
            teams: (string) ( $atts_array['teams'] ?? 'list' ),
            template: (string) ( $atts_array['template'] ?? '' ),
            matches_template_type: (string) ( $atts_array['matches_template_type'] ?? '' ),
            tab: $tab,
            post_id: $post_id,
            match_day: $match_day,
            team_id: $team_id,
            player_id: $player_id,
            team: $team
        );
    }

    /**
     * Parse get league standings query.
     *
     * @param array<string, mixed>|string $atts
     * @param bool                        $widget
     * @param int|null                    $default_league_id
     * @return Get_League_Standings_Query
     */
    public static function league_standings( array|string $atts, bool $widget = false, ?int $default_league_id = null ): Get_League_Standings_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $league_id  = isset( $atts_array['league_id'] ) ? (int) $atts_array['league_id'] : ( isset( $atts_array['id'] ) ? (int) $atts_array['id'] : $default_league_id );
        $season     = $atts_array['season'] ?? null;
        $group      = $atts_array['group'] ?? null;
        $template   = $atts_array['template'] ?? '';

        return new Get_League_Standings_Query(
            league_id: $league_id,
            season: $season ? (string) $season : null,
            group: $group ? (string) $group : null,
            template: (string) $template,
            widget: $widget
        );
    }

    /**
     * Parse get league crosstable query.
     *
     * @param array<string, mixed>|string $atts
     * @param int|null                    $default_league_id
     * @return Get_League_Crosstable_Query
     */
    public static function league_crosstable( array|string $atts, ?int $default_league_id = null ): Get_League_Crosstable_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $league_id  = isset( $atts_array['league_id'] ) ? (int) $atts_array['league_id'] : ( isset( $atts_array['id'] ) ? (int) $atts_array['id'] : $default_league_id );
        $group      = $atts_array['group'] ?? null;
        $template   = $atts_array['template'] ?? '';
        $mode       = $atts_array['mode'] ?? '';
        $season     = $atts_array['season'] ?? null;

        return new Get_League_Crosstable_Query(
            league_id: $league_id,
            group: $group && false !== $group ? (string) $group : null,
            template: (string) $template,
            mode: (string) $mode,
            season: $season && false !== $season ? (string) $season : null
        );
    }

    /**
     * Parse get league matches query.
     *
     * @param array<string, mixed>|string $atts
     * @param int|null                    $default_league_id
     * @return Get_League_Matches_Query
     */
    public static function league_matches( array|string $atts, ?int $default_league_id = null ): Get_League_Matches_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $league_id  = isset( $atts_array['league_id'] ) ? (int) $atts_array['league_id'] : ( isset( $atts_array['id'] ) ? (int) $atts_array['id'] : $default_league_id );
        $team       = isset( $atts_array['team'] ) ? (int) $atts_array['team'] : 0;
        $template   = isset( $atts_array['template'] ) ? (string) $atts_array['template'] : 'daily';
        $template_t = isset( $atts_array['template_type'] ) ? (string) $atts_array['template_type'] : 'tabs';
        $season     = isset( $atts_array['season'] ) && '' !== $atts_array['season'] && false !== $atts_array['season'] ? (string) $atts_array['season'] : null;
        $limit      = isset( $atts_array['limit'] ) ? (string) $atts_array['limit'] : 'true';
        $matches    = isset( $atts_array['matches'] ) ? (string) $atts_array['matches'] : 'current';
        $home_only  = isset( $atts_array['home_only'] ) ? (string) $atts_array['home_only'] : 'false';
        $group      = isset( $atts_array['group'] ) && '' !== $atts_array['group'] && false !== $atts_array['group'] ? (string) $atts_array['group'] : null;
        $time       = isset( $atts_array['time'] ) ? (string) $atts_array['time'] : '';
        $selection  = isset( $atts_array['show_match_day_selection'] ) ? (string) $atts_array['show_match_day_selection'] : '';

        return new Get_League_Matches_Query(
            league_id: $league_id,
            team: $team,
            template: $template,
            template_type: $template_t,
            season: $season,
            limit: $limit,
            matches: $matches,
            home_only: $home_only,
            group: $group,
            time: $time,
            show_match_day_selection: $selection,
            post_id: isset( $atts_array['post_id'] ) ? (int) $atts_array['post_id'] : null
        );
    }

    /**
     * Parse get league teams query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param int|null                    $default_league_id
     * @return Get_League_Teams_Query
     */
    public static function league_teams(
        array|string $atts,
        array $query_vars = [],
        ?int $default_league_id = null
    ): Get_League_Teams_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $league_id  = isset( $atts_array['league_id'] ) ? (int) $atts_array['league_id'] : ( isset( $atts_array['id'] ) ? (int) $atts_array['id'] : $default_league_id );
        $template   = isset( $atts_array['template'] ) ? (string) $atts_array['template'] : '';
        $group      = isset( $atts_array['group'] ) && '' !== $atts_array['group'] && false !== $atts_array['group'] ? (string) $atts_array['group'] : null;
        $team_id    = isset( $atts_array['teams'] ) && '' !== $atts_array['teams'] && null !== $atts_array['teams'] ? (string) $atts_array['teams'] : null;

        if ( ! $team_id && isset( $query_vars['team'] ) ) {
            $team_id = Seo_Slug::decode( (string) $query_vars['team'] );
        }

        return new Get_League_Teams_Query(
            league_id: $league_id,
            template: $template,
            team_id: $team_id,
            group: $group
        );
    }

    /**
     * Parse get league players query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param int|null                    $default_league_id
     * @return Get_League_Players_Query
     */
    public static function league_players(
        array|string $atts,
        array $query_vars = [],
        ?int $default_league_id = null
    ): Get_League_Players_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $league_id  = isset( $atts_array['league_id'] ) ? (int) $atts_array['league_id'] : ( isset( $atts_array['id'] ) ? (int) $atts_array['id'] : $default_league_id );
        $player_id  = isset( $atts_array['players'] ) && '' !== $atts_array['players'] && null !== $atts_array['players'] ? (string) $atts_array['players'] : null;
        $template   = isset( $atts_array['template'] ) ? (string) $atts_array['template'] : '';
        $season     = isset( $atts_array['season'] ) && false !== $atts_array['season'] && '' !== $atts_array['season'] ? (string) $atts_array['season'] : null;

        if ( ! $player_id && isset( $query_vars['player_id'] ) ) {
            $player_id = Seo_Slug::decode( (string) $query_vars['player_id'] );
        }

        return new Get_League_Players_Query(
            league_id: $league_id,
            player_id: $player_id,
            template: $template,
            season: $season
        );
    }

    /**
     * Parse get league season dropdown query.
     *
     * @param array<string, mixed>|string $atts
     * @param int|null                    $default_league_id
     * @return Get_League_Season_Dropdown_Query
     */
    public static function league_season_dropdown( array|string $atts, ?int $default_league_id = null ): Get_League_Season_Dropdown_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $league_id  = isset( $atts_array['id'] ) ? (int) $atts_array['id'] : ( isset( $atts_array['league_id'] ) ? (int) $atts_array['league_id'] : $default_league_id );
        $season     = isset( $atts_array['season'] ) && false !== $atts_array['season'] && '' !== $atts_array['season'] ? (string) $atts_array['season'] : null;
        $template   = isset( $atts_array['template'] ) ? (string) $atts_array['template'] : '';

        return new Get_League_Season_Dropdown_Query(
            league_id: $league_id,
            season: $season,
            template: $template
        );
    }

    /**
     * Parse get league match dropdown query.
     *
     * @param array<string, mixed>|string $atts
     * @param int|null                    $default_league_id
     * @return Get_League_Match_Dropdown_Query
     */
    public static function league_match_dropdown( array|string $atts, ?int $default_league_id = null ): Get_League_Match_Dropdown_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $league_id  = isset( $atts_array['id'] ) ? (int) $atts_array['id'] : ( isset( $atts_array['league_id'] ) ? (int) $atts_array['league_id'] : $default_league_id );
        $season     = isset( $atts_array['season'] ) && false !== $atts_array['season'] && '' !== $atts_array['season'] ? (string) $atts_array['season'] : null;
        $match_id   = isset( $atts_array['match_id'] ) ? (int) $atts_array['match_id'] : null;
        $template   = isset( $atts_array['template'] ) ? (string) $atts_array['template'] : '';

        return new Get_League_Match_Dropdown_Query(
            league_id: $league_id,
            season: $season,
            match_id: $match_id,
            template: $template
        );
    }

    /**
     * Parse get league last 5 query.
     *
     * @param array<string, mixed>|string $atts
     * @param int|null                    $default_league_id
     *
     * @return Get_League_Last_Five_Query
     */
    public static function league_last_5( array|string $atts, ?int $default_league_id = null ): Get_League_Last_Five_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $league_id  = isset( $atts_array['id'] ) ? (int) $atts_array['id'] : ( isset( $atts_array['league_id'] ) ? (int) $atts_array['league_id'] : $default_league_id );
        $team_id    = isset( $atts_array['team_id'] ) ? (int) $atts_array['team_id'] : null;
        $template   = isset( $atts_array['template'] ) ? (string) $atts_array['template'] : '';

        return new Get_League_Last_Five_Query(
            league_id: $league_id,
            team_id: $team_id,
            template: $template
        );
    }
}
