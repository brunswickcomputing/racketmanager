<?php
/**
 * Template tags
 *
 * @package Racketmanager
 */

namespace Racketmanager;

use Racketmanager\Application\League\DTOs\League_View_State;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Request\Request_Context;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Presentation\Formatters\Currency_Formatter;
use Racketmanager\Presentation\Formatters\Date_Time_Formatter;
use Racketmanager\Presentation\Presenters\League_Standings_Presenter;

/**
 * Get specific template
 *
 * @param string                 $template   template.
 * @param League_View_State|null $view_state Optional view state.
 *
 * @return string
 * @category template-tags
 */
function get_league_template( string $template = '', ?League_View_State $view_state = null ): string {
    global $league;
    return League_Standings_Presenter::get_league_template( $league ?? null, $template, $view_state );
}

/**
 * Check if a specific standings columns is activated for display
 *
 * @param string $key key.
 *
 * @return boolean
 * @category template-tags
 */
function show_standings( string $key ): bool {
    global $league;
    return League_Standings_Presenter::is_column_visible( $league ?? null, $key );
}

/**
 * Print Match time
 *
 * @param mixed $start_time start time.
 * @category template-tags
 */
function the_match_time( mixed $start_time ): void {
    echo esc_html( Date_Time_Formatter::format_match_time( $start_time ) );
}

/**
 * Print formatted currency function
 *
 * @param string|null $amount amount to be formatted.
 *
 * @return string
 */
function get_currency_amount( ?string $amount ): string {
    return Currency_Formatter::format_currency( $amount );
}

/**
 * Show formatted currency function
 *
 * @param string|null $amount amount to be formatted.
 *
 * @return void
 */
function the_currency_amount( ?string $amount ): void {
    echo esc_html( get_currency_amount( $amount ) );
}
    /**
     * Wrapper tags
     */

    /**
     * Display one club
     *
     * @param int   $club_id club.
     * @param array $args additional arguments as associative array (optional).
     *
     * @category template-tags
     */
function club( int $club_id, array $args = array() ): void {
    $defaults        = array( 'template' => '' );
    $args            = array_merge( $defaults, $args );
    $args['club_id'] = $club_id;

    echo Template_Tag_Dispatcher::render( 'club', $args );
}
    /**
     * Display player list
     *
     * @param int   $team_id team.
     * @param array $args additional arguments as associative array (optional).
     *
     * @category template-tags
     */
function show_team_edit_modal( int $team_id, array $args = array() ): string {
    $args['id'] = $team_id;
    return Template_Tag_Dispatcher::render( 'team-edit', $args );
}
    /**
     * Display player list
     *
     * @param int|string $league_id league.
     * @param array      $args additional arguments as associative array (optional).
     *
     * @category template-tags
     */
function league_players( int|string $league_id, array $args = array() ): void {
    $defaults          = array(
        'season'   => false,
        'template' => '',
        'group'    => false,
    );
    $args              = array_merge( $defaults, $args );
    $args['league_id'] = intval( $league_id );

    echo Template_Tag_Dispatcher::render( 'league-players', $args );
}
    /**
     * Display standings table
     *
     * @param int   $league_id League ID.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function league_standings( int $league_id, array $args = array() ): void {
    $defaults          = array(
        'season'   => false,
        'template' => 'last5',
        'group'    => false,
        'home'     => 0,
    );
    $args              = array_merge( $defaults, $args );
    $args['league_id'] = $league_id;

    echo Template_Tag_Dispatcher::render( 'standings', $args );
}

    /**
     * Display crosstable table
     *
     * @param int   $league_id league.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function league_crosstable( int $league_id, array $args = array() ): void {
    $defaults          = array(
        'season'   => false,
        'group'    => '',
        'template' => '',
        'mode'     => '',
    );
    $args              = array_merge( $defaults, $args );
    $args['league_id'] = $league_id;

    echo Template_Tag_Dispatcher::render( 'crosstable', $args );
}

    /**
     * Display matches table
     *
     * @param int   $league_id league.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function league_matches( int $league_id, array $args = array() ): void {
    $defaults          = array(
        'season'                   => '',
        'template'                 => '',
        'mode'                     => '',
        'limit'                    => 'true',
        'match_day'                => 'current',
        'group'                    => false,
        'order'                    => false,
        'show_match_day_selection' => '',
        'time'                     => '',
        'team'                     => 0,
        'home_only'                => 'false',
        'match_date'               => false,
        'dateformat'               => '',
    );
    $args              = array_merge( $defaults, $args );
    $args['league_id'] = $league_id;

    echo Template_Tag_Dispatcher::render( 'matches', $args );
}
    /**
     * Display tournament match
     *
     * @param int   $match_id match.
     * @param array $args additional arguments as associative array (optional).
     *
     * @category template-tags
     */
