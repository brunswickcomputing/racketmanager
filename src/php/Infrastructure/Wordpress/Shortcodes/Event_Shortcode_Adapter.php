<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Shortcodes;

use Racketmanager\Presentation\Presenters\Query_Label_Presenter;
use Racketmanager\Presentation\Presenters\Query_Error_Presenter;
use BackedEnum;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Presentation\Presenters\Fixture_Presentation_Adapter;
use Racketmanager\Application\Event\DTOs\Event_Clubs_Result;
use Racketmanager\Application\Event\DTOs\Event_Draw_Result;
use Racketmanager\Application\Event\DTOs\Event_Dropdown_Result;
use Racketmanager\Application\Event\DTOs\Event_Matches_Result;
use Racketmanager\Application\Event\DTOs\Event_Page_Result;
use Racketmanager\Application\Event\DTOs\Event_Partner_Result;
use Racketmanager\Application\Event\DTOs\Event_Players_Result;
use Racketmanager\Application\Event\DTOs\Event_Standings_Result;
use Racketmanager\Application\Event\DTOs\Event_Team_Matches_Result;
use Racketmanager\Application\Event\DTOs\Event_Teams_Result;
use Racketmanager\Application\Event\DTOs\Team_Order_Players_Result;
use Racketmanager\Application\Event\Queries\Get_Event_Clubs_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Draw_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Dropdown_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Matches_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Partner_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Players_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Standings_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Team_Matches_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Teams_Handler;
use Racketmanager\Application\Event\Queries\Get_Team_Order_Players_Handler;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Infrastructure\Wordpress\Request\Event\Event_Request_Parser;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\Presenters\Team_Details_Presenter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use function is_array;
use function is_numeric;
use function is_object;
use function method_exists;
use function str_replace;

/**
 * Adapts event-related shortcode requests to query handlers, presenters, and view rendering.
 *
 * Converts shortcode attributes and active query variables into event query objects for event
 * details, standings, draws, matches, clubs, teams, players, partners, team matches, team order
 * players, and dropdown content. Delegates data retrieval to the corresponding handler, converts
 * successful results into shortcode view models, and renders the resulting output.
 *
 * Returns an empty string when the required handler is not available. Renders an error view model
 * when a handler returns an error result.
 */
