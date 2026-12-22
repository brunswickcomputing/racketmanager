<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Shortcodes;

use Racketmanager\Infrastructure\Wordpress\Messages\Match_Day_Lookup;
use Racketmanager\Presentation\Presenters\Query_Label_Presenter;
use Racketmanager\Presentation\Presenters\Query_Error_Presenter;
use Racketmanager\Domain\Ports\Clock_Interface;
use BackedEnum;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Competition\Competition_Request_Parser;
use Racketmanager\Application\Competition\DTOs\Competition_Clubs_Result;
use Racketmanager\Application\Competition\DTOs\Competition_Entry_Result;
use Racketmanager\Application\Competition\DTOs\Competition_Events_Result;
use Racketmanager\Application\Competition\DTOs\Competition_Overview_Result;
use Racketmanager\Application\Competition\DTOs\Competition_Payment_Result;
use Racketmanager\Application\Competition\DTOs\Competition_Players_Result;
use Racketmanager\Application\Competition\DTOs\Competition_Teams_Result;
use Racketmanager\Application\Competition\DTOs\Competition_Winners_Result;
use Racketmanager\Application\Competition\DTOs\Competitions_List_Result;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Competition\Queries\Get_Competition_Clubs_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Dropdown_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Events_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Overview_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Payment_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Players_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Teams_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Winners_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competitions_Handler;
use Racketmanager\Application\Competition\Queries\Tournament_Entry_Access;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Application\Shared\Exceptions\Service_Missing_Exception;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Fixture_Presentation_Adapter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Presentation\View_Models\Tournament_Payment_View_Model;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Throwable;
use function current_user_can;
use function get_current_user_id;
use function is_array;
use function is_user_logged_in;
use function wp_enqueue_script;
use function wp_get_current_user;
use function __;

/**
 * Driving adapter for Competition shortcodes.
 */