function tournament_match( int $match_id, array $args = array() ): void {
    $defaults         = array( 'template' => '' );
    $args             = array_merge( $defaults, $args );
    $args['match_id'] = $match_id;

    echo Template_Tag_Dispatcher::render( 'tournament-match', $args );
}
    /**
     * Display match detail
     *
     * @param int      $match_id match.
     * @param int|null $player_id player.
     *
     * @category template-tags
     */
function match_detail( int $match_id, ?int $player_id = null ): string {
    $args['id'] = $match_id;
    if ( $player_id ) {
        $args['player'] = $player_id;
    }
    return Template_Tag_Dispatcher::render( 'match-detail', $args );
}

    /**
     * Display team list
     *
     * @param int   $league_id league.
     * @param array $args additional arguments as associative array (optional).
     *
     * @category template-tags
     */
function league_teams( int $league_id, array $args = array() ): void {
    $defaults          = array(
        'season'   => false,
        'template' => '',
        'group'    => false,
    );
    $args              = array_merge( $defaults, $args );
    $args['league_id'] = $league_id;

    echo Template_Tag_Dispatcher::render( 'teams', $args );
}
    /**
     * Display championship manually
     *
     * @param int   $league_id league.
     * @param array $args additional arguments as associative array (optional).
     *
     * @return void
     */
function championship( int $league_id, array $args = array() ): void {
    $defaults          = array(
        'template' => '',
        'season'   => false,
    );
    $args              = array_merge( $defaults, $args );
    $args['league_id'] = $league_id;

    echo Template_Tag_Dispatcher::render( 'championship', $args );
}

    /**
     * Display championship manually
     *
     * @param int   $league_id league.
     * @param array $args additional arguments as associative array (optional).
     *
     * @return void
     */
function archive( int $league_id, array $args = array() ): void {
    $defaults          = array( 'template' => '' );
    $args              = array_merge( $defaults, $args );
    $args['league_id'] = $league_id;

    echo Template_Tag_Dispatcher::render( 'leaguearchive', $args );
}
    /**
     * Display season dropdown
     *
     * @param int   $league_id league.
     * @param array $args additional arguments as associative array (optional).
     *
     * @return string
     */
function season_dropdown( int $league_id, array $args = array() ): string {
    $args['id'] = $league_id;
    return Template_Tag_Dispatcher::render( 'season-dropdown', $args );
}
    /**
     * Display match dropdown
     *
     * @param int   $league_id league.
     * @param array $args additional arguments as associative array (optional).
     *
     * @return string
     */
function match_dropdown( int $league_id, array $args = array() ): string {
    $args['id'] = $league_id;
    return Template_Tag_Dispatcher::render( 'match-dropdown', $args );
}
    /**
     * Display last 5 match details
     *
     * @param int   $league_id league.
     * @param array $args additional arguments as associative array (optional).
     *
     * @return string
     */