readonly class Event_Shortcode_Adapter implements Shortcode_Adapter_Interface {
    /**
     * Initialises the shortcode controller with required presenters and optional handlers, renderers, and query services.
     *
     * @param Competition_Shortcode_Presenter      $competition_shortcode_presenter Presenter for competition shortcode output.
     * @param Tournament_Presenter                 $tournament_presenter Presenter for tournament data.
     * @param Player_Presenter                     $player_presenter Presenter for player data.
     * @param Team_Details_Presenter               $team_details_presenter Presenter for team details.
     * @param Get_Fixture_Presentation_Row_Handler $fixture_row_handler Handler assembling fixture rows.
     * @param Current_User_Interface               $current_user Current user provider.
     * @param Template_Renderer_Interface          $template_renderer Renderer for shared team rows.
     * @param Shortcode_View_Presenter|null        $view_presenter Optional presenter for shortcode views.
     * @param Get_Event_Handler|null               $event_handler Optional handler for retrieving event data.
     * @param Get_Event_Standings_Handler|null     $standings_handler Optional handler for retrieving event standings.
     * @param Get_Event_Draw_Handler|null          $draw_handler Optional handler for retrieving event draw data.
     * @param Get_Event_Matches_Handler|null       $matches_handler Optional handler for retrieving event matches.
     * @param Get_Event_Clubs_Handler|null         $clubs_handler Optional handler for retrieving event clubs.
     * @param Get_Event_Teams_Handler|null         $teams_handler Optional handler for retrieving event teams.
     * @param Get_Event_Players_Handler|null       $players_handler Optional handler for retrieving event players.
     * @param Get_Event_Partner_Handler|null       $partner_handler Optional handler for retrieving event partner data.
     * @param Get_Event_Team_Matches_Handler|null  $team_matches_handler Optional handler for retrieving team matches.
     * @param Get_Team_Order_Players_Handler|null  $team_order_players_handler Optional handler for retrieving team order players.
     * @param Get_Event_Dropdown_Handler|null      $dropdown_handler Optional handler for retrieving event dropdown data.
     * @param Query_Vars_Interface|null            $query_vars Optional query variable provider.
     *
     * @return void
     */
    public function __construct(
        private Competition_Shortcode_Presenter $competition_shortcode_presenter,
        private Tournament_Presenter $tournament_presenter,
        private Player_Presenter $player_presenter,
        private Team_Details_Presenter $team_details_presenter,
        private Get_Fixture_Presentation_Row_Handler $fixture_row_handler,
        private Current_User_Interface $current_user,
        private Template_Renderer_Interface $template_renderer,
        private ?Shortcode_View_Presenter $view_presenter = null,
        private ?Get_Event_Handler $event_handler = null,
        private ?Get_Event_Standings_Handler $standings_handler = null,
        private ?Get_Event_Draw_Handler $draw_handler = null,
        private ?Get_Event_Matches_Handler $matches_handler = null,
        private ?Get_Event_Clubs_Handler $clubs_handler = null,
        private ?Get_Event_Teams_Handler $teams_handler = null,
        private ?Get_Event_Players_Handler $players_handler = null,
        private ?Get_Event_Partner_Handler $partner_handler = null,
        private ?Get_Event_Team_Matches_Handler $team_matches_handler = null,
        private ?Get_Team_Order_Players_Handler $team_order_players_handler = null,
        private ?Get_Event_Dropdown_Handler $dropdown_handler = null,
        private ?Query_Vars_Interface $query_vars = null
    ) {}

    /**
     * Assembles raw fixtures into presentation rows before they reach the presenter.
     *
     * Membership is only looked up when a user id is passed. Callers pass null for highlighted lists, where
     * membership is never shown.
     *
     * @param array    $matches Matches to assemble.
     * @param int|null $user_id Current user id for club membership flags; null skips the lookup.
     * @return array Matches with raw fixtures replaced by presentation adapters.
     */
    private function assemble_rows( array $matches, ?int $user_id ): array {
        foreach ( $matches as $key => $match ) {
            if ( $match instanceof Fixture ) {
                $matches[ $key ] = Fixture_Presentation_Adapter::from_row(
                    $this->fixture_row_handler->handle( $match, load_rubbers: false, user_id: $user_id )
                );
            }
        }
        return $matches;
    }

    /**
     * Renders the event shortcode output using provided attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes or attribute string used to build the event query.
     *
     * @return string Rendered event output, rendered error output, or an empty string when no result is available.
     */
    public function show_event( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::event( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->event_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->render_vm( $this->present_event( $result ) );
    }

    /**
     * Renders the standings for an event based on shortcode attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes or attribute string used to build the event standings query.
     *
     * @return string Rendered event standings output, rendered error output, or an empty string when no result is available.
     */
    public function show_event_standings( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::event_standings( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->standings_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->render_vm( $this->present_standings( $result ) );
    }

    /**
     * Renders the draw view for an event using shortcode attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes or attribute string used to build the event draw query.
     *
     * @return string Rendered event draw output, rendered error output, or an empty string when no draw handler result is available.
     */
    public function show_event_draw( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::event_draw( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->draw_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->render_vm( $this->present_draw( $result ) );
    }

    /**
     * Renders event matches based on shortcode attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes used to build the event matches query.
     *
     * @return string Rendered event matches output, rendered error output, or an empty string when no result is available.
     */
    public function show_event_matches( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::event_matches( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->matches_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->render_vm( $this->present_matches( $result ) );
    }

    /**
     * Renders event clubs using shortcode attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes used to build the event clubs query.
     *
     * @return string Rendered event clubs output, rendered error output, or an empty string when no result is available.
     */
    public function show_event_clubs( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::event_clubs( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->clubs_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->render_vm( $this->present_clubs( $result ) );
    }

    /**
     * Renders event teams based on shortcode attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes used to build the event teams query.
     *
     * @return string Rendered event teams output, rendered error output, or an empty string when no result is available.
     */
    public function show_event_teams( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::event_teams( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->teams_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->render_vm( $this->present_teams( $result ) );
    }

    /**
     * Renders event players based on shortcode attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes used to build the event players query.
     *
     * @return string Rendered event players output, rendered error output, or an empty string when no result is available.
     */
    public function show_event_players( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::event_players( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->players_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->render_vm( $this->present_players( $result ) );
    }

    /**
     * Renders event partner information based on shortcode attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes used to build the event partner query.
     *
     * @return string Rendered event partner output, rendered modal error output, or an empty string when no result is available.
     */
    public function show_event_partner( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::event_partner( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->partner_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ), 'modal' ) );
        }

        return $this->render_vm( $this->present_partner( $result ) );
    }

    /**
     * Renders matches for an event team using shortcode attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes used to build the event team matches query.
     *
     * @return string Rendered event team matches output, rendered error output, or an empty string when no result is available.
     */
    public function show_event_team_matches( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::event_team_matches( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->team_matches_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->render_vm( $this->present_team_matches( $result ) );
    }

    /**
     * Renders team order players based on shortcode attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes used to build the team order players query.
     *
     * @return string Rendered team order players output, rendered error output, or an empty string when no result is available.
     */
    public function show_team_order_players( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::team_order_players( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->team_order_players_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->render_vm( $this->present_team_order_players( $result ) );
    }

    /**
     * Renders an event dropdown based on shortcode attributes and current query variables.
     *
     * @param array|string $atts Shortcode attributes used to build the event dropdown query.
     *
     * @return string Rendered event dropdown output, rendered error output, or an empty string when no result is available.
     */
    public function show_dropdown( array|string $atts = [] ): string {
        $query_vars = $this->extract_query_vars();
        $query      = Event_Request_Parser::event_dropdown( $this->normalize_atts( $atts, $query_vars ), $query_vars );

        $result = $this->dropdown_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        if ( $result->is_error() ) {
            return $this->render_vm( Shortcode_View_Model::for_error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->render_vm( $this->present_dropdown( $result ) );
    }

    /**
     * Builds a shortcode view model for an event page result.
     *
     * @param Event_Page_Result $result Event page result containing template data, event details, season context, menu state, and display options.
     *
     * @return Shortcode_View_Model View model configured with the event page template and presentation variables.
     */
    public function present_event( Event_Page_Result $result ): Shortcode_View_Model {
        $comp_presenter = $this->competition_shortcode_presenter;

        $event_header = $result->event ? $comp_presenter->present_event_header(
            event: $result->event,
            curr_season: $result->curr_season,
            seasons: $result->seasons,
            header_level: 1,
            post_id: $result->post_id,
            pagename_query: $result->pagename
        ) : null;

        $vars = [
            'event'            => $result->event,
            'seasons'          => $result->seasons,
            'curr_season'      => $result->curr_season,
            'tab'              => $result->tab,
            'menu_options'     => Query_Label_Presenter::menu( $result->menu_options ),
            'is_singular'      => $result->is_singular,
            'competition_type' => $result->competition_type,
            'event_seo_name'   => $result->event_seo_name,
            'event_header'     => $event_header,
        ];

        return Shortcode_View_Model::for_template(
            $result->template,
            $vars,
            false
        );
    }

    /**
     * Creates a view model for displaying event standings.
     *
     * @param Event_Standings_Result $result Event standings result containing the template, event, and related leagues.
     *
     * @return Shortcode_View_Model View model prepared with event standings data and league links.
     */
    public function present_standings( Event_Standings_Result $result ): Shortcode_View_Model {
        $comp_presenter = $this->competition_shortcode_presenter;

        $league_links = $result->event ? $comp_presenter->present_event_standings_links( $result->event, $result->leagues ) : [];

        return Shortcode_View_Model::for_template(
            $result->template,
            [
                'event'        => $result->event,
                'league_links' => $league_links,
            ],
            'event'
        );
    }

    /**
     * Creates a shortcode view model for an event draw result.
     *
     * @param Event_Draw_Result $result Event draw result containing the template and optional event data to present.
     *
     * @return Shortcode_View_Model View model prepared for rendering the event draw template.
     */
    public function present_draw( Event_Draw_Result $result ): Shortcode_View_Model {
        $comp_presenter = $this->competition_shortcode_presenter;

        $event = $result->event ? $comp_presenter->present_event_draw( $result->event ) : null;

        return Shortcode_View_Model::for_template(
            $result->template,
            [
                'event' => $event,
            ],
            'event'
        );
    }

    /**
     * Prepares event match data for rendering and returns a shortcode view model.
     *
     * @param Event_Matches_Result $result Event matches result containing the event data and template name.
     *
     * @return Shortcode_View_Model View model containing the presented event data for the configured template.
     */
    public function present_matches( Event_Matches_Result $result ): Shortcode_View_Model {
        $tourn_presenter = $this->tournament_presenter;

        $event = $result->event;
        if ( $event && ! empty( $event->leagues ) && is_array( $event->leagues ) ) {
            foreach ( $event->leagues as $league ) {
                if ( isset( $league->finals ) && is_array( $league->finals ) ) {
                    foreach ( $league->finals as $final ) {
                        if ( isset( $final->matches ) && is_array( $final->matches ) ) {
                            $final->matches = $tourn_presenter->present_match_list(
                                $this->assemble_rows( $final->matches, $this->current_user->id() ),
                                $tourn_presenter->is_tournament_competition( $event->competition ?? null ),
                                [ 'show_header' => false ]
                            );
                        }
                    }
                }
            }
        }

        return Shortcode_View_Model::for_template(
            $result->template,
            [
                'event' => $event,
            ],
            'event'
        );
    }

    /**
     * Builds a shortcode view model for event club details or event club listings.
     *
     * @param Event_Clubs_Result $result Event clubs result containing the event, selected club, clubs collection, and template name.
     *
     * @return Shortcode_View_Model View model populated with presented club match groups, result groups, and related club, team, or player links.
     */
    public function present_clubs( Event_Clubs_Result $result ): Shortcode_View_Model {
        $comp_presenter  = $this->competition_shortcode_presenter;
        $tourn_presenter = $this->tournament_presenter;

        $event      = $result->event;
        $event_club = $result->event_club;

        if ( $event && $event_club ) {
            $event_club_id = method_exists( $event_club, 'get_id' ) ? $event_club->get_id() : ( $event_club->id ?? null );
            if ( ! empty( $event_club->matches ) && is_array( $event_club->matches ) ) {
                $presented_matches = [];
                foreach ( $event_club->matches as $key => $group_matches ) {
                    $presented_matches[ $key ] = $tourn_presenter->present_match_group(
                        $key,
                        $this->assemble_rows( $group_matches, null ),
                        $tourn_presenter->is_tournament_competition( $event->competition ?? null ),
                        [
                            'current_club' => $event_club_id,
                            'show_header'  => true,
                            'by_date'      => true,
                        ]
                    );
                }
                if ( $event_club instanceof Club ) {
                    $event_club->set_matches( $presented_matches );
                } else {
                    $event_club->matches = $presented_matches;
                }
            }
            if ( ! empty( $event_club->results ) ) {
                $presented_results = [];
                foreach ( $event_club->results as $key => $group_matches ) {
                    $presented_results[ $key ] = $tourn_presenter->present_match_group(
                        $key,
                        $this->assemble_rows( $group_matches, null ),
                        $tourn_presenter->is_tournament_competition( $event->competition ?? null ),
                        [
                            'current_club' => $event_club_id,
                            'show_header'  => true,
                            'by_date'      => true,
                        ]
                    );
                }
                if ( $event_club instanceof Club ) {
                    $event_club->set_results( $presented_results );
                } else {
                    $event_club->results = $presented_results;
                }
            }
        }

        $vars = [
            'event'      => $event,
            'event_club' => $event_club,
        ];

        if ( $event && $event_club ) {
            $club_details         = $comp_presenter->present_event_club_detail_links( $event, $event_club );
            $vars['club_url']     = $club_details['club_url'];
            $vars['team_links']   = $club_details['team_links'];
            $vars['player_links'] = $club_details['player_links'];
        } elseif ( $event ) {
            $vars['club_links'] = $comp_presenter->present_event_club_links( $event, $result->clubs );
        }

        return Shortcode_View_Model::for_template(
            $result->template,
            $vars,
            'event'
        );
    }

    /**
     * Builds the shortcode view model for event teams, including team match presentation,
     * team rows for team lists, and event team navigation links.
     *
     * @param Event_Teams_Result $result Event teams result containing the event, teams, selected team, template, and season context.
     *
     * @return Shortcode_View_Model View model prepared for rendering the event teams template.
     */
    public function present_teams( Event_Teams_Result $result ): Shortcode_View_Model {
        $comp_presenter    = $this->competition_shortcode_presenter;
        $tourn_presenter   = $this->tournament_presenter;
        $details_presenter = $this->team_details_presenter;

        $event = $result->event;
        $team  = $result->team;

        if ( $event && $team && ! empty( $team->matches ) && is_array( $team->matches ) ) {
            $presented_matches = ( $event->competition->is_player_entry ?? false )
                ? $tourn_presenter->present_match_cards( $team->matches, null, null, '', false, $tourn_presenter->is_tournament_competition( $event->competition ) )
                : $tourn_presenter->present_match_list(
                    $this->assemble_rows( $team->matches, null ),
                    $tourn_presenter->is_tournament_competition( $event->competition ?? null ),
                    [
                        'current_team' => (int) $team->id,
                        'show_header'  => false,
                    ]
                );

            if ( $team instanceof Team ) {
                $team->set_matches( $presented_matches );
            } else {
                $team->matches = $presented_matches;
            }
        }

        $team_rows      = [];
        $team_rows_html = [];
        if ( $event && null === $team && 'teams-list' === $result->template ) {
            $comp_type = isset( $event->competition->type )
                ? ( $event->competition->type instanceof BackedEnum ? $event->competition->type->value : (string) $event->competition->type )
                : 'event';
            $item_link = '/' . $comp_type . '/' . Seo_Slug::encode( (string) $event->name ) . '/' . $result->curr_season;
            $team_rows = $details_presenter->present_team_rows(
                $result->teams,
                $event,
                $item_link
            );
        }

        $team_links = $event ? $comp_presenter->present_event_teams_links( $event, $result->teams ) : [];

        if ( $event && null === $team && 'teams-list' !== $result->template ) {
            $comp_type = isset( $event->competition->type )
                ? ( $event->competition->type instanceof BackedEnum ? $event->competition->type->value : (string) $event->competition->type )
                : 'event';
            $team_rows = $details_presenter->present_cup_team_rows(
                is_array( $event->teams ?? null ) ? $event->teams : [],
                $event,
                '/' . $comp_type . '/' . Seo_Slug::encode( (string) $event->name ) . '/' . $result->curr_season,
                $team_links
            );
            foreach ( $team_rows as $row ) {
                $team_rows_html[] = $this->template_renderer->render( 'team', [ 'vm' => [ 'team' => $row ] ], 'includes' );
            }
        }

        if ( $event && $team ) {
            $details = $result->team_details;

            // The typed vm replaces the template scope, so route straight to team-details.
            return Shortcode_View_Model::for_template(
                'team-details',
                [
                    'object'       => $event,
                    'team_details' => $details,
                    'vm'           => $details_presenter->present_with_context( $event, $details, $result->user_can_edit_team ),
                ],
                false
            );
        }

        $vars = [
            'event'          => $event,
            'tab'            => 'teams',
            'curr_season'    => $result->curr_season,
            'team_rows'      => $team_rows,
            'team_rows_html' => $team_rows_html,
            'team_links'     => $team_links,
        ];

        return Shortcode_View_Model::for_template(
            $result->template,
            $vars,
            'event'
        );
    }

    /**
     * Builds a shortcode view model for displaying event players or a selected player.
     *
     * @param Event_Players_Result $result Event players result containing the template, event, players, and optional selected player.
     *
     * @return Shortcode_View_Model View model prepared with event player data for rendering.
     */
    public function present_players( Event_Players_Result $result ): Shortcode_View_Model {
        $comp_presenter   = $this->competition_shortcode_presenter;
        $player_presenter = $this->player_presenter;

        $event             = $result->event;
        $player_vm         = null;
        $match_group_links = [];
        $player_links      = [];
        $player_link       = null;

        if ( $result->player ) {
            $player_vm         = $player_presenter->present_player( $result->player );
            $match_group_links = $comp_presenter->present_player_match_group_links( $result->player->matches ?? [] );
        } elseif ( $event ) {
            $player_links = $comp_presenter->present_event_players_links( $event, $result->players );
            $player_link  = $comp_presenter->get_event_player_base_url( $event );
        }

        return Shortcode_View_Model::for_template(
            $result->template,
            [
                'event'             => $event,
                'player_vm'         => $player_vm,
                'match_group_links' => $match_group_links,
                'player_links'      => $player_links,
                'player_link'       => $player_link,
            ],
            'event'
        );
    }

    /**
     * Creates a shortcode view model for rendering an event partner result.
     *
     * @param Event_Partner_Result $result Event partner result containing template data and partner details.
     *
     * @return Shortcode_View_Model View model configured with the event partner template, context, and template type.
     */
    public function present_partner( Event_Partner_Result $result ): Shortcode_View_Model {
        return Shortcode_View_Model::for_template(
            $result->template,
            [
                'event'          => $result->event,
                'player_id'      => $result->player_id,
                'partner_name'   => $result->partner_name,
                'partner_btm'    => $result->partner_btm,
                'partner_id'     => $result->partner_id,
                'partner_gender' => $result->partner_gender,
                'date_end'       => $result->date_end,
                'season'         => $result->season,
                'modal'          => $result->modal,
                'tournament_id'  => $result->tournament_id,
            ],
            $result->template_type
        );
    }

    /**
     * Creates a shortcode view model for rendering team matches using the result template and match data.
     *
     * @param Event_Team_Matches_Result $result Team matches result containing the template and matches to render.
     *
     * @return Shortcode_View_Model View model configured for the team matches template.
     */
    public function present_team_matches( Event_Team_Matches_Result $result ): Shortcode_View_Model {
        return Shortcode_View_Model::for_template(
            $result->template,
            [
                'matches' => $result->matches,
            ],
            'event'
        );
    }

    /**
     * Creates a shortcode view model for rendering ordered team players.
     *
     * @param Team_Order_Players_Result $result Result containing the template and variables for the ordered team players view.
     *
     * @return Shortcode_View_Model View model configured with the ordered team players template, variables, and event context.
     */
    public function present_team_order_players( Team_Order_Players_Result $result ): Shortcode_View_Model {
        return Shortcode_View_Model::for_template(
            $result->template,
            $result->vars,
            'event'
        );
    }

    /**
     * Creates a shortcode view model for rendering an event dropdown.
     *
     * @param Event_Dropdown_Result $result Event dropdown result containing the template and leagues to render.
     *
     * @return Shortcode_View_Model View model configured for the event dropdown template.
     */
    public function present_dropdown( Event_Dropdown_Result $result ): Shortcode_View_Model {
        return Shortcode_View_Model::for_template(
            $result->template,
            [
                'leagues' => $result->leagues,
            ],
            'event'
        );
    }

    /**
     * Renders a shortcode view model using the configured view presenter.
     *
     * @param Shortcode_View_Model $vm View model to render.
     *
     * @return string Rendered shortcode output, or an empty string when no view presenter is available.
     */
    private function render_vm( Shortcode_View_Model $vm ): string {
        if ( $this->view_presenter ) {
            return $this->view_presenter->render( $vm );
        }

        return '';
    }

    /**
     * Retrieves all available query variables.
     *
     * @return array Query variables, or an empty array when none are available.
     */
    private function extract_query_vars(): array {
        return $this->query_vars?->all() ?? [];
    }

    /**
     * Normalises shortcode attributes and resolves missing event identifiers from query variables.
     *
     * @param array|string $atts Shortcode attributes to normalize.
     * @param array        $query_vars Query variables used to resolve event ID or event name when not provided in the attributes.
     *
     * @return array Normalized shortcode attributes with a resolved event ID or event name when available.
     */
    private function normalize_atts( array|string $atts, array $query_vars ): array {
        $atts_array = is_array( $atts ) ? $atts : [];

        if ( ! isset( $atts_array['id'] ) && ! isset( $atts_array['event_id'] ) ) {
            $event_id = $this->resolve_event_id( $atts_array, $query_vars );
            if ( $event_id ) {
                $atts_array['id'] = $event_id;
            } else {
                $event_name = $this->resolve_event_name( $atts_array, $query_vars );
                if ( $event_name ) {
                    $atts_array['event_name'] = $event_name;
                }
            }
        }

        return $atts_array;
    }

    /**
     * Resolves a positive event ID from shortcode attributes, or query variables.
     *
     * @param array $atts Shortcode attributes that may contain an event ID.
     * @param array $query_vars Query variables that may contain an event ID.
     *
     * @return int|null Resolved positive event ID, or null when no valid event ID is available.
     */
    private function resolve_event_id( array $atts, array $query_vars = [] ): ?int {
        if ( isset( $atts['id'] ) && is_numeric( $atts['id'] ) && (int) $atts['id'] > 0 ) {
            return (int) $atts['id'];
        }
        if ( isset( $atts['event_id'] ) && is_numeric( $atts['event_id'] ) && (int) $atts['event_id'] > 0 ) {
            return (int) $atts['event_id'];
        }
        if ( isset( $query_vars['event_id'] ) && is_numeric( $query_vars['event_id'] ) && (int) $query_vars['event_id'] > 0 ) {
            return (int) $query_vars['event_id'];
        }

        return null;
    }

    /**
     * Resolves the event name from shortcode attributes, or query variables.
     *
     * @param array $atts Shortcode attributes that may contain an event name.
     * @param array $query_vars Query variables that may contain an event slug.
     *
     * @return string|null Resolved event name, or null when no event name is available.
     */
    private function resolve_event_name( array $atts, array $query_vars = [] ): ?string {
        if ( ! empty( $atts['event_name'] ) ) {
            return (string) $atts['event_name'];
        }
        if ( ! empty( $atts['event'] ) ) {
            return (string) $atts['event'];
        }
        if ( ! empty( $query_vars['event'] ) ) {
            return str_replace( '-', ' ', (string) $query_vars['event'] );
        }

        return null;
    }
}
