<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Tournament;

use Racketmanager\Application\Tournament\Commands\Create_Tournament_Payment_Command;
use Racketmanager\Application\Tournament\Commands\Generate_Tournament_Bracket_Command;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Entry_Command;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Partner_Command;
use Racketmanager\Application\Tournament\Commands\Withdraw_Tournament_Entry_Command;
use Racketmanager\Application\Tournament\Queries\Get_Latest_Tournament_Query;
use Racketmanager\Application\Tournament\Queries\Get_Order_Of_Play_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Draws_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Events_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Match_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Matches_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Overview_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Players_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Winners_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Withdrawal_Query;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Infrastructure\Wordpress\Request\Request_Context;

use function function_exists;
use function get_query_var;
use function get_the_ID;
use function htmlspecialchars;
use function intval;
use function is_array;
use function is_int;
use function is_numeric;
use function is_string;
use function sanitize_text_field;
use function str_replace;
use function strval;
use function trim;
use function wp_strip_all_tags;
use function wp_unslash;

/**
 * Parses HTTP, shortcode, and form inputs into Tournament application commands and queries.
 */
final class Tournament_Request_Parser {
    // -------------------------------------------------------------------------
    // Commands
    // -------------------------------------------------------------------------

    /**
     * Build Create_Tournament_Payment_Command from POST data.
     *
     * @param array<string, mixed> $post
     * @return Create_Tournament_Payment_Command
     */
    public static function create_tournament_payment( array $post ): Create_Tournament_Payment_Command {
        return new Create_Tournament_Payment_Command(
            invoice_id: self::parse_int_fallback( $post['invoiceId'] ?? null, $post['invoice_id'] ?? null ),
            tournament_id: self::parse_int_fallback( $post['tournamentId'] ?? null, $post['tournament_id'] ?? null ),
            player_id: self::parse_int_fallback( $post['playerId'] ?? null, $post['player_id'] ?? null )
        );
    }

    /**
     * Build Generate_Tournament_Bracket_Command from POST data.
     *
     * @param array<string, mixed> $post
     * @param int|null             $league_id
     * @param int|null             $tournament_id
     * @param string|int|null      $season
     * @return Generate_Tournament_Bracket_Command
     */
    public static function generate_tournament_bracket(
        array $post,
        ?int $league_id = null,
        ?int $tournament_id = null,
        string|int|null $season = null
    ): Generate_Tournament_Bracket_Command {
        $resolved_league_id     = $league_id ?? ( isset( $post['league'] ) ? (int) $post['league'] : ( isset( $post['league_id'] ) ? (int) $post['league_id'] : 0 ) );
        $resolved_tournament_id = $tournament_id ?? ( isset( $post['tournament_id'] ) ? (int) $post['tournament_id'] : ( isset( $post['tournamentId'] ) ? (int) $post['tournamentId'] : null ) );
        $resolved_season        = $season ?? ( $post['season'] ?? '' );
        $action                 = isset( $post['action'] ) ? sanitize_text_field( wp_unslash( strval( $post['action'] ) ) ) : 'add';
        $rounds                 = isset( $post['rounds'] ) && is_array( $post['rounds'] ) ? $post['rounds'] : [];

        return new Generate_Tournament_Bracket_Command(
            league_id: $resolved_league_id,
            season: $resolved_season,
            action: $action,
            rounds: $rounds,
            tournament_id: $resolved_tournament_id
        );
    }

    /**
     * Build Submit_Tournament_Entry_Command from POST data.
     *
     * @param array<string, mixed> $post
     * @return Submit_Tournament_Entry_Command
     */
    public static function submit_tournament_entry( array $post ): Submit_Tournament_Entry_Command {
        $dto = Tournament_Request_Factory::entry( $post );

        return new Submit_Tournament_Entry_Command(
            tournament_id: $dto->tournament_id > 0 ? $dto->tournament_id : null,
            player_id: $dto->player_id > 0 ? $dto->player_id : null,
            club_id: $dto->club_id > 0 ? $dto->club_id : null,
            season: $dto->season,
            email: $dto->email,
            phone: $dto->phone,
            lta_number: $dto->lta_number,
            competition_fee: $dto->competition_fee,
            paid_amt: $dto->paid_amt,
            total_cost: $dto->total_cost,
            comments: $dto->comments,
            acceptance: $dto->acceptance,
            entries: $dto->entries,
            missed_event_ids: $dto->missed_event_ids
        );
    }