function last_5_matches( int $league_id, array $args = array() ): string {
    $args['id'] = $league_id;
    return Template_Tag_Dispatcher::render( 'last-5', $args );
}
    /**
     * Display results table
     *
     * @param int   $club_id affiliated Club id club.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function latest_results( int $club_id, array $args = array() ): void {
    $args['club'] = $club_id;
    $args['days'] = 3;

    echo Template_Tag_Dispatcher::render( 'latest_results', $args );
}
    /**
     * Display match email
     *
     * @param int   $match_id match id match.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function match_notification( int $match_id, array $args = array() ): string {
    $args['match'] = $match_id;

    return Template_Tag_Dispatcher::render( 'match-notification', $args );
}

    /**
     * Display result email
     *
     * @param int   $match_id match id match.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function result_notification( int $match_id, array $args = array() ): string {
    $args['match'] = $match_id;

    return Template_Tag_Dispatcher::render( 'result-notification', $args );
}
/**
 * Match date change notification function
 *
 * @param int   $match_id match id.
 * @param array $args array of arguments.
 *
 * @return string
 */
function match_date_change_notification( int $match_id, array $args = array() ): string {
    $args['match'] = $match_id;

    return Template_Tag_Dispatcher::render( 'match_date_change_notification', $args );
}
    /**
     * Display result email for captain
     *
     * @param int   $match_id match id match.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function captain_result_notification( int $match_id, array $args = array() ): string {
    $args['match'] = $match_id;

    return Template_Tag_Dispatcher::render( 'result-notification-captain', $args );
}

    /**
     * Display result outstanding email for captain
     *
     * @param int   $match_id match id match.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function result_outstanding_notification( int $match_id, array $args = array() ): string {
    $args['match'] = $match_id;

    return Template_Tag_Dispatcher::render( 'result-outstanding-notification', $args );
}
    /**
     * Show score
     *
     * @param int   $match_id match id match.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function show_score( int $match_id, array $args = array() ): string {
    $args['id'] = $match_id;
    return Template_Tag_Dispatcher::render( 'score', $args );
}
    /**
     * Show match header
     *
     * @param int   $match_id match id match.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function match_header( int $match_id, array $args = array() ): string {
    $args['id'] = $match_id;
    return Template_Tag_Dispatcher::render( 'match-header', $args );
}
    /**
     * Display club player request email
     *
     * @param array $args array of arguments.
     *
     * @category template-tags
     */
function club_players_notification( array $args = array() ): string {
    return Template_Tag_Dispatcher::render( 'club-player-notification', $args );
}

    /**
     * Display constitution email
     *
     * @param int   $event_id event id.
     * @param array $args associative array of parameters, see default values (optional).
     *
     * @category template-tags
     */
function constitution_notification( int $event_id, array $args = array() ): string {
    $args['id']        = $event_id;
    $args['standings'] = 'constitution';

    return Template_Tag_Dispatcher::render( 'event-constitution', $args );
}
/**
 * Display tournament overview function
 *
 * @param int   $tournament_id tournament.
 * @param array $args array of arguments.
 */
function tournament_overview( int $tournament_id, array $args = array() ): void {
    $args['id'] = $tournament_id;
    echo Template_Tag_Dispatcher::render( 'tournament-overview', $args );
}
/**
 * Display tournament events function
 *
 * @param int   $tournament_id tournament.
 * @param array $args array of arguments.
 */
function tournament_events( int $tournament_id, array $args = array() ): void {
    $args['id'] = $tournament_id;
    echo Template_Tag_Dispatcher::render( 'tournament-events', $args );
}
/**
 * Display tournament draws function
 *
 * @param int   $tournament_id tournament.
 * @param array $args array of arguments.
 */
function tournament_draws( int $tournament_id, array $args = array() ): void {
    $args['id'] = $tournament_id;
    echo Template_Tag_Dispatcher::render( 'tournament-draws', $args );
}
/**
 * Display tournament players function
 *
 * @param int   $tournament_id tournament.
 * @param array $args array of arguments.
 */
function tournament_players( int $tournament_id, array $args = array() ): void {
    $args['id'] = $tournament_id;
    echo Template_Tag_Dispatcher::render( 'tournament-players', $args );
}
/**
 * Display tournament matches function
 *
 * @param int   $tournament_id tournament.
 * @param array $args array of arguments.
 */
