<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Exception;
use Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter;
use Racketmanager\Admin\Presenters\Admin_League_Matches_Presenter;
use Racketmanager\Admin\View_Models\League_Standings_Page_View_Model;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Application\Admin\Ports\League_Contact_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Match_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\League_Team_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Team_Query_Interface;
use Racketmanager\Application\League\Ports\League_View_State_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use RuntimeException;
use Throwable;

/**
 * Displays the league standings administration page and handles submitted league actions.
 */
final readonly class League_Standings_Admin_Controller {

    /**
     * Initialises the controller with league services, dispatchers, presenters, repositories, and guards.
     *
     * @param League_Service_Interface                   $league_service Service for league operations.
     * @param League_Match_Query_Interface               $league_match_queries Service for querying league data.
     * @param League_Team_Query_Interface                $league_team_queries Service for querying league data.
     * @param League_View_State_Interface                $league_view_state Service for querying league data.
     * @param League_Team_Action_Dispatcher_Interface    $league_team_dispatcher Dispatcher for league team actions.
     * @param League_Match_Action_Dispatcher_Interface   $league_match_dispatcher Dispatcher for league match actions.
     * @param League_Contact_Action_Dispatcher_Interface $league_contact_dispatcher Dispatcher for league contact actions.
     * @param Admin_Championship_Finals_Presenter        $finals_presenter Presenter for championship finals administration.
     * @param Admin_League_Matches_Presenter             $matches_presenter Presenter for league matches administration.
     * @param Fixture_Detail_Service_Interface           $fixture_detail_service Service for fixture detail operations.
     * @param Standings_Service_Interface                $standings_service Service for standings operations.
     * @param League_Team_Repository_Interface           $league_team_repository Repository for league team data.
     * @param Action_Guard_Interface                     $action_guard Guard for validating allowed actions.
     * @param Http_Request_Interface                     $request Request source used to detect HTTP method.
     *
     * @return void
     * @throws Throwable This constructor does not throw exceptions directly.
     */
    public function __construct(
        private League_Service_Interface $league_service,
        private League_Match_Query_Interface $league_match_queries,
        private League_Team_Query_Interface $league_team_queries,
        private League_View_State_Interface $league_view_state,
        private League_Team_Action_Dispatcher_Interface $league_team_dispatcher,
        private League_Match_Action_Dispatcher_Interface $league_match_dispatcher,
        private League_Contact_Action_Dispatcher_Interface $league_contact_dispatcher,
        private Admin_Championship_Finals_Presenter $finals_presenter,
        private Admin_League_Matches_Presenter $matches_presenter,
        private Fixture_Detail_Service_Interface $fixture_detail_service,
        private Standings_Service_Interface $standings_service,
        private League_Team_Repository_Interface $league_team_repository,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Builds the admin league page response, handling league actions and preparing view data.
     *
     * @param array $query Request query parameters used to identify the league, tab, filters, and pagination.
     * @param array $post Submitted form data used to process league contact, team, match, and update actions.
     *
     * @return array<string, mixed> Response data for rendering the league page or redirecting after an action.
     * @throws League_Not_Found_Exception | Exception If the league ID is missing or the requested league cannot be found.
     */
    public function league_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'view_leagues' );

        $is_post = $this->request->is_post();

        $league = $this->resolve_league( $query, $post );

        $this->league_view_state->set_season( $league );

        if ( $is_post ) {
            $post_response = $this->handle_post_request( $query, $post, $league );
            if ( null !== $post_response ) {
                return $post_response;
            }
        }

        return $this->handle_get_request( $query, $post, $is_post, $league );
    }

    /**
     * Resolves the target league entity from query or post data.
     *
     * @param array $query Request query parameters.
     * @param array $post  Submitted form data.
     *
     * @return League Target league entity.
     * @throws League_Not_Found_Exception If the league ID is missing or entity cannot be found.
     */
    private function resolve_league( array $query, array $post ): League {
        $league_id = isset( $query['league_id'] ) ? intval( $query['league_id'] ) : intval( $post['league_id'] ?? 0 );

        if ( ! $league_id ) {
            throw new League_Not_Found_Exception( esc_html__( 'League id not found', 'racketmanager' ) );
        }

        $league = $this->league_service->get_league( $league_id );
        if ( ! $league instanceof League ) {
            throw new League_Not_Found_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }

        return $league;
    }

    /**
     * Resolves the active tab to display on the league page.
     *
     * @param array  $query   Request query parameters.
     * @param array  $post    Submitted form data.
     * @param bool   $is_post Whether the current request is a POST request.
     * @param League $league  Target league entity.
     *
     * @return string Active tab name.
     */
    private function resolve_active_tab( array $query, array $post, bool $is_post, League $league ): string {
        $requested_tab = isset( $query['tab'] ) ? sanitize_key( wp_unslash( strval( $query['tab'] ) ) ) : '';
        $allowed_tabs  = array( 'standings', 'crosstable', 'matches', 'preliminary' );
        $tab           = in_array( $requested_tab, $allowed_tabs, true ) ? $requested_tab : 'standings';

        if ( $is_post && isset( $post['updateLeague'] ) && 'team' === $post['updateLeague'] && $league->is_championship ) {
            $tab = 'preliminary';
        }

        if ( isset( $query['match_day'] ) ) {
            $tab = 'matches';
        }

        if ( isset( $query['match_paged'] ) ) {
            $tab = 'matches';
        }

        return $tab;
    }

    /**
     * Configures league match day display settings based on query parameters and league settings.
     *
     * @param array  $query  Request query parameters.
     * @param League $league Target league entity.
     *
     * @return int|false Resolved match day number or false if not specified.
     */
    private function resolve_match_display_settings( array $query, League $league ): int|false {
        $match_day = false;

        if ( isset( $query['match_day'] ) ) {
            $match_day = intval( $query['match_day'] );
            $this->league_match_queries->set_match_day( $league, $match_day );
        } elseif ( 'current_match_day' === ( $league->settings['match_display'] ?? 'current_match_day' ) ) {
            $this->league_match_queries->set_match_day( $league, 'current' );
        } elseif ( 'all' === ( $league->settings['match_display'] ?? '' ) ) {
            $this->league_match_queries->set_match_day( $league, -1 );
        }

        return $match_day;
    }

    /**
     * Builds query arguments for retrieving league matches.
     *
     * @param League    $league  Target league entity.
     * @param string    $season  Current season identifier.
     * @param string    $group   Group filter value.
     * @param int|false $team_id Team ID filter value or false if none.
     *
     * @return array Query arguments for match retrieval.
     */
    private function build_match_query_args( League $league, string $season, string $group, int|false $team_id ): array {
        $match_args = array(
            'final' => '',
            'cache' => false,
        );
        if ( '' !== $season ) {
            $match_args['season'] = $season;
        }
        if ( '' !== $group ) {
            $match_args['group'] = $group;
        }
        if ( $team_id ) {
            $match_args['team_id'] = $team_id;
        }
        $match_limit = $league->get_match_query_args()['limit'] ?? 30;
        if ( is_numeric( $match_limit ) && (int) $match_limit > 0 ) {
            $match_args['limit'] = (int) $match_limit;
        }

        return $match_args;
    }

    /**
     * Resolves standings table teams based on query filters.
     *
     * @param array  $query  Request query parameters.
     * @param League $league Target league entity.
     * @param array  $teams  Initial list of league teams.
     *
     * @return array Standings team array.
     */
    private function resolve_standings_teams( array $query, League $league, array $teams ): array {
        if ( ! isset( $query['standingstable'] ) ) {
            return $teams;
        }

        $get                 = sanitize_text_field( wp_unslash( strval( $query['standingstable'] ) ) );
        $standings_match_day = false;
        $mode                = 'all';
        if ( preg_match( '/match_day-\d/', $get, $hits ) ) {
            $res                 = explode( '-', $hits[0] );
            $standings_match_day = (int) $res[1];
        } elseif ( in_array( $get, array( 'home', 'away' ), true ) ) {
            $mode = htmlspecialchars( $get );
        }

        return $this->standings_service->get_standings( $league, $teams, (int) $standings_match_day, $mode );
    }

    /**
     * Prepares view model and renders GET response for the league standings page.
     *
     * @param array  $query   Request query parameters.
     * @param array  $post    Submitted form data.
     * @param bool   $is_post Whether the request is a POST request falling through to GET rendering.
     * @param League $league  Target league entity.
     *
     * @return array<string, mixed> Render response containing view model and optional messages.
     * @throws Exception If view data retrieval fails.
     */
    private function handle_get_request( array $query, array $post, bool $is_post, League $league ): array {
        $seasons     = $league->event->get_seasons();
        $messages    = array();
        $season      = $league->get_season();
        $league_mode = (string) ( $league->event->competition->settings['mode'] ?? '' );
        $cup         = 'championship' === $league_mode;
        $group       = isset( $query['group'] ) ? sanitize_text_field( wp_unslash( strval( $query['group'] ) ) ) : '';
        $team_id     = isset( $query['team_id'] ) ? intval( $query['team_id'] ) : false;

        $match_day = $this->resolve_match_display_settings( $query, $league );
        $tab       = $this->resolve_active_tab( $query, $post, $is_post, $league );

        if ( empty( $seasons ) ) {
            $messages = array(
                'message'      => __( 'You need to add at least one season for the competition', 'racketmanager' ),
                'message_type' => true,
            );
        }

        $match_args = $this->build_match_query_args( $league, $season, $group, $team_id );

        $teams = $this->league_team_queries->get_league_teams(
            $league,
            array(
                'season' => $season,
                'cache'  => false,
            )
        );
        $teams = is_array( $teams ) ? $teams : array();

        $finals             = array();
        $matches            = array();
        $pagination_matches = null;
        if ( 'championship' === $league_mode ) {
            $finals = $this->finals_presenter->present_league_finals( $league, $season, $this->league_match_queries, $this->fixture_detail_service );
        } else {
            $match_result       = $this->prepare_league_matches( $league, $match_args, $season, $group );
            $matches            = $match_result['matches'];
            $pagination_matches = $match_result['pagination_matches'];
        }

        $teams = $this->resolve_standings_teams( $query, $league, $teams );

        $crosstable_teams = array();
        $crosstable_cells = array();
        if ( ! $cup ) {
            $crosstable_teams = $this->hydrate_crosstable_teams( $teams );
            $crosstable_cells = $this->build_crosstable_cells( $league, $crosstable_teams );
        }

        $options = get_option( 'racketmanager', array() );
        $menu    = $this->get_menu( $league, $season );

        $page = isset( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-leagues';
        $view = isset( $query['view'] ) ? sanitize_text_field( wp_unslash( strval( $query['view'] ) ) ) : 'league';

        $vm = new League_Standings_Page_View_Model(
            league: $league,
            season: $season,
            tab: $tab,
            teams: $teams,
            cup: $cup,
            finals: $finals,
            matches: $matches,
            crosstable_teams: $crosstable_teams,
            crosstable_cells: $crosstable_cells,
            match_day: $match_day,
            group: $group,
            team_id: $team_id,
            options: is_array( $options ) ? $options : array(),
            seasons: $seasons,
            menu: $menu,
            league_mode: $league_mode,
            pagination_matches: $pagination_matches,
            page: $page,
            view: $view,
        );

        return array_merge(
            $messages,
            array(
                'view_model' => $vm,
            )
        );
    }

    /**
     * Hydrates raw team data into League_Team instances and filters out invalid entries.
     *
     * @param array $teams List of team records or League_Team instances to hydrate.
     *
     * @return League_Team[] List of hydrated League_Team instances.
     * @throws Exception If the team repository fails to hydrate a team record.
     */
    private function hydrate_crosstable_teams( array $teams ): array {
        $hydrated = array();
        foreach ( $teams as $team ) {
            if ( is_array( $team ) || ( is_object( $team ) && ! ( $team instanceof League_Team ) ) ) {
                $team = $this->league_team_repository->hydrate( $team );
            }
            if ( $team instanceof League_Team ) {
                $hydrated[] = $team;
            }
        }
        return $hydrated;
    }

    /**
     * Builds a crosstable cell matrix for the specified league and teams.
     *
     * @param League $league The league used to retrieve crosstable field values.
     * @param array  $teams The teams to use for both row and column positions in the crosstable.
     *
     * @return array A nested array of crosstable cell values indexed by row team ID and column team ID.
     * @throws Exception If retrieving a crosstable field value fails.
     */
    private function build_crosstable_cells( League $league, array $teams ): array {
        $cells = array();
        foreach ( $teams as $row_team ) {
            foreach ( $teams as $column_team ) {
                $cells[ (int) $row_team->id ][ (int) $column_team->id ] = $this->league_match_queries->get_crosstable_field( $league, (int) $row_team->id, (int) $column_team->id );
            }
        }
        return $cells;
    }

    /**
     * Prepares league matches and pagination data for presentation.
     *
     * @param League $league The league for which matches are prepared.
     * @param array  $match_args The query arguments used to retrieve matches.
     * @param string $season The season used when presenting the match collection.
     * @param string $group The group used when presenting the match collection.
     *
     * @return array An array containing the presented matches and pagination match count.
     * @throws Exception If retrieving matches, setting match counts, or presenting the match collection fails.
     */
    private function prepare_league_matches( League $league, array $match_args, string $season, string $group ): array {
        $match_args['reset_query_args'] = true;
        $matches                        = $this->league_match_queries->get_matches( $league, $match_args );
        $view_state                     = $this->league_match_queries->set_num_matches( $league );

        return array(
            'matches'            => $this->matches_presenter->present_collection( is_array( $matches ) ? $matches : array(), $league, $season, $group ),
            'pagination_matches' => $view_state->pagination_matches,
        );
    }

    /**
     * Builds the league administration menu for the specified season.
     *
     * @param League $league League instance used to determine menu items and visibility.
     * @param string $season Season identifier used when applying menu filters.
     *
     * @return array Filtered menu configuration for the league.
     * @throws RuntimeException If a registered menu filter fails while generating the menu.
     */
    private function get_menu( League $league, string $season ): array {
        $sport         = (string) ( $league->sport ?? '' );
        $menu          = array();
        $menu['teams'] = array(
            'title' => __( 'Add Teams', 'racketmanager' ),
            'cap'   => 'edit_teams',
            'show'  => true,
        );
        $menu['team']  = array(
            'title' => __( 'Add Team', 'racketmanager' ),
            'cap'   => 'edit_teams',
            'show'  => false,
        );
        $menu['match'] = array(
            'title' => __( 'Add Matches', 'racketmanager' ),
            'cap'   => 'edit_matches',
        );
        if ( $league->is_championship ) {
            $menu['match']['show'] = false;
            if ( ! empty( $league->event->competition->is_player_entry ) && empty( $league->championship->is_consolation ) ) {
                $menu['team']['show'] = true;
            }
        } else {
            $menu['match']['show'] = true;
        }
        $menu['contact'] = array(
            'title' => __( 'Contact', 'racketmanager' ),
            'cap'   => 'edit_teams',
            'show'  => true,
        );
        $menu            = apply_filters( 'racketmanager_league_menu_' . $sport, $menu, $league->id, $season );
        return apply_filters( 'racketmanager_league_menu_' . ( $league->mode ?? '' ), $menu, $league->id, $season );
    }

    /**
     * Handles submitted POST actions for a league and prepares the redirect response.
     *
     * @param array  $query  Request query parameters.
     * @param array  $post   Submitted form data.
     * @param League $league Target league entity.
     *
     * @return array<string, mixed>|null Redirect response array if a POST action was handled, or null to continue.
     */
    private function handle_post_request( array $query, array $post, League $league ): ?array {
        $action_envelope = $this->dispatch_post_action( $query, $post, $league );
        if ( null === $action_envelope ) {
            return null;
        }

        if ( 'contact' === $action_envelope['type'] ) {
            return array(
                'redirect'     => Admin_Redirect_Url_Builder::league_screen( $query ),
                'message'      => $action_envelope['dto']->message,
                'message_type' => Admin_Message_Mapper::to_legacy( $action_envelope['dto']->message_type ),
            );
        }

        $base_extra_args = 'team' === $action_envelope['type'] ? array( 'view' => 'league' ) : array();

        return $this->build_post_response( $query, $action_envelope['dto'], $base_extra_args );
    }

    /**
     * Dispatches POST mutations to the appropriate action dispatcher.
     *
     * @param array  $query  Request query parameters.
     * @param array  $post   Submitted form data.
     * @param League $league Target league entity.
     *
     * @return array{dto: Action_Result_DTO, type: string}|null Envelope with result DTO and action type, or null if unhandled.
     */
    private function dispatch_post_action( array $query, array $post, League $league ): ?array {
        if ( isset( $post['contactTeam'] ) ) {
            $response = array(
                'dto'  => $this->league_contact_dispatcher->handle( $post ),
                'type' => 'contact',
            );
        } elseif (
            isset( $post['doAction'] )
            || ( isset( $post['action'] ) && 'addTeamsToLeague' === $post['action'] )
            || isset( $post['saveRanking'] )
            || isset( $post['randomRanking'] )
            || isset( $post['ratingPointsRanking'] )
            || ( isset( $post['updateLeague'] ) && 'teams_manual' === $post['updateLeague'] )
        ) {
            $response = array(
                'dto'  => $this->league_team_dispatcher->handle( $query, $post, $league ),
                'type' => 'team',
            );
        } elseif (
            isset( $post['delMatches'] )
            || ( isset( $post['updateLeague'] ) && in_array( $post['updateLeague'], array( 'match', 'results' ), true ) )
        ) {
            $response = array(
                'dto'  => $this->league_match_dispatcher->handle( $query, $post, $league ),
                'type' => 'match',
            );
        }

        return $response ?? null;
    }

    /**
     * Formats a redirect response array with redirect URL, legacy message type, and flash data.
     *
     * @param array             $query           Request query parameters.
     * @param Action_Result_DTO $result          Action result DTO from dispatcher.
     * @param array             $base_extra_args Base extra arguments for the redirect URL.
     *
     * @return array<string, mixed> Redirect response array.
     */
    private function build_post_response( array $query, Action_Result_DTO $result, array $base_extra_args = array() ): array {
        $extra_args = $base_extra_args;
        if ( null !== $result->tab_override && '' !== $result->tab_override ) {
            $extra_args['tab'] = $result->tab_override;
        }
        $extra_args = array_merge( $extra_args, $result->query_params );

        return array(
            'redirect'     => Admin_Redirect_Url_Builder::league_screen( $query, $extra_args ),
            'message'      => $result->message,
            'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            'flash_data'   => $result->flash_data,
        );
    }
}