    /**
     * Build Submit_Tournament_Partner_Command from POST data.
     *
     * @param array<string, mixed> $post
     * @return Submit_Tournament_Partner_Command
     */
    public static function submit_tournament_partner( array $post ): Submit_Tournament_Partner_Command {
        $dto = Tournament_Request_Factory::partner( $post );

        return new Submit_Tournament_Partner_Command(
            player_id: $dto->player_id,
            partner_id: $dto->partner_id,
            tournament_id: $dto->tournament_id,
            event_id: $dto->event_id,
            modal: $dto->modal,
            partner_name: $dto->partner_name
        );
    }

    /**
     * Build Withdraw_Tournament_Entry_Command from POST data.
     *
     * @param array<string, mixed> $post
     * @return Withdraw_Tournament_Entry_Command
     */
    public static function withdraw_tournament_entry( array $post ): Withdraw_Tournament_Entry_Command {
        return new Withdraw_Tournament_Entry_Command(
            tournament_id: self::parse_int_fallback( $post['tournamentId'] ?? null, $post['tournament_id'] ?? null ),
            player_id: self::parse_int_fallback( $post['playerId'] ?? null, $post['player_id'] ?? null )
        );
    }

    // -------------------------------------------------------------------------
    // Queries
    // -------------------------------------------------------------------------

    /**
     * Parse Get_Tournament_Query from shortcode attributes, query variables, and request data.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Tournament_Query
     */
    public static function tournament( array|string $atts, array $query_vars = [], array $get = [] ): Get_Tournament_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $raw_event  = $atts_array['event'] ?? ( $query_vars['event'] ?? null );

        return new Get_Tournament_Query(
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
     * Parse Get_Tournament_Overview_Query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Tournament_Overview_Query
     */
    public static function tournament_overview( array|string $atts, array $query_vars = [], array $get = [] ): Get_Tournament_Overview_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $id         = self::resolve_tournament_id( $atts_array, $query_vars, $get );

        return new Get_Tournament_Overview_Query(
            $id,
            isset( $atts_array['template'] ) ? (string) $atts_array['template'] : ''
        );
    }

    /**
     * Parse Get_Tournament_Events_Query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Tournament_Events_Query
     */
    public static function tournament_events( array|string $atts, array $query_vars = [], array $get = [] ): Get_Tournament_Events_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $id         = self::resolve_tournament_id( $atts_array, $query_vars, $get );