readonly class Competition_Shortcode_Adapter implements Shortcode_Adapter_Interface {
    /**
     * @var Shortcode_View_Presenter|null
     */
    private ?Shortcode_View_Presenter $view_presenter;
    /**
     * @var Get_Competition_Entry_Handler|null
     */
    private ?Get_Competition_Entry_Handler $entry_handler;

    /**
     * Constructor.
     *
     * @param Competition_Shortcode_Presenter       $competition_shortcode_presenter Competition shortcode presenter.
     * @param Tournament_Presenter                  $tournament_presenter Tournament presenter.
     * @param Player_Presenter                      $player_presenter Player presenter.
     * @param Http_Request_Interface                $request Request.
     * @param Get_Fixture_Presentation_Row_Handler  $fixture_row_handler Fixture row handler.
     * @param Competition_Service|null              $competition_service Competition service.
     * @param Club_Query_Service_Interface|null     $club_service Club service.
     * @param Team_Service|null                     $team_service Team service.
     * @param Player_Service|null                   $player_service Player service.
     * @param Tournament_Service|null               $tournament_service Tournament service.
     * @param Finance_Service|null                  $finance_service Finance service.
     * @param Registration_Service|null             $registration_service Registration service.
     * @param Competition_Entry_Service|null        $competition_entry_service Competition entry service.
     * @param Shortcode_Template_Renderer|null      $template_renderer Template renderer.
     * @param Get_Competition_Handler|null          $get_competition_handler Get competition handler.
     * @param Get_Competition_Overview_Handler|null $overview_handler Get competition overview handler.
     * @param Get_Competition_Events_Handler|null   $events_handler Get competition events handler.
     * @param Get_Competition_Teams_Handler|null    $teams_handler Get competition teams handler.
     * @param Get_Competition_Clubs_Handler|null    $clubs_handler Get competition clubs handler.
     * @param Get_Competition_Players_Handler|null  $players_handler Get competition players handler.
     * @param Get_Competition_Winners_Handler|null  $winners_handler Get competition winners handler.
     * @param Shortcode_View_Presenter|null         $view_presenter Shortcode view presenter.
     * @param Option_Service|null                   $option_service Option service.
     * @param Get_Competition_Dropdown_Handler|null $dropdown_handler Get competition dropdown handler.
     * @param Get_Competitions_Handler|null         $competitions_handler Get competitions handler.
     * @param Get_Competition_Payment_Handler|null  $payment_handler Get competition payment handler.
     * @param Club_Entry_Selection_Service|null     $club_entry_selection Club entry selection service.
     * @param Get_Competition_Entry_Handler|null    $entry_handler Get competition entry handler.
     * @param Event_Query_Service|null              $event_query_service Event query service.
     * @param Query_Vars_Interface|null             $query_vars Query vars.
     * @param Clock_Interface|null                  $clock Clock port.
     */
    public function __construct(
        private Competition_Shortcode_Presenter $competition_shortcode_presenter,
        private Tournament_Presenter $tournament_presenter,
        private Player_Presenter $player_presenter,
        private Http_Request_Interface $request,
        private Get_Fixture_Presentation_Row_Handler $fixture_row_handler,
        private ?Competition_Service $competition_service = null,
        ?Club_Query_Service_Interface $club_service = null,
        ?Team_Service $team_service = null,
        ?Player_Service $player_service = null,
        ?Tournament_Service $tournament_service = null,
        ?Finance_Service $finance_service = null,
        ?Registration_Service $registration_service = null,
        ?Competition_Entry_Service $competition_entry_service = null,
        private ?Shortcode_Template_Renderer $template_renderer = null,
        private ?Get_Competition_Handler $get_competition_handler = null,
        private ?Get_Competition_Overview_Handler $overview_handler = null,
        private ?Get_Competition_Events_Handler $events_handler = null,
        private ?Get_Competition_Teams_Handler $teams_handler = null,
        private ?Get_Competition_Clubs_Handler $clubs_handler = null,
        private ?Get_Competition_Players_Handler $players_handler = null,
        private ?Get_Competition_Winners_Handler $winners_handler = null,
        ?Shortcode_View_Presenter $view_presenter = null,
        private ?Option_Service $option_service = null,
        private ?Get_Competition_Dropdown_Handler $dropdown_handler = null,
        private ?Get_Competitions_Handler $competitions_handler = null,
        private ?Get_Competition_Payment_Handler $payment_handler = null,
        private ?Club_Entry_Selection_Service $club_entry_selection = null,
        ?Get_Competition_Entry_Handler $entry_handler = null,
        private ?Event_Query_Service $event_query_service = null,
        private ?Query_Vars_Interface $query_vars = null,
        private ?Clock_Interface $clock = null
    ) {
        $this->view_presenter     = $view_presenter ?? ( $template_renderer ? new Shortcode_View_Presenter( $template_renderer ) : null );
        $selection_service        = $club_entry_selection ?? ( ( $club_service && $player_service ) ? new Club_Entry_Selection_Service( $club_service, $player_service ) : null );
        $entry_services_available = $selection_service && $competition_service && $tournament_service && $player_service && $club_service && $team_service && $registration_service && $competition_entry_service && $finance_service && $this->event_query_service && $this->clock;
        $this->entry_handler      = $entry_handler ?? ( $entry_services_available ? new Get_Competition_Entry_Handler(
            club_entry_selection: $selection_service,
            competition_service: $competition_service,
            tournament_event: $tournament_service,
            tournament_lookup: $tournament_service,
            tournament_overview: $tournament_service,
            tournament_player: $tournament_service,
            player_service: $player_service,
            club_service: $club_service,
            team_service: $team_service,
            registration_service: $registration_service,
            competition_entry_service: $competition_entry_service,
            finance_service: $finance_service,
            event_query_service: $this->event_query_service,
            clock: $this->clock
        ) : null );
    }

    /**
     * Assemble raw fixtures into presentation rows; membership stays with the row presenter for now.
     *
     * @param array $matches Matches.
     * @return array
     */
    private function assemble_rows( array $matches ): array {
        foreach ( $matches as $key => $match ) {
            if ( $match instanceof Fixture ) {
                $matches[ $key ] = Fixture_Presentation_Adapter::from_row(
                    $this->fixture_row_handler->handle( $match, load_rubbers: false, user_id: null )
                );
            }
        }
        return $matches;
    }

    /**
     * Show competitions shortcode: [competitions type=X age_group=X]
     *
     * @param array|string $atts Query attributes.
     *
     * @return string
     */
    public function show_competitions( array|string $atts = [] ): string {
        if ( ! $this->competitions_handler || ! $this->view_presenter ) {
            return $this->render_alert( __( 'Competition type not set', 'racketmanager' ) );
        }
        $query_vars = $this->extract_query_vars();
        $user_id    = is_user_logged_in() ? get_current_user_id() : null;
        $query      = Competition_Request_Parser::competitions( $atts, $query_vars, $this->request->query(), $user_id );

        $result = $this->competitions_handler->handle( $query );
        if ( $result->is_error() ) {
            return $this->view_presenter->render( Shortcode_View_Model::error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->view_presenter->render( $this->present_competitions( $result ) );
    }

    /**
     * Show competition shortcode: [competition competition=X season=X template=X]
     *
     * @param array|string $atts Query attributes.
     *
     * @return string
     * @throws Throwable Thrown if an error occurs.
     */
    public function show_competition( array|string $atts = [] ): string {
        if ( $this->get_competition_handler && $this->competition_shortcode_presenter ) {
            $query_vars = $this->extract_query_vars();
            $get        = $this->request->query();
            $query      = Competition_Request_Parser::competition( is_array( $atts ) ? $atts : [], $query_vars, $get );
            $vm         = $this->get_competition_handler->handle( $query );

            return $this->competition_shortcode_presenter->render( $vm );
        }

        return $this->render_alert( __( 'Competition not found', 'racketmanager' ) );
    }

    /**
     * Show competition overview: [competition-overview id=ID season=X template=X]
     *
     * @param array|string $atts Query attributes.
     *
     * @return string
     */
    public function show_competition_overview( array|string $atts = [] ): string {
        if ( $this->overview_handler && $this->view_presenter ) {
            $query_vars = $this->extract_query_vars();
            $get        = $this->request->query();
            $query      = Competition_Request_Parser::competition_overview( is_array( $atts ) ? $atts : [], $query_vars, $get );
            $result     = $this->overview_handler->handle( $query );

            if ( $result->is_error() ) {
                return $this->view_presenter->render( Shortcode_View_Model::error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
            }

            return $this->view_presenter->render( $this->present_overview( $result ) );
        }

        return $this->render_alert( __( 'Competition not found', 'racketmanager' ) );
    }

    /**
     * Show competition events: [competition-events id=ID season=X template=X]
     *
     * @param array|string $atts Query attributes.
     *
     * @return string
     * @throws Throwable If competition events cannot be rendered.
     */
    public function show_competition_events( array|string $atts = [] ): string {
        if ( $this->events_handler && $this->view_presenter ) {
            $query_vars = $this->extract_query_vars();
            $get        = $this->request->query();
            $query      = Competition_Request_Parser::competition_events( is_array( $atts ) ? $atts : [], $query_vars, $get );
            $result     = $this->events_handler->handle( $query );

            if ( $result->is_error() ) {
                return $this->view_presenter->render( Shortcode_View_Model::error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
            }

            return $this->view_presenter->render( $this->present_events( $result ) );
        }

        return $this->render_alert( __( 'Competition not found', 'racketmanager' ) );
    }

    /**
     * Show competition teams: [competition-teams id=ID season=X template=X]
     *
     * @param array|string $atts Query attributes.
     *
     * @return string
     */
    public function show_competition_teams( array|string $atts = [] ): string {
        if ( $this->teams_handler && $this->view_presenter ) {
            $query_vars = $this->extract_query_vars();
            $get        = $this->request->query();
            $query      = Competition_Request_Parser::competition_teams( is_array( $atts ) ? $atts : [], $query_vars, $get );
            $result     = $this->teams_handler->handle( $query );

            if ( $result->is_error() ) {
                return $this->view_presenter->render( Shortcode_View_Model::error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
            }

            return $this->view_presenter->render( $this->present_teams( $result ) );
        }

        return $this->render_alert( __( 'Competition not found', 'racketmanager' ) );
    }

    /**
     * Show competition clubs: [competition-clubs id=ID season=X clubs=X template=X]
     *
     * @param array|string $atts Query attributes.
     *
     * @return string
     */
    public function show_competition_clubs( array|string $atts = [] ): string {
        if ( $this->clubs_handler && $this->view_presenter ) {
            $query_vars = $this->extract_query_vars();
            $get        = $this->request->query();
            $query      = Competition_Request_Parser::competition_clubs( is_array( $atts ) ? $atts : [], $query_vars, $get );
            $result     = $this->clubs_handler->handle( $query );

            if ( $result->is_error() ) {
                return $this->view_presenter->render( Shortcode_View_Model::error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
            }

            return $this->view_presenter->render( $this->present_clubs( $result ) );
        }

        return $this->render_alert( __( 'Competition not found', 'racketmanager' ) );
    }

    /**
     * Show competition players: [competition-players id=ID season=X players=X template=X]
     *
     * @param array|string $atts Query attributes.
     *
     * @return string
     */
    public function show_competition_players( array|string $atts = [] ): string {
        if ( $this->players_handler && $this->view_presenter ) {
            $query_vars = $this->extract_query_vars();
            $get        = $this->request->query();
            $query      = Competition_Request_Parser::competition_players( is_array( $atts ) ? $atts : [], $query_vars, $get );
            $result     = $this->players_handler->handle( $query );

            if ( $result->is_error() ) {
                return $this->view_presenter->render( Shortcode_View_Model::error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
            }

            return $this->view_presenter->render( $this->present_players( $result ) );
        }

        return $this->render_alert( __( 'Competition not found', 'racketmanager' ) );
    }

    /**
     * Show competition winners: [competition-winners id=ID season=X template=X]
     *
     * @param array|string $atts Query attributes.
     *
     * @return string
     */
    public function show_competition_winners( array|string $atts = [] ): string {
        if ( $this->winners_handler && $this->view_presenter ) {
            $query_vars = $this->extract_query_vars();
            $get        = $this->request->query();
            $query      = Competition_Request_Parser::competition_winners( is_array( $atts ) ? $atts : [], $query_vars, $get );
            $result     = $this->winners_handler->handle( $query );

            if ( $result->is_error() ) {
                return $this->view_presenter->render( Shortcode_View_Model::error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
            }

            return $this->view_presenter->render( $this->present_winners( $result ) );
        }

        return $this->render_alert( __( 'Competition not found', 'racketmanager' ) );
    }

    /**
     * Show competition entry: [competition-entry id=ID template=X]
     *
     * @param array|string $atts Query attributes.
     * @throws Service_Missing_Exception Service_Missing_Exception Service is missing.
     * @return string
     */
    public function show_competition_entry( array|string $atts = [] ): string {
        if ( ! is_user_logged_in() ) {
            return $this->render_alert( __( 'You need to be logged in to enter', 'racketmanager' ) );
        }

        if ( ! $this->entry_handler && ! $this->event_query_service ) {
            throw new Service_Missing_Exception( 'Competition entry requires Event_Query_Service.' );
        }

        if ( ! $this->entry_handler || ! $this->view_presenter ) {
            return $this->render_alert( __( 'Competition not found', 'racketmanager' ) );
        }

        $query_vars = [
            'competition_name' => $this->query_vars?->get( 'competition_name' ),
            'competition_type' => $this->query_vars?->get( 'competition_type' ),
            'tournament'       => $this->query_vars?->get( 'tournament' ),
            'season'           => $this->query_vars?->get( 'season' ),
            'club_name'        => $this->query_vars?->get( 'club_name' ),
            'player_id'        => $this->query_vars?->get( 'player_id' ),
        ];
        $query      = Competition_Request_Parser::competition_entry(
            $atts,
            $query_vars,
            wp_get_current_user()->ID ?? 0,
            current_user_can( 'manage_racketmanager' )
        );
        $query      = $query->with_entry_level( $this->get_entry_level( $query ) );

        $result = $this->entry_handler->handle( $query );
        if ( $result->is_error() ) {
            return $this->view_presenter->render( Shortcode_View_Model::error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->view_presenter->render( $this->present_entry( $result ) );
    }

    /**
     * Map a competition entry query result onto the shortcode view model.
     *
     * @param Competition_Entry_Result $result Competition entry result.
     *
     * @return Shortcode_View_Model
     */
    public function present_entry( Competition_Entry_Result $result ): Shortcode_View_Model {
        $comp_presenter = $this->competition_shortcode_presenter;
        foreach ( (array) $result->events as $entry_event ) {
            if ( is_object( $entry_event ) && is_array( $entry_event->event_teams ?? null ) ) {
                foreach ( $entry_event->event_teams as $entry_team ) {
                    if ( is_object( $entry_team ) && 0 === (int) ( $entry_team->team_id ?? -1 ) && isset( $entry_team->name ) ) {
                        $entry_team->name = Query_Label_Presenter::text( (string) $entry_team->name );
                    }
                }
            }
        }

        if ( 'clubs_list' === $result->type ) {
            $club_urls                  = $comp_presenter->present_entry_form_club_urls( $result->clubs );
            $vars                       = [
                'competition'        => $result->competition,
                'season'             => $result->season,
                'competition_season' => $result->competition_season,
                'clubs'              => $result->clubs,
                'club_urls'          => $club_urls,
            ];
            $vars['competition_header'] = $comp_presenter->present_header(
                competition: $result->competition,
                competition_season: $result->competition_season,
                season: $result->season,
                seasons: method_exists( $result->competition, 'get_seasons' ) ? $result->competition->get_seasons() : []
            );

            return new Shortcode_View_Model(
                'entry-form-clubs-list',
                $vars
            );
        }

        if ( 'cup' === $result->type ) {
            $vars                         = [
                'competition'        => $result->competition,
                'club'               => $result->club,
                'season'             => $result->season,
                'competition_season' => $result->competition_season,
                'events'             => $result->events,
                'ladies_teams'       => $result->ladies_teams,
                'mens_teams'         => $result->mens_teams,
                'mixed_teams'        => $result->mixed_teams,
                'match_days'         => Match_Day_Lookup::all(),
                'rules_url'          => $comp_presenter->get_rules_url( $result->competition ),
                'back_url'           => $comp_presenter->get_club_url( $result->club ),
            ];
            $vars['competition_header']   = $comp_presenter->present_header(
                competition: $result->competition,
                competition_season: $result->competition_season,
                season: $result->season,
                seasons: method_exists( $result->competition, 'get_seasons' ) ? $result->competition->get_seasons() : []
            );
            $vars['date_closing']         = $result->date_closing;
            $vars['date_closing_display'] = $comp_presenter->present_closing_date( $result->date_closing );

            return new Shortcode_View_Model(
                $result->template,
                $vars,
                'entry'
            );
        }

        if ( 'league' === $result->type ) {
            $vars                         = [
                'competition'        => $result->competition,
                'club'               => $result->club,
                'season'             => $result->season,
                'competition_season' => $result->competition_season,
                'events'             => $result->events,
                'match_days'         => Match_Day_Lookup::all(),
                'rules_url'          => $comp_presenter->get_rules_url( $result->competition ),
                'back_url'           => $comp_presenter->get_club_url( $result->club ),
            ];
            $vars['competition_header']   = $comp_presenter->present_header(
                competition: $result->competition,
                competition_season: $result->competition_season,
                season: $result->season,
                seasons: method_exists( $result->competition, 'get_seasons' ) ? $result->competition->get_seasons() : []
            );
            $vars['date_closing']         = $result->date_closing;
            $vars['date_closing_display'] = $comp_presenter->present_closing_date( $result->date_closing );

            return new Shortcode_View_Model(
                $result->template,
                $vars,
                'entry'
            );
        }

        // 'tournament'
        $tournament                   = $result->tournament;
        $tournament_presenter         = $this->tournament_presenter;
        $vars                         = [
            'tournament'       => $tournament,
            'player'           => $result->player,
            'events'           => $result->events,
            'player_entries'   => $result->player_entries,
            'club_memberships' => $result->club_memberships,
            'tournament_entry' => $result->tournament_entry,
            'season'           => $result->season,
            'back_url'         => $tournament_presenter->get_link( $tournament ),
        ];
        $tournament_entry             = $result->tournament_entry;
        $access                       = Tournament_Entry_Access::resolve(
            is_open: $tournament?->is_open ?? false,
            is_closed: $tournament?->is_closed ?? false,
            user_id: $result->user_id,
            player_id: $result->player?->id ?? 0,
            can_manage: $result->can_manage,
            is_withdrawal: $tournament?->is_withdrawal ?? false,
            is_started: $tournament?->is_started ?? false,
            entered: null !== $tournament_entry,
            entry_is_pending: $tournament_entry instanceof Tournament_Entry && $tournament_entry->is_pending(),
            entry_is_withdrawn: $tournament_entry instanceof Tournament_Entry && $tournament_entry->is_withdrawn()
        );
        $vars                         = array_merge( $vars, $access->to_vars() );
        $vars['tournament_header']    = $tournament_presenter->present_header( $tournament, false, $result->can_manage );
        $tournament_dates             = $tournament_presenter->present_dates( $tournament );
        $vars['tournament_dates']     = $tournament_dates;
        $vars['date_closing_display'] = $tournament_dates->date_closing_display;

        return new Shortcode_View_Model(
            $result->template,
            $vars,
            'entry'
        );
    }

    /**
     * Map an overview query result onto the shortcode view model.
     *
     * @param Competition_Overview_Result $result competition overview result.
     *
     * @return Shortcode_View_Model
     */
    public function present_overview( Competition_Overview_Result $result ): Shortcode_View_Model {
        $presenter   = $this->competition_shortcode_presenter;
        $overview_vm = $presenter->present_overview(
            competition: $result->competition,
            overview: $result->overview,
            competition_season: $result->competition_season
        );

        return new Shortcode_View_Model(
            template: $result->template,
            vars: [
                'competition'        => $result->competition,
                'overview'           => $result->overview,
                'competition_season' => $result->competition_season,
                'overview_vm'        => $overview_vm,
            ],
            template_type: 'competition'
        );
    }

    /**
     * Map an events query result onto the shortcode view model.
     *
     * @param Competition_Events_Result $result competition events result.
     *
     * @return Shortcode_View_Model
     */
    public function present_events( Competition_Events_Result $result ): Shortcode_View_Model {
        $presenter   = $this->competition_shortcode_presenter;
        $event_links = $presenter->present_competition_events_links( $result->competition, $result->events );

        return new Shortcode_View_Model(
            template: $result->template,
            vars: [
                'competition' => $result->competition,
                'events'      => $result->events,
                'event_links' => $event_links,
                'tab'         => 'events',
            ],
            template_type: 'competition'
        );
    }

    /**
     * Map a teams query result onto the shortcode view model.
     *
     * @param Competition_Teams_Result $result competition teams result.
     *
     * @return Shortcode_View_Model
     */
    public function present_teams( Competition_Teams_Result $result ): Shortcode_View_Model {
        $presenter  = $this->competition_shortcode_presenter;
        $team_links = $presenter->present_competition_teams_links( $result->competition, $result->teams );

        return new Shortcode_View_Model(
            template: $result->template,
            vars: [
                'competition' => $result->competition,
                'teams'       => $result->teams,
                'team_links'  => $team_links,
                'tab'         => 'teams',
            ],
            template_type: 'competition'
        );
    }

    /**
     * Map a clubs query result onto the shortcode view model.
     *
     * @param Competition_Clubs_Result $result competition clubs result.
     *
     * @return Shortcode_View_Model
     */
    public function present_clubs( Competition_Clubs_Result $result ): Shortcode_View_Model {
        $competition_club = $result->competition_club;
        if ( $competition_club ) {
            $tournament_presenter = $this->tournament_presenter;
            $club_id              = (int) ( $competition_club->id ?? 0 );
            if ( ! empty( $competition_club->matches ) && is_array( $competition_club->matches ) ) {
                $presented_matches = [];
                foreach ( $competition_club->matches as $key => $group_matches ) {
                    $presented_matches[ $key ] = $tournament_presenter->present_match_group(
                        $key,
                        $this->assemble_rows( $group_matches ),
                        $tournament_presenter->is_tournament_competition( $result->competition ),
                        [
                            'current_club' => $club_id,
                            'show_header'  => true,
                            'by_date'      => true,
                        ]
                    );
                }
                if ( $competition_club instanceof Club ) {
                    $competition_club->set_matches( $presented_matches );
                } else {
                    $competition_club->matches = $presented_matches;
                }
            }
            if ( ! empty( $competition_club->results ) ) {
                $presented_results = [];
                foreach ( $competition_club->results as $key => $group_matches ) {
                    $presented_results[ $key ] = $tournament_presenter->present_match_group(
                        $key,
                        $this->assemble_rows( $group_matches ),
                        $tournament_presenter->is_tournament_competition( $result->competition ),
                        [
                            'current_club' => $club_id,
                            'show_header'  => true,
                            'by_date'      => true,
                        ]
                    );
                }
                if ( $competition_club instanceof Club ) {
                    $competition_club->set_results( $presented_results );
                } else {
                    $competition_club->results = $presented_results;
                }
            }
        }

        $vars = [
            'competition'      => $result->competition,
            'competition_club' => $competition_club,
            'clubs'            => $result->clubs,
        ];

        $presenter = $this->competition_shortcode_presenter;
        if ( $competition_club ) {
            $club_details         = $presenter->present_competition_club_detail_links( $result->competition, $competition_club );
            $vars['club_url']     = $club_details['club_url'];
            $vars['team_links']   = $club_details['team_links'];
            $vars['player_links'] = $club_details['player_links'];
        } else {
            $vars['club_links'] = $presenter->present_competition_club_links( $result->competition, $result->clubs );
        }

        return new Shortcode_View_Model(
            template: $result->template,
            vars: $vars,
            template_type: 'competition'
        );
    }

    /**
     * Map a players query result onto the shortcode view model.
     *
     * @param Competition_Players_Result $result competition players result.
     *
     * @return Shortcode_View_Model
     */
    public function present_players( Competition_Players_Result $result ): Shortcode_View_Model {
        $comp_presenter   = $this->competition_shortcode_presenter;
        $player_presenter = $this->player_presenter;

        $player_vm         = null;
        $match_group_links = [];
        $player_links      = [];
        $player_link       = null;

        if ( $result->player ) {
            $player_vm         = $player_presenter->present_player( $result->player );
            $match_group_links = $comp_presenter->present_player_match_group_links( $result->raw_matches );
        } else {
            $player_links = $comp_presenter->present_competition_players_links( $result->competition, $result->players );
            $player_link  = $comp_presenter->get_competition_player_base_url( $result->competition );
        }

        return new Shortcode_View_Model(
            template: $result->template,
            vars: [
                'competition'       => $result->competition,
                'player_vm'         => $player_vm,
                'match_group_links' => $match_group_links,
                'player_links'      => $player_links,
                'player_link'       => $player_link,
            ],
            template_type: 'competition'
        );
    }

    /**
     * Map a winners query result onto the shortcode view model.
     *
     * @param Competition_Winners_Result $result competition winners result.
     *
     * @return Shortcode_View_Model
     */
    public function present_winners( Competition_Winners_Result $result ): Shortcode_View_Model {
        $presenter = $this->competition_shortcode_presenter;
        $winners   = $presenter->present_competition_winners( $result->raw_winners );

        return new Shortcode_View_Model(
            template: $result->template,
            vars: [
                'competition' => $result->competition,
                'winners'     => $winners,
            ],
            template_type: 'competition'
        );
    }

    /**
     * Map a competitions list query result onto the shortcode view model.
     *
     * @param Competitions_List_Result $result competition list result.
     *
     * @return Shortcode_View_Model
     */
    public function present_competitions( Competitions_List_Result $result ): Shortcode_View_Model {
        $presenter              = $this->competition_shortcode_presenter;
        $user_competition_items = $presenter->present_competition_list( $result->user_competitions, $result->competition_type );
        $competition_items      = $presenter->present_competition_list( $result->competitions, $result->competition_type );

        return new Shortcode_View_Model(
            template: $result->template,
            vars: [
                'competitions'           => $result->competitions,
                'competition_items'      => $competition_items,
                'type'                   => Query_Label_Presenter::text( (string) $result->type ),
                'competition_type'       => $result->competition_type,
                'user_competitions'      => $result->user_competitions,
                'user_competition_items' => $user_competition_items,
            ]
        );
    }

    /**
     * Map a payment query result onto the shortcode view model.
     *
     * @param Competition_Payment_Result $result competition payment result.
     *
     * @return Shortcode_View_Model
     */
    public function present_payment( Competition_Payment_Result $result ): Shortcode_View_Model {
        $site_url   = defined( 'RACKETMANAGER_SITE' ) ? RACKETMANAGER_SITE : '/';
        $payment_vm = $this->tournament_presenter->present_payment_page(
            tournament: $result->tournament,
            player: $result->player,
            tournament_entry: $result->tournament_entry,
            total_due: $result->total_due,
            invoice_id: $result->invoice_id,
            publishable_key: $result->stripe?->api_publishable_key,
            currency: $result->stripe?->currency ?: null,
            site_url: $site_url,
            is_complete: $result->complete,
        );

        if ( $payment_vm->payment_required || $payment_vm->is_complete ) {
            wp_enqueue_script( 'racketmanager-stripe-js', 'https://js.stripe.com/v3/', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Stripe.js must not be version-pinned.
        }

        return new Shortcode_View_Model(
            $result->template,
            $this->payment_template_vars( $payment_vm ),
            'entry'
        );
    }

    /**
     * Builds the template variables for the payment screens.
     *
     * @param Tournament_Payment_View_Model $payment_vm Payment view model.
     *
     * @return array<string, mixed>
     */
    private function payment_template_vars( Tournament_Payment_View_Model $payment_vm ): array {
        return array( 'vm' => $payment_vm );
    }

    /**
     * Map a competition entry query result onto the shortcode view model.
     *
     * @param Get_Competition_Entry_Query $query competition entry query.
     *
     * @return string|null
     */
    private function get_entry_level( Get_Competition_Entry_Query $query ): ?string {
        if ( ! $query->competition_name || $query->tournament_name || ! $this->competition_service ) {
            return null;
        }

        try {
            $competition = $this->competition_service->get_by_id( $query->competition_name );
        } catch ( Competition_Not_Found_Exception ) {
            return null;
        }

        $type = $competition->get_type();
        if ( '' === $type ) {
            return null;
        }

        $competition_options = $this->option_service?->get_options( $type );
        $entry_level         = is_array( $competition_options ) ? ( $competition_options['entry_level'] ?? null ) : null;

        return is_string( $entry_level ) ? $entry_level : null;
    }

    /**
     * Show competition payment page: [competition-entry-payment template=X]
     *
     * @param array|string $atts query attributes.
     *
     * @return string
     */
    public function show_competition_entry_payment( array|string $atts = [] ): string {
        return $this->show_payment( $atts, false );
    }

    /**
     * Show competition payment complete: [competition-entry-payment-complete]
     *
     * @param array|string $atts query attributes.
     *
     * @return string
     */
    public function show_competition_entry_payment_complete( array|string $atts = [] ): string {
        return $this->show_payment( $atts, true );
    }

    /**
     * Show competition payment page: [competition-entry-payment template=X]
     *
     * @param array|string $atts query attributes.
     * @param bool         $complete whether payment is complete.
     *
     * @return string
     */
    private function show_payment( array|string $atts, bool $complete ): string {
        if ( ! $this->payment_handler || ! $this->view_presenter ) {
            return $this->render_alert( __( 'Tournament not found', 'racketmanager' ) );
        }
        $query_vars      = [
            'competition_type' => $this->query_vars?->get( 'competition_type' ),
            'tournament'       => $this->query_vars?->get( 'tournament' ),
        ];
        $billing_options = $this->option_service?->get_options( 'billing' );
        $query           = Competition_Request_Parser::competition_payment(
            $atts,
            $query_vars,
            wp_get_current_user()->ID ?? 0,
            is_array( $billing_options ) ? $billing_options : [],
            $complete
        );

        $result = $this->payment_handler->handle( $query );
        if ( $result->is_error() ) {
            return $this->view_presenter->render( Shortcode_View_Model::error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->view_presenter->render( $this->present_payment( $result ) );
    }

    /**
     * Show event dropdown: [event-dropdown id=ID template=X]
     *
     * @param array|string $atts query attributes.
     *
     * @return string
     */
    public function show_dropdown( array|string $atts = [] ): string {
        if ( ! $this->dropdown_handler || ! $this->view_presenter ) {
            return $this->render_alert( __( 'Competition not found', 'racketmanager' ) );
        }

        $result = $this->dropdown_handler->handle( Competition_Request_Parser::competition_dropdown( $atts ) );
        if ( $result->is_error() ) {
            return $this->view_presenter->render( Shortcode_View_Model::error( Query_Error_Presenter::message( $result->error_message ?? '' ) ) );
        }

        return $this->view_presenter->render(
            new Shortcode_View_Model(
                template: $result->template,
                vars: [ 'events' => $result->events ],
                template_type: 'competition'
            )
        );
    }

    /**
     * Check if club selection is available for competition entry.
     *
     * @param object    $competition competition.
     * @param false|int $club_id club id.
     *
     * @return object|int|bool|array
     */
    public function club_selection_available( object $competition, false|int $club_id = false ): object|int|bool|array {
        if ( ! $this->club_entry_selection ) {
            return false;
        }

        $type = method_exists( $competition, 'get_type' ) ? $competition->get_type() : ( $competition->type ?? '' );
        if ( $type instanceof BackedEnum ) {
            $type = $type->value;
        }
        $competition_options = $this->option_service?->get_options( (string) $type );
        $entry_level         = is_array( $competition_options ) ? ( $competition_options['entry_level'] ?? null ) : null;

        return $this->club_entry_selection->available_clubs(
            current_user_can( 'manage_racketmanager' ),
            wp_get_current_user()->ID ?? 0,
            $club_id ?: null,
            is_string( $entry_level ) ? $entry_level : null
        );
    }

    /**
     * Extract shortcode query vars.
     *
     * @return array
     */
    private function extract_query_vars(): array {
        return $this->query_vars?->all() ?? [];
    }

    /**
     * Render an alert message.
     *
     * @param string $msg message.
     *
     * @return string
     */
    private function render_alert( string $msg ): string {
        if ( $this->template_renderer ) {
            return $this->template_renderer->render_alert( $msg );
        }

        return $msg;
    }
}