function tournament_matches( int $tournament_id, array $args = array() ): void {
    $args['id'] = $tournament_id;
    if ( array_key_exists( 'matches', $args ) ) {
        $args['match_date'] = $args['matches'];
        unset( $args['matches'] );
    }

    echo Template_Tag_Dispatcher::render( 'tournament-matches', $args );
}
/**
 * Display tournament order of play function
 *
 * @param int   $tournament_id tournament.
 * @param array $args array of arguments.
 */
function tournament_order_of_play( int $tournament_id, array $args = array() ): void {
    $args['id'] = $tournament_id;
    echo Template_Tag_Dispatcher::render( 'orderofplay', $args );
}
/**
 * Display tournament winners function
 *
 * @param int   $tournament_id tournament.
 * @param array $args array of arguments.
 */
function tournament_winners( int $tournament_id, array $args = array() ): void {
    $args['id'] = $tournament_id;
    echo Template_Tag_Dispatcher::render( 'tournament-winners', $args );
}
    /**
     * Display tournament withdrawal modal function
     *
     * @param int   $tournament_id tournament.
     * @param array $args array of arguments.
     */
function tournament_withdrawal_modal( int $tournament_id, array $args = array() ): string {
    $args['id'] = $tournament_id;
    return Template_Tag_Dispatcher::render( 'tournament-withdrawal', $args );
}
    /**
     * Display event partner modal function
     *
     * @param int   $event_id event.
     * @param array $args array of arguments.
     */
function event_partner_modal( int $event_id, array $args = array() ): string {
    $args['id'] = $event_id;
    return Template_Tag_Dispatcher::render( 'event-partner', $args );
}

    /**
     * Display competition overview function
     *
     * @param int   $competition_id competition.
     * @param array $args array of arguments.
     */
function competition_overview( int $competition_id, array $args = array() ): void {
    $args['id'] = $competition_id;
    echo Template_Tag_Dispatcher::render( 'competition-overview', $args );
}
/**
 * Display competition events function
 *
 * @param int   $competition_id competition.
 * @param array $args array of arguments.
 */
function competition_events( int $competition_id, array $args = array() ): void {
    $args['id'] = $competition_id;
    echo Template_Tag_Dispatcher::render( 'competition-events', $args );
}
/**
 * Display competition clubs function
 *
 * @param int   $competition_id competition.
 * @param array $args array of arguments.
 */
function competition_clubs( int $competition_id, array $args = array() ): void {
    $args['id'] = $competition_id;
    echo Template_Tag_Dispatcher::render( 'competition-clubs', $args );
}
/**
 * Display competition teams function
 *
 * @param int   $competition_id competition.
 * @param array $args array of arguments.
 */
function competition_teams( int $competition_id, array $args = array() ): void {
    $args['id'] = $competition_id;
    echo Template_Tag_Dispatcher::render( 'competition-teams', $args );
}
/**
 * Display competition players function
 *
 * @param int   $competition_id competition.
 * @param array $args array of arguments.
 */
function competition_players( int $competition_id, array $args = array() ): void {
    $args['id'] = $competition_id;
    echo Template_Tag_Dispatcher::render( 'competition-players', $args );
}
/**
 * Display competition order of play function
 *
 * @param int   $competition_id competition.
 * @param array $args array of arguments.
 */
function competition_order_of_play( int $competition_id, array $args = array() ): void {
    $args['competition_id'] = $competition_id;
    echo Template_Tag_Dispatcher::render( 'orderofplay', $args );
}

/**
 * Display event standings function
 *
 * @param int   $event_id event.
 * @param array $args array of arguments.
 */
function event_standings( int $event_id, array $args = array() ): void {
    $args['id'] = $event_id;
    echo Template_Tag_Dispatcher::render( 'event-standings', $args );
}
/**
 * Display event draw function
 *
 * @param int   $event_id event.
 * @param array $args array of arguments.
 */
function event_draw( int $event_id, array $args = array() ): void {
    $args['id'] = $event_id;
    echo Template_Tag_Dispatcher::render( 'event-draw', $args );
}
/**
 * Display event matches function
 *
 * @param int   $event_id event.
 * @param array $args array of arguments.
 */