        $events = $atts_array['events'] ?? null;
        if ( ! $events ) {
            if ( ! empty( $get['event'] ) ) {
                $events = htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['event'] ) ) );
            } elseif ( isset( $query_vars['event'] ) ) {
                $events = $query_vars['event'];
            }
        }

        if ( is_numeric( $events ) ) {
            $events = (int) $events;
        } elseif ( is_string( $events ) && '' !== trim( $events ) ) {
            $events = str_replace( '-', ' ', trim( $events ) );
        } else {
            $events = null;
        }

        return new Get_Tournament_Events_Query( $id, $events );
    }

    /**
     * Parse Get_Tournament_Draws_Query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Tournament_Draws_Query
     */
    public static function tournament_draws( array|string $atts, array $query_vars = [], array $get = [] ): Get_Tournament_Draws_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $id         = self::resolve_tournament_id( $atts_array, $query_vars, $get );

        $draws = $atts_array['draws'] ?? null;
        if ( ! $draws ) {
            if ( ! empty( $get['draw'] ) ) {
                $draws = htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['draw'] ) ) );
            } elseif ( isset( $query_vars['draw'] ) ) {
                $draws = $query_vars['draw'];
            }
        }

        if ( is_numeric( $draws ) ) {
            $draws = (int) $draws;
        } elseif ( is_string( $draws ) && '' !== trim( $draws ) ) {
            $draws = str_replace( '-', ' ', trim( $draws ) );
        } else {
            $draws = null;
        }

        return new Get_Tournament_Draws_Query(
            $id,
            $draws,
            isset( $atts_array['template'] ) ? (string) $atts_array['template'] : ''
        );
    }

    /**
     * Parse Get_Tournament_Players_Query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Tournament_Players_Query
     */
    public static function tournament_players( array|string $atts, array $query_vars = [], array $get = [] ): Get_Tournament_Players_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $id         = self::resolve_tournament_id( $atts_array, $query_vars, $get );

        $players = $atts_array['players'] ?? null;
        if ( ! $players ) {
            if ( ! empty( $get['player'] ) ) {
                $players = Seo_Slug::decode( htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['player'] ) ) ) );
            } elseif ( isset( $query_vars['player'] ) ) {
                $players = Seo_Slug::decode( (string) $query_vars['player'] );
            }
        }

        if ( is_numeric( $players ) ) {
            $players = (int) $players;
        } elseif ( is_string( $players ) && '' !== trim( $players ) ) {
            $players = trim( $players );
        } else {
            $players = null;
        }

        $player_id = Request_Context::player_id( $players );
        if ( is_numeric( $player_id ) ) {
            $player_id = (int) $player_id;
        }

        return new Get_Tournament_Players_Query( $id, $player_id );
    }

    /**
     * Parse Get_Tournament_Matches_Query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Tournament_Matches_Query
     */
    public static function tournament_matches( array|string $atts, array $query_vars = [], array $get = [] ): Get_Tournament_Matches_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $id         = self::resolve_tournament_id( $atts_array, $query_vars, $get );

        $match_date = $atts_array['match_date'] ?? null;
        if ( ! $match_date ) {
            if ( ! empty( $get['match_date'] ) ) {
                $match_date = htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['match_date'] ) ) );
            } elseif ( isset( $query_vars['match_date'] ) ) {
                $match_date = $query_vars['match_date'];
            }
        }

        $match_date = is_string( $match_date ) && '' !== trim( $match_date )
            ? trim( $match_date )
            : null;

        return new Get_Tournament_Matches_Query(
            $id,
            $match_date,
            isset( $atts_array['template'] ) ? (string) $atts_array['template'] : ''
        );
    }

    /**
     * Parse Get_Tournament_Match_Query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @param string|null                 $referrer
     * @return Get_Tournament_Match_Query
     */
    public static function tournament_match( array|string $atts, array $query_vars = [], array $get = [], ?string $referrer = null ): Get_Tournament_Match_Query {
        $atts_array = is_array( $atts ) ? $atts : [];

        $tournament = $atts_array['tournament'] ?? null;
        if ( ! $tournament ) {
            if ( ! empty( $get['tournament'] ) ) {
                $tournament = htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['tournament'] ) ) );
            } elseif ( isset( $query_vars['tournament'] ) ) {
                $tournament = $query_vars['tournament'];
            }
        }

        if ( is_string( $tournament ) && '' !== trim( $tournament ) ) {
            $tournament = Seo_Slug::decode( trim( $tournament ) );
        } else {
            $tournament = null;
        }

        $fixture_id = $atts_array['match_id'] ?? null;
        if ( ! $fixture_id ) {
            if ( ! empty( $get['match_id'] ) ) {
                $fixture_id = $get['match_id'];
            } elseif ( isset( $query_vars['match_id'] ) ) {
                $fixture_id = $query_vars['match_id'];
            }
        }

        $fixture_id = is_numeric( $fixture_id ) ? (int) $fixture_id : null;

        $referrer = ( null !== $referrer && '' !== trim( $referrer ) ) ? trim( $referrer ) : null;

        return new Get_Tournament_Match_Query( $tournament, $fixture_id, $referrer );
    }

    /**
     * Parse Get_Tournament_Winners_Query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Tournament_Winners_Query
     */
    public static function tournament_winners( array|string $atts, array $query_vars = [], array $get = [] ): Get_Tournament_Winners_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $id         = self::resolve_tournament_id( $atts_array, $query_vars, $get );

        return new Get_Tournament_Winners_Query(
            $id,
            isset( $atts_array['template'] ) ? (string) $atts_array['template'] : ''
        );
    }

    /**
     * Parse Get_Tournament_Withdrawal_Query.
     *
     * @param array<string, mixed>|string $atts
     * @return Get_Tournament_Withdrawal_Query
     */
    public static function tournament_withdrawal( array|string $atts ): Get_Tournament_Withdrawal_Query {
        $atts_array = is_array( $atts ) ? $atts : [];

        $id = $atts_array['id'] ?? null;
        if ( is_numeric( $id ) ) {
            $id = (int) $id;
        } elseif ( is_string( $id ) && '' !== trim( $id ) ) {
            $id = trim( $id );
        } else {
            $id = null;
        }

        $player_id = $atts_array['player_id'] ?? null;
        if ( is_numeric( $player_id ) ) {
            $player_id = (int) $player_id;
        } elseif ( is_string( $player_id ) && '' !== trim( $player_id ) ) {
            $player_id = trim( $player_id );
        } else {
            $player_id = null;
        }

        $modal = isset( $atts_array['modal'] ) && '' !== trim( (string) $atts_array['modal'] )
            ? (string) $atts_array['modal']
            : null;

        return new Get_Tournament_Withdrawal_Query( $id, $player_id, $modal );
    }

    /**
     * Parse Get_Latest_Tournament_Query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Latest_Tournament_Query
     */
    public static function latest_tournament( array|string $atts, array $query_vars = [], array $get = [] ): Get_Latest_Tournament_Query {
        $atts_array = is_array( $atts ) ? $atts : [];

        $age_group = $atts_array['age_group'] ?? null;
        if ( ! $age_group ) {
            if ( ! empty( $get['age_group'] ) ) {
                $age_group = htmlspecialchars( wp_strip_all_tags( wp_unslash( (string) $get['age_group'] ) ) );
            } elseif ( isset( $query_vars['age_group'] ) ) {
                $age_group = $query_vars['age_group'];
            }
        }

        $age_group = is_string( $age_group ) && '' !== trim( $age_group )
            ? trim( $age_group )
            : null;

        return new Get_Latest_Tournament_Query(
            $age_group,
            isset( $atts_array['template'] ) ? (string) $atts_array['template'] : ''
        );
    }

    /**
     * Parse Get_Order_Of_Play_Query.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @param array<string, mixed>        $get
     * @return Get_Order_Of_Play_Query
     */
    public static function order_of_play( array|string $atts, array $query_vars = [], array $get = [] ): Get_Order_Of_Play_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $id         = self::resolve_tournament_id( $atts_array, $query_vars, $get );

        $competition_id = $atts_array['competition_id'] ?? null;
        if ( ! $competition_id ) {
            if ( ! empty( $get['competition_id'] ) ) {
                $competition_id = $get['competition_id'];
            } elseif ( isset( $query_vars['competition_id'] ) ) {
                $competition_id = $query_vars['competition_id'];
            }
        }

        if ( is_numeric( $competition_id ) ) {
            $competition_id = (int) $competition_id;
        } elseif ( is_string( $competition_id ) && '' !== trim( $competition_id ) ) {
            $competition_id = trim( $competition_id );
        } else {
            $competition_id = null;
        }

        $season = $atts_array['season'] ?? null;
        if ( ! $season ) {
            if ( ! empty( $get['season'] ) ) {
                $season = $get['season'];
            } elseif ( isset( $query_vars['season'] ) ) {
                $season = $query_vars['season'];
            }
        }

        $season = is_string( $season ) && '' !== trim( $season )
            ? trim( $season )
            : null;

        return new Get_Order_Of_Play_Query(
            $id,
            $competition_id,
            $season,
            isset( $atts_array['template'] ) ? (string) $atts_array['template'] : ''
        );
    }

    // -------------------------------------------------------------------------
    // Private Helpers
    // -------------------------------------------------------------------------

    /**
     * Return the integer value of the first non-null and non-empty string argument.
     *
     * @param mixed ...$values
     * @return int|null
     */
    private static function parse_int_fallback( mixed ...$values ): ?int {
        foreach ( $values as $value ) {
            if ( null !== $value && '' !== $value ) {
                return intval( $value );
            }
        }

        return null;
    }

    /**
     * Resolves and normalises a tournament ID across shortcode attributes, GET, and query_vars.
     *
     * @param array<string, mixed> $atts
     * @param array<string, mixed> $query_vars
     * @param array<string, mixed> $get
     * @return int|string|null
     */
    private static function resolve_tournament_id( array $atts, array $query_vars, array $get ): int|string|null {
        $id = $atts['id'] ?? null;
        if ( ! $id ) {
            if ( ! empty( $get['tournament_id'] ) ) {
                $id = $get['tournament_id'];
            } elseif ( isset( $query_vars['tournament_id'] ) ) {
                $id = $query_vars['tournament_id'];
            } elseif ( ! empty( $get['id'] ) ) {
                $id = $get['id'];
            } elseif ( isset( $query_vars['id'] ) ) {
                $id = $query_vars['id'];
            }
        }

        if ( is_numeric( $id ) ) {
            return (int) $id;
        }
        if ( is_string( $id ) && '' !== trim( $id ) ) {
            return trim( $id );
        }

        return null;
    }

    /**
     * Resolves and normalises the tournament identifier or slug.
     *
     * @param array<string, mixed> $atts
     * @param array<string, mixed> $query_vars
     * @param array<string, mixed> $get
     * @return int|string|null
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
     * @param mixed                $current
     * @param array<string, mixed> $query_vars
     * @param array<string, mixed> $get
     * @return mixed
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
     * @param mixed $tournament
     * @return int|string|null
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
     * @param array<string, mixed> $atts
     * @param array<string, mixed> $query_vars
     * @param array<string, mixed> $get
     * @return string|null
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
     * @param array<string, mixed> $atts
     * @param array<string, mixed> $query_vars
     * @return int|string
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
     * @return int|string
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
     * @param array<string, mixed> $atts
     * @param array<string, mixed> $query_vars
     * @return string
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
     * @param string $query_var_name
     * @return string
     */
    private static function current_query_var( string $query_var_name ): string {
        return (string) self::raw_query_var( $query_var_name );
    }

    /**
     * Resolves a raw WordPress query variable without casting, if available.
     *
     * @param string $query_var_name
     * @return mixed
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
     * @param array<string, mixed> $get
     * @param array<string, mixed> $query_vars
     * @return string|null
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
