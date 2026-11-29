<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Domain\Shared\Seo_Slug;
use function function_exists;
use function get_query_var;
use function get_the_ID;
use function htmlspecialchars;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function trim;
use function wp_strip_all_tags;
use function wp_unslash;

/**
 * Represents normalised tournament query context derived from shortcode attributes,
 * request parameters, and WordPress query variables.
 *
 * Encapsulates the values needed to resolve and render tournament-related views,
 * including the selected tournament, template, tab, current post context, page name,
 * match day, team filter, and event filter. Input values are normalised where needed,
 * with tournament slugs decoded, numeric tournament identifiers cast to integers, and
 * user-provided tab and tournament request values sanitised.
 *
 * Use from_atts() to build an instance from mixed attribute input together with
 * optional query variable and request arrays.
 */
final readonly class Get_Tournament_Query {
    /**
     * Initialises the object with routing and filtering context.
     *
     * @param int|string|null $tournament Tournament identifier, slug, or null when not specified.
     * @param string          $template Template name or path.
     * @param string|null     $tab Active tab identifier, or null when not specified.
     * @param string|int      $post_id Post identifier.
     * @param string          $pagename Page name.
     * @param string|null     $match_day Match day value, or null when not specified.
     * @param int|string|null $team_id Team identifier, slug, or null when not specified.
     * @param string|null     $event Event identifier, or null when not specified.
     *
     * @return void
     */
    public function __construct(
        public int|string|null $tournament = null,
        public string $template = '',
        public ?string $tab = null,
        public string|int $post_id = '',
        public string $pagename = '',
        public ?string $match_day = null,
        public int|string|null $team_id = null,
        public ?string $event = null
    ) {}

    /**
     * Creates an instance from shortcode attributes, query variables, and request parameters.
     *
     * @param array|string $atts Shortcode attributes as an array, or a non-array value to ignore.
     * @param array        $query_vars Query variables used as fallback values.
     * @param array        $get Request parameters used for overriding selected values.
     *
     * @return self Instance populated with normalized routing and filtering context.
     */
    public static function from_atts( array|string $atts, array $query_vars = [], array $get = [] ): self {
        $atts_array = is_array( $atts ) ? $atts : [];
        $raw_event  = $atts_array['event'] ?? ( $query_vars['event'] ?? null );

        return new self(
            tournament: self::parse_tournament( $atts_array, $query_vars, $get ),
            template: (string) ( $atts_array['template'] ?? '' ),
            tab: self::parse_tab( $atts_array, $query_vars, $get ),
            post_id: self::parse_post_id( $atts_array, $query_vars ),
            pagename: self::parse_pagename( $atts_array, $query_vars ),
            match_day: self::parse_match_day( $get, $query_vars ),
            team_id: $get['team_id'] ?? ( $query_vars['team_id'] ?? null ),
            event: $raw_event ? (string) $raw_event : null
        );
    }

    /**
     * Resolves and normalises the tournament identifier or slug.
     *
     * @param array $atts Shortcode attributes.
     * @param array $query_vars Query variables.
     * @param array $get Request parameters.
     *
     * @return int|string|null Normalised tournament identifier, slug, or null.
     */
    private static function parse_tournament( array $atts, array $query_vars, array $get ): int|string|null {
        $tournament = $atts['tournament'] ?? null;
        if ( ! $tournament ) {
            $tournament = self::fallback_tournament( $tournament, $query_vars, $get );
        }

        return self::normalize_tournament( $tournament );
    }

    /**
     * Resolves fallback tournament value from request parameters or query variables.
     *
     * @param mixed $current Current tournament value before fallback.
     * @param array $query_vars Query variables.
     * @param array $get Request parameters.
     *
     * @return mixed Resolved fallback value or current value if no fallback matches.
     */
    private static function fallback_tournament( mixed $current, array $query_vars, array $get ): mixed {
        if ( ! empty( $get['tournament'] ) ) {
            return htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['tournament'] ) ) );
        }

        if ( isset( $query_vars['tournament'] ) ) {
            return $query_vars['tournament'];
        }

        return $current;
    }

    /**
     * Normalises a tournament identifier or slug into integer, decoded string, or null.
     *
     * @param mixed $tournament Raw tournament value to normalise.
     *
     * @return int|string|null Decoded slug, integer identifier, or null.
     */
    private static function normalize_tournament( mixed $tournament ): int|string|null {
        if ( is_string( $tournament ) && '' !== trim( $tournament ) ) {
            return Seo_Slug::decode( trim( $tournament ) );
        }

        if ( is_numeric( $tournament ) ) {
            return (int) $tournament;
        }

        return null;
    }

    /**
     * Resolves and sanitises the active tab parameter across input sources.
     *
     * @param array $atts Shortcode attributes.
     * @param array $query_vars Query variables.
     * @param array $get Request parameters.
     *
     * @return string|null Sanitised tab name, or null when not specified.
     */
    private static function parse_tab( array $atts, array $query_vars, array $get ): ?string {
        $candidates = [ $get['tab'] ?? null, $atts['tab'] ?? null, $query_vars['tab'] ?? null ];
        foreach ( $candidates as $candidate ) {
            if ( ! empty( $candidate ) ) {
                return wp_strip_all_tags( wp_unslash( (string) $candidate ) );
            }
        }

        return null;
    }

    /**
     * Resolves the post identifier from attributes, query variables, or global post context.
     *
     * @param array $atts Shortcode attributes.
     * @param array $query_vars Query variables.
     *
     * @return int|string Post identifier or empty string.
     */
    private static function parse_post_id( array $atts, array $query_vars ): int|string {
        $raw_id = $atts['post_id'] ?? ( $query_vars['post_id'] ?? self::current_post_id() );

        if ( is_int( $raw_id ) || is_string( $raw_id ) ) {
            return $raw_id;
        }

        return '';
    }

    /**
     * Resolves the current WordPress post identifier if available.
     *
     * @return int|string Integer post identifier or empty string when unavailable.
     */
    private static function current_post_id(): int|string {
        if ( function_exists( 'get_the_ID' ) ) {
            $id = get_the_ID();
            if ( false !== $id ) {
                return (int) $id;
            }
        }

        return '';
    }

    /**
     * Resolves the page name from attributes, query variables, or WordPress query context.
     *
     * @param array $atts Shortcode attributes.
     * @param array $query_vars Query variables.
     *
     * @return string Page name or empty string.
     */
    private static function parse_pagename( array $atts, array $query_vars ): string {
        $raw_pagename = $atts['pagename'] ?? ( $query_vars['pagename'] ?? self::current_query_var( 'pagename' ) );

        if ( is_string( $raw_pagename ) || is_int( $raw_pagename ) ) {
            return (string) $raw_pagename;
        }

        return '';
    }

    /**
     * Resolves a WordPress query variable as a string if available.
     *
     * @param string $query_var_name Query variable name.
     *
     * @return string Query variable value or empty string.
     */
    private static function current_query_var( string $query_var_name ): string {
        return (string) self::raw_query_var( $query_var_name );
    }

    /**
     * Resolves a raw WordPress query variable without casting, if available.
     *
     * @param string $query_var_name Query variable name.
     *
     * @return mixed Raw query variable value or null when unavailable.
     */
    private static function raw_query_var( string $query_var_name ): mixed {
        if ( function_exists( 'get_query_var' ) ) {
            return get_query_var( $query_var_name );
        }

        return null;
    }

    /**
     * Resolves the match day from request parameters, query variables, or WordPress query context.
     *
     * @param array $get Request parameters.
     * @param array $query_vars Query variables.
     *
     * @return string|null Match day value or null when not specified.
     */
    private static function parse_match_day( array $get, array $query_vars ): ?string {
        $candidates = [ $get['match_day'] ?? null, $query_vars['match_day'] ?? null ];
        foreach ( $candidates as $candidate ) {
            if ( ! empty( $candidate ) ) {
                return (string) $candidate;
            }
        }

        $global_match_day = self::raw_query_var( 'match_day' );
        if ( ! empty( $global_match_day ) ) {
            return (string) $global_match_day;
        }

        return null;
    }
}