function event_matches( int $event_id, array $args = array() ): void {
    $args['id'] = $event_id;
    echo Template_Tag_Dispatcher::render( 'event-matches', $args );
}
/**
 * Display event clubs function
 *
 * @param int   $event_id event.
 * @param array $args array of arguments.
 */
function event_clubs( int $event_id, array $args = array() ): void {
    $args['id'] = $event_id;
    echo Template_Tag_Dispatcher::render( 'event-clubs', $args );
}
/**
 * Display event teams function
 *
 * @param int   $event_id event.
 * @param array $args array of arguments.
 */
function event_teams( int $event_id, array $args = array() ): void {
    $args['id'] = $event_id;
    echo Template_Tag_Dispatcher::render( 'event-teams', $args );
}
/**
 * Display event players function
 *
 * @param int   $event_id event.
 * @param array $args array of arguments.
 */
function event_players( int $event_id, array $args = array() ): void {
    $args['id'] = $event_id;
    echo Template_Tag_Dispatcher::render( 'event-players', $args );
}
    /**
     * Display event team matches function
     *
     * @param int   $event_id event.
     * @param array $args array of arguments.
     */
function event_team_match_dropdown( int $event_id, array $args = array() ): string {
    $args['id'] = $event_id;
    return Template_Tag_Dispatcher::render( 'event-team-matches', $args );
}
    /**
     * Display event dropdown function
     *
     * @param int   $competition_id event.
     * @param array $args array of arguments.
     */
function event_dropdown( int $competition_id, array $args = array() ): string {
    $args['id'] = $competition_id;
    return Template_Tag_Dispatcher::render( 'event-dropdown', $args );
}
    /**
     * Display league dropdown function
     *
     * @param int   $event_id event.
     * @param array $args array of arguments.
     */
function league_dropdown( int $event_id, array $args = array() ): string {
    $args['id'] = $event_id;
    return Template_Tag_Dispatcher::render( 'league-dropdown', $args );
}
    /**
     * Display team order players function
     *
     * @param int   $event_id event.
     * @param array $args array of arguments.
     */
function team_order_players( int $event_id, array $args = array() ): string {
    $args['id'] = $event_id;
    return Template_Tag_Dispatcher::render( 'team-order-players', $args );
}

/**
 * Display competition matches function
 *
 * @param int   $competition_id competition.
 * @param array $args array of arguments.
 */
function competition_matches( int $competition_id, array $args = array() ): void {
    $args['id'] = $competition_id;
    echo Template_Tag_Dispatcher::render( 'competition-matches', $args );
}
/**
 * Display competition winners function
 *
 * @param int   $competition_id competition.
 * @param array $args array of arguments.
 */
function competition_winners( int $competition_id, array $args = array() ): void {
    $args['id'] = $competition_id;
    echo Template_Tag_Dispatcher::render( 'competition-winners', $args );
}
/**
 * Display player search function
 *
 * @param string $search_string search string.
 * @param array  $args array of arguments.
 */
function player_search( string $search_string, array $args = array() ): string {
    $args['search'] = $search_string;
    return Template_Tag_Dispatcher::render( 'search-players', $args );
}
/**
 * Display withdrawn team email
 *
 * @param array $args array of arguments.
 */
function withdrawn_team_email( array $args = array() ): string {
    return Template_Tag_Dispatcher::render( 'withdrawn-team', $args );
}

/**
 * Generate the withdrawn team notification for a match.
 *
 * @param int   $match_id Match identifier.
 * @param array $args Additional shortcode arguments.
 *
 * @return string Rendered withdrawn team match notification.
 */
function match_team_withdrawn_notification( int $match_id, array $args = array() ): string {
    $args['id'] = $match_id;

    return Template_Tag_Dispatcher::render( 'withdrawn-team-match', $args );
}
    /**
     * Display message
     *
     * @param int   $message_id id of message.
     * @param array $args array of arguments.
     */
function show_message( int $message_id, array $args = array() ): string {
    $args['id'] = $message_id;
    return Template_Tag_Dispatcher::render( 'show-message', $args );
}
    /**
     * Display alert
     *
     * @param string      $message message.
     * @param string      $type alert type.
     * @param string|null $template modal or null.
     */
function show_alert( string $message, string $type, ?string $template = null ): string {
    $args['msg']      = $message;
    $args['type']     = $type;
    $args['template'] = $template;
    return Template_Tag_Dispatcher::render( 'show-alert', $args );
}
    /**
     * Display invoice
     *
     * @param int   $invoice_id invoice id.
     * @param array $args array of arguments.
     */
function show_invoice( int $invoice_id, array $args = array() ): string {
    $args['id'] = $invoice_id;
    return Template_Tag_Dispatcher::render( 'invoice', $args );
}
    /**
     * Get tab
     */
function get_tab(): ?string {
    return Request_Context::tab();
}

    /**
     * Function to determine if LTA tennis number required
     *
     * @return bool
     */
function is_lta_number_required(): bool {
    global $racketmanager;
    if ( isset( $racketmanager->option_service ) && $racketmanager->option_service instanceof Option_Service ) {
        return $racketmanager->option_service->is_lta_number_required();
    }
    if ( isset( $racketmanager->container ) && $racketmanager->container->has( Option_Service::class ) ) {
        $service = $racketmanager->container->get( Option_Service::class );
        if ( $service instanceof Option_Service ) {
            return $service->is_lta_number_required();
        }
    }
    $options = $racketmanager?->get_options( 'rosters' );
    return is_array( $options ) && ! empty( $options['btm'] );
}
    /**
     * Display purchase order modal
     *
     * @param int   $invoice_id invoice.
     * @param array $args additional arguments as associative array (optional).
     *
     * @category template-tags
     */
function show_purchase_order_modal( int $invoice_id, array $args = array() ): string {
    $args['id'] = $invoice_id;
    return Template_Tag_Dispatcher::render( 'purchase-order', $args );
}
    /**
     * Display club role modal
     *
     * @param int   $club_role_id club role.
     * @param array $args additional arguments as associative array (optional).
     *
     * @category template-tags
     */
function show_club_role_modal( int $club_role_id, array $args = array() ): string {
    $args['id'] = $club_role_id;
    return Template_Tag_Dispatcher::render( 'club-role-modal', $args );
}

if ( ! function_exists( 'Racketmanager\manage_url' ) ) {
    /**
     * Resolve management URL for administrative and portal sections.
     *
     * @param string               $section    Section identifier (e.g. 'clubs', 'competitions').
     * @param string               $view       Optional subview (e.g. 'club', 'players').
     * @param array<string, mixed> $query_args Optional query parameters.
     *
     * @return string
     */
    function manage_url( string $section, string $view = '', array $query_args = array() ): string {
        global $racketmanager;
        if ( isset( $racketmanager->container ) && $racketmanager->container->has( Manage_Url_Resolver_Interface::class ) ) {
            return $racketmanager->container->get( Manage_Url_Resolver_Interface::class )->get_url( $section, $view, $query_args );
        }

        $route_mapper = new Manage_Route_Mapper();
        $admin_page   = $route_mapper->section_to_admin_page( $section );
        $query        = array( 'page' => $admin_page );
        if ( '' !== $view ) {
            $query['view'] = $view;
        }
        $query = array_merge( $query, $query_args );

        return admin_url( 'admin.php?' . http_build_query( $query ) );
    }
}

if ( ! function_exists( 'Racketmanager\is_manage_portal_context' ) ) {
    /**
     * Check whether the current request is executing within the frontend management portal context.
     *
     * @return bool
     */
    function is_manage_portal_context(): bool {
        global $racketmanager;
        if ( isset( $racketmanager->container ) && $racketmanager->container->has( Manage_Url_Resolver_Interface::class ) ) {
            return $racketmanager->container->get( Manage_Url_Resolver_Interface::class )->is_portal_context();
        }

        return false;
    }
}
