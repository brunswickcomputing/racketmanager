<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Shortcodes;

use Racketmanager\Application\Tournament\DTOs\Latest_Tournament_Result;
use Racketmanager\Application\Tournament\DTOs\Order_Of_Play_Result;
use Racketmanager\Application\Tournament\DTOs\Tournament_Draws_Result;
use Racketmanager\Application\Tournament\DTOs\Tournament_Events_Result;
use Racketmanager\Application\Tournament\DTOs\Tournament_Match_Result;
use Racketmanager\Application\Tournament\DTOs\Tournament_Matches_Result;
use Racketmanager\Application\Tournament\DTOs\Tournament_Overview_Result;
use Racketmanager\Application\Tournament\DTOs\Tournament_Players_Result;
use Racketmanager\Application\Tournament\DTOs\Tournament_Result;
use Racketmanager\Application\Tournament\DTOs\Tournament_Winners_Result;
use Racketmanager\Application\Tournament\DTOs\Tournament_Withdrawal_Result;
use Racketmanager\Application\Tournament\Queries\Get_Latest_Tournament_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Latest_Tournament_Query;
use Racketmanager\Application\Tournament\Queries\Get_Order_Of_Play_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Order_Of_Play_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Draws_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Draws_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Events_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Events_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Match_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Match_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Matches_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Matches_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Overview_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Overview_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Players_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Players_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Winners_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Winners_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Withdrawal_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Withdrawal_Query;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Presentation\Presenters\Order_Of_Play_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\RacketManager;
use Racketmanager\Services\Competition_Service;
use function __;
use function esc_url;
use function get_permalink;
use function is_array;
use function is_object;
use function is_string;
use function wp_get_referer;

/**
 * Driving adapter for Tournament shortcodes.
 */
readonly class Tournament_Shortcode_Adapter implements Shortcode_Adapter_Interface {
    private ?Shortcode_View_Presenter $view_presenter;
    private ?Order_Of_Play_Presenter $order_of_play_presenter;
    private ?Shortcode_Template_Renderer $template_renderer;

    /**
     * Initialises the shortcode controller with presenters, handlers, services, and optional rendering dependencies.
     *
     * @param Tournament_Presenter                   $tournament_presenter Presenter used to format tournament data.
     * @param Player_Presenter                       $player_presenter Presenter used to format player data.
     * @param RacketManager|null                     $racketmanager Optional racket manager dependency.
     * @param Shortcode_View_Presenter|null          $view_presenter Optional view presenter instance.
     * @param Get_Tournament_Handler|null            $tournament_handler Optional handler for retrieving tournament data.
     * @param Get_Tournament_Overview_Handler|null   $overview_handler Optional handler for retrieving tournament overview data.
     * @param Get_Tournament_Events_Handler|null     $events_handler Optional handler for retrieving tournament events.
     * @param Get_Tournament_Draws_Handler|null      $draws_handler Optional handler for retrieving tournament draws.
     * @param Get_Tournament_Players_Handler|null    $players_handler Optional handler for retrieving tournament players.
     * @param Get_Tournament_Winners_Handler|null    $winners_handler Optional handler for retrieving tournament winners.
     * @param Get_Tournament_Matches_Handler|null    $matches_handler Optional handler for retrieving tournament matches.
     * @param Get_Tournament_Match_Handler|null      $match_handler Optional handler for retrieving a single tournament match.
     * @param Get_Order_Of_Play_Handler|null         $order_of_play_handler Optional handler for retrieving order of play data.
     * @param Get_Latest_Tournament_Handler|null     $latest_tournament_handler Optional handler for retrieving the latest tournament.
     * @param Get_Tournament_Withdrawal_Handler|null $withdrawal_handler Optional handler for retrieving tournament withdrawal data.
     * @param Shortcode_Template_Renderer|null       $template_renderer Optional template renderer used to create a view presenter when one is not provided.
     * @param Competition_Service|null               $competition_service Optional competition service dependency.
     * @param Order_Of_Play_Presenter|null           $order_of_play_presenter Optional presenter for order of play data.
     * @param Query_Vars_Interface|null              $query_vars Optional query variables provider.
     *
     * @return void
     */
    public function __construct(
        private Tournament_Presenter $tournament_presenter,
        private Player_Presenter $player_presenter,
        private ?RacketManager $racketmanager = null,
        ?Shortcode_View_Presenter $view_presenter = null,
        private ?Get_Tournament_Handler $tournament_handler = null,
        private ?Get_Tournament_Overview_Handler $overview_handler = null,
        private ?Get_Tournament_Events_Handler $events_handler = null,
        private ?Get_Tournament_Draws_Handler $draws_handler = null,
        private ?Get_Tournament_Players_Handler $players_handler = null,
        private ?Get_Tournament_Winners_Handler $winners_handler = null,
        private ?Get_Tournament_Matches_Handler $matches_handler = null,
        private ?Get_Tournament_Match_Handler $match_handler = null,
        private ?Get_Order_Of_Play_Handler $order_of_play_handler = null,
        private ?Get_Latest_Tournament_Handler $latest_tournament_handler = null,
        private ?Get_Tournament_Withdrawal_Handler $withdrawal_handler = null,
        ?Shortcode_Template_Renderer $template_renderer = null,
        private ?Competition_Service $competition_service = null,
        ?Order_Of_Play_Presenter $order_of_play_presenter = null,
        private ?Query_Vars_Interface $query_vars = null
    ) {
        $this->template_renderer       = $template_renderer;
        $this->view_presenter          = $view_presenter ?? ( $template_renderer ? new Shortcode_View_Presenter( $template_renderer ) : null );
        $this->order_of_play_presenter = $order_of_play_presenter;
    }

    /**
     * Renders tournament output based on the provided attributes, query variables, and request parameters.
     *
     * @param array|string $atts Tournament attributes used to build the query.
     *
     * @return string Rendered tournament markup, or an empty string when no result or presenter is available.
     */
    public function show_tournament( array|string $atts = [] ): string {
        $query = Get_Tournament_Query::from_atts(
            $this->normalize_atts( $atts ),
            $this->extract_query_vars(),
            $this->extract_get_params()
        );

        $result = $this->tournament_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_tournament( $result ) ) : '';
    }

    /**
     * Creates the shortcode view model for a tournament result.
     *
     * @param Tournament_Result $result Tournament result containing error, redirect, template, and tournament display data.
     *
     * @return Shortcode_View_Model View model for an error message, redirect script, or tournament template.
     */
    public function present_tournament( Tournament_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Tournament not found', 'racketmanager' ) );
        }

        if ( $result->is_redirect() ) {
            return Shortcode_View_Model::for_html( '<script>location.href = "' . esc_url( $result->redirect_url ) . '"</script>' );
        }

        $tournament_details  = $result->tournament_details;
        $tournament          = $result->tournament ?? ( $tournament_details?->tournament );
        $tournament_seo_name = $tournament ? Seo_Slug::encode( (string) $tournament->name ) : '';
        $post_id             = $result->post_id;
        $filename            = ( '' !== $result->template ) ? 'tournament-' . $result->template : 'tournament';

        $vars = [
            'tournament_details'  => $tournament_details,
            'tournaments'         => $result->seasons,
            'tab'                 => $result->tab,
            'menu_options'        => $result->menu_options,
            'post_id'             => $post_id,
            'form_action'         => $post_id ? (string) get_permalink( (int) $post_id ) : '',
            'tournament_seo_name' => $tournament_seo_name,
            'season'              => $tournament?->season,
            'entry_option'        => true,
            'tournament_header'   => $tournament ? $this->tournament_presenter->present_header( $tournament, true ) : null,
        ];

        return Shortcode_View_Model::for_template(
            $filename,
            $vars,
            false
        );
    }

    /**
     * Renders the tournament overview using the supplied attributes, query variables, and request parameters.
     *
     * @param array|string $atts Tournament overview attributes used to create the query.
     *
     * @return string Rendered tournament overview markup, or an empty string when no result or presenter is available.
     */
    public function show_tournament_overview( array|string $atts = [] ): string {
        $query = Get_Tournament_Overview_Query::from_atts(
            $this->normalize_atts( $atts ),
            $this->extract_query_vars(),
            $this->extract_get_params()
        );

        $result = $this->overview_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_overview( $result ) ) : '';
    }

    /**
     * Builds the shortcode view model for a tournament overview result.
     *
     * @param Tournament_Overview_Result $result Tournament overview result containing the tournament, template, or error state.
     *
     * @return Shortcode_View_Model View model for the overview template, or an error view model when the result contains an error.
     */
    public function present_overview( Tournament_Overview_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Tournament not found', 'racketmanager' ) );
        }

        $tournament = $result->tournament;
        $dates_vm   = $tournament ? $this->tournament_presenter->present_dates( $tournament ) : null;
        $filename   = ( '' !== $result->template ) ? 'overview-' . $result->template : 'overview';

        return Shortcode_View_Model::for_template(
            $filename,
            [
                'tournament'       => $tournament,
                'tournament_dates' => $dates_vm,
            ],
            'tournament'
        );
    }

    /**
     * Renders tournament events output using the provided attributes, query variables, and request parameters.
     *
     * @param array|string $atts Tournament event attributes used to build the query.
     *
     * @return string Rendered tournament events markup, or an empty string when no result or presenter is available.
     */
    public function show_tournament_events( array|string $atts = [] ): string {
        $query = Get_Tournament_Events_Query::from_atts(
            $this->normalize_atts( $atts ),
            $this->extract_query_vars(),
            $this->extract_get_params()
        );

        $result = $this->events_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_events( $result ) ) : '';
    }

    /**
     * Builds a shortcode view model for tournament events or a single tournament event.
     *
     * @param Tournament_Events_Result $result Tournament events result containing the tournament, event data, or error state.
     *
     * @return Shortcode_View_Model View model for the event template, events template, or an error response.
     */
    public function present_events( Tournament_Events_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Tournament not found', 'racketmanager' ) );
        }

        $tournament      = $result->tournament;
        $tournament_link = $tournament ? $this->tournament_presenter->get_link( $tournament ) : '';

        if ( $result->event ) {
            $event = $result->event;
            if ( is_object( $tournament ) ) {
                $resolved = $this->resolve_tournament_event( $tournament, $event );
                if ( null === $resolved ) {
                    return Shortcode_View_Model::for_error( __( 'Event not found for tournament', 'racketmanager' ) );
                }
            }

            return Shortcode_View_Model::for_template(
                'event',
                [
                    'tournament'      => $tournament,
                    'event'           => $event,
                    'tournament_link' => $tournament_link,
                    'draw_link'       => $this->tournament_presenter->get_draw_link( $tournament, $event ),
                    'player_links'    => $this->tournament_presenter->present_event_player_links( $tournament, $event ),
                    'tab'             => 'events',
                ],
                'tournament'
            );
        }

        $events = $result->events;
        if ( is_object( $tournament ) && is_array( $events ) ) {
            $events = $this->filter_allowed_events( $tournament, $events );
        }

        return Shortcode_View_Model::for_template(
            'events',
            [
                'tournament'      => $tournament,
                'events'          => $this->tournament_presenter->present_event_list_rows(
                    $tournament,
                    $events
                ),
                'tournament_link' => $tournament_link,
                'tab'             => 'events',
            ],
            'tournament'
        );
    }

    /**
     * Renders tournament draws output using the provided attributes, query variables, and request parameters.
     *
     * @param array|string $atts Draw attributes used to build the query.
     *
     * @return string Rendered draws markup, or an empty string when no result or presenter is available.
     */
    public function show_draws( array|string $atts = [] ): string {
        $query = Get_Tournament_Draws_Query::from_atts(
            $this->normalize_atts( $atts ),
            $this->extract_query_vars(),
            $this->extract_get_params()
        );

        $result = $this->draws_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_draws( $result ) ) : '';
    }

    /**
     * Builds the shortcode view model for tournament draws or a selected draw.
     *
     * @param Tournament_Draws_Result $result Tournament draws result containing the tournament, draw data, and any error state.
     *
     * @return Shortcode_View_Model View model for an error message, a single draw template, or the draws list template.
     */
    public function present_draws( Tournament_Draws_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Tournament not found', 'racketmanager' ) );
        }

        $tournament = $result->tournament;

        if ( $result->draw ) {
            $draw = $result->draw;
            if ( is_object( $tournament ) ) {
                $resolved = $this->resolve_tournament_event( $tournament, $draw );
                if ( null === $resolved ) {
                    return Shortcode_View_Model::for_error( __( 'Event not found for tournament', 'racketmanager' ) );
                }
            }

            $raw_fixtures = method_exists( $draw, 'get_meta' ) ? $draw->get_meta( 'fixtures' ) : ( $draw->fixtures ?? [] );
            if ( is_array( $raw_fixtures ) && method_exists( $draw, 'set_meta' ) ) {
                $draw->set_meta( 'fixtures', $this->tournament_presenter->present_match_cards( $raw_fixtures, $tournament ) );
            }

            $draw = $this->tournament_presenter->present_tournament_draw( $draw, $tournament );

            return Shortcode_View_Model::for_template(
                'draw',
                [
                    'tournament'      => $tournament,
                    'draw'            => $draw,
                    'tournament_link' => $this->tournament_presenter->get_link( $tournament ),
                    'tab'             => 'draws',
                ],
                'tournament'
            );
        }

        $draws = $result->draws;
        if ( is_object( $tournament ) && is_array( $draws ) ) {
            $draws = $this->filter_allowed_events( $tournament, $draws );
        }

        return Shortcode_View_Model::for_template(
            'draws',
            [
                'tournament'      => $tournament,
                'draws'           => $this->tournament_presenter->present_draw_list_rows(
                    $tournament,
                    $draws
                ),
                'tournament_link' => $this->tournament_presenter->get_link( $tournament ),
                'tab'             => 'draws',
            ],
            'tournament'
        );
    }

    /**
     * Resolves and validates a tournament event from an event object, ID, or slug.
     *
     * @param object            $tournament Tournament used to validate whether the resolved event is allowed.
     * @param int|string|object $event_identifier Event object, ID, or slug to resolve.
     *
     * @return object|null Resolved event object when found and allowed, or null when it cannot be resolved or is not permitted.
     */
    public function resolve_tournament_event( object $tournament, int|string|object $event_identifier ): ?object {
        if ( $event_identifier instanceof Event ) {
            if ( ! $tournament->is_event_allowed( $event_identifier ) ) {
                return null;
            }
            return $event_identifier;
        }

        $competition = method_exists( $tournament, 'get_competition_object' ) ? $tournament->get_competition_object() : null;
        if ( ! $competition instanceof Competition ) {
            return null;
        }

        if ( ! $this->competition_service ) {
            // Fail closed: raw IDs/slugs cannot be resolved without the application service.
            return null;
        }

        $season    = $tournament->season ?? null;
        $event_obj = $this->competition_service->resolve_competition_event( $competition, $event_identifier, $season );
        if ( ! $event_obj ) {
            return null;
        }

        if ( ! $tournament->is_event_allowed( $event_obj ) ) {
            return null;
        }

        return $event_obj;
    }

    /**
     * Filters event items to include only those allowed for the tournament.
     *
     * @param object $tournament Tournament object used to determine allowed events.
     * @param array  $items Event items to filter.
     *
     * @return array Filtered event items keyed by their original array keys.
     */
    private function filter_allowed_events( object $tournament, array $items ): array {
        $competition = method_exists( $tournament, 'get_competition_object' ) ? $tournament->get_competition_object() : null;
        $candidates  = $competition instanceof Competition && $this->competition_service
            ? $this->competition_service->get_competition_events( $competition )
            : [];

        return array_filter(
            $items,
            function ( $item ) use ( $candidates, $tournament ) {
                return $tournament->is_event_allowed( $item, false, $candidates );
            }
        );
    }

    /**
     * Renders tournament players output using the provided attributes, query variables, and request parameters.
     *
     * @param array|string $atts Tournament player attributes used to build the query.
     *
     * @return string Rendered tournament players markup, or an empty string when no result or presenter is available.
     */
    public function show_tournament_players( array|string $atts = [] ): string {
        $query = Get_Tournament_Players_Query::from_atts(
            $this->normalize_atts( $atts ),
            $this->extract_query_vars(),
            $this->extract_get_params()
        );

        $result = $this->players_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_players( $result ) ) : '';
    }

    /**
     * Builds the shortcode view model for tournament players or a single tournament player.
     *
     * @param Tournament_Players_Result $result Tournament players result containing the tournament, player data, or error state.
     *
     * @return Shortcode_View_Model View model for the players template, player template, or error output.
     */
    public function present_players( Tournament_Players_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Tournament not found', 'racketmanager' ) );
        }

        $tournament = $result->tournament;

        if ( $result->player ) {
            $tournament_player = $result->player;
            if ( ! empty( $tournament_player->matches ) ) {
                $match_cards = $this->tournament_presenter->present_match_cards(
                    $tournament_player->matches,
                    $tournament,
                    $tournament_player
                );
                $tournament_player->set_matches( $match_cards );
            }

            $player_vm = $this->player_presenter->present_player( $tournament_player );

            return Shortcode_View_Model::for_template(
                'player',
                [
                    'tournament'        => $tournament,
                    'tournament_player' => $tournament_player,
                    'player_vm'         => $player_vm,
                    'player_entry_rows' => $this->tournament_presenter->present_player_entry_rows(
                        $tournament,
                        is_array( $tournament_player->teams ?? null ) ? $tournament_player->teams : []
                    ),
                    'tournament_link'   => $this->tournament_presenter->get_link( $tournament ),
                    'tab'               => 'players',
                ],
                'tournament'
            );
        }

        $tournament_players = $result->players;
        $tournament_link    = $tournament ? $this->tournament_presenter->get_link( $tournament ) : '';

        return Shortcode_View_Model::for_template(
            'players',
            [
                'tournament'         => $tournament,
                'tournament_players' => $tournament_players,
                'tournament_link'    => $tournament_link,
                'player_link'        => $tournament_link . 'player/',
                'player_links'       => $this->tournament_presenter->present_player_list_links( $tournament, $tournament_players ),
                'tab'                => 'players',
            ],
            'tournament'
        );
    }

    /**
     * Renders tournament winners output using the provided attributes, query variables, and request parameters.
     *
     * @param array|string $atts Tournament winners attributes used to build the query.
     *
     * @return string Rendered tournament winners markup, or an empty string when no result or presenter is available.
     */
    public function show_tournament_winners( array|string $atts = [] ): string {
        $query = Get_Tournament_Winners_Query::from_atts(
            $this->normalize_atts( $atts ),
            $this->extract_query_vars(),
            $this->extract_get_params()
        );

        $result = $this->winners_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_winners( $result ) ) : '';
    }

    /**
     * Builds the shortcode view model for displaying tournament winners.
     *
     * @param Tournament_Winners_Result $result Tournament winners result containing the tournament, winners, template, or error state.
     *
     * @return Shortcode_View_Model View model for the winners template, or an error view model when the result contains an error.
     */
    public function present_winners( Tournament_Winners_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Tournament not found', 'racketmanager' ) );
        }

        $tournament = $result->tournament;
        $winners    = $this->tournament_presenter->present_tournament_winners( $result->winners, $tournament );
        $filename   = ( '' !== $result->template ) ? 'winners-' . $result->template : 'winners';

        return Shortcode_View_Model::for_template(
            $filename,
            [
                'tournament' => $tournament,
                'winners'    => $winners,
            ],
            'tournament'
        );
    }

    /**
     * Renders tournament matches based on the supplied attributes, query variables, and request parameters.
     *
     * @param array|string $atts Tournament match attributes used to build the query.
     *
     * @return string Rendered tournament matches markup, or an empty string when no result or presenter is available.
     */
    public function show_tournament_matches( array|string $atts = [] ): string {
        $query = Get_Tournament_Matches_Query::from_atts(
            $this->normalize_atts( $atts ),
            $this->extract_query_vars(),
            $this->extract_get_params()
        );

        $result = $this->matches_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_matches( $result ) ) : '';
    }

    /**
     * Builds a shortcode view model for displaying tournament matches or an error state.
     *
     * @param Tournament_Matches_Result $result Tournament matches result containing tournament data, fixture dates, fixtures, template selection, or error details.
     *
     * @return Shortcode_View_Model View model for the matches template, or an error view model when the result contains an error.
     */
    public function present_matches( Tournament_Matches_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Tournament not found', 'racketmanager' ) );
        }

        $tournament          = $result->tournament;
        $fixture_dates       = $result->fixture_dates;
        $fixture_date        = $result->fixture_date;
        $tournament_fixtures = $result->tournament_fixtures;
        $filename            = ( '' !== $result->template ) ? 'matches-' . $result->template : 'matches';

        $matches_vm = $this->tournament_presenter->present_matches(
            $tournament,
            $fixture_dates,
            $fixture_date,
            $tournament_fixtures
        );

        return Shortcode_View_Model::for_template(
            $filename,
            [
                'tab'                => 'matches',
                'vm'                 => $matches_vm,
                // Existing theme overrides and the match.php child still consume the tournament variables.
                'tournament'         => $tournament,
                'match_dates'        => $fixture_dates,
                'tournament_matches' => $tournament_fixtures,
                'current_match_date' => $fixture_date,
            ],
            'tournament'
        );
    }

    /**
     * Renders tournament match output using the provided attributes, query context, request parameters, and referrer.
     *
     * @param array|string $atts Match attributes used to build the tournament match query.
     *
     * @return string Rendered tournament match markup, or an empty string when no result or presenter is available.
     */
    public function show_tournament_match( array|string $atts = [] ): string {
        $query = Get_Tournament_Match_Query::from_atts(
            $this->normalize_atts( $atts ),
            $this->extract_query_vars(),
            $this->extract_get_params(),
            $this->extract_referrer()
        );

        $result = $this->match_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_match( $result ) ) : '';
    }

    /**
     * Creates the shortcode view model for a tournament match result.
     *
     * @param Tournament_Match_Result $result Tournament match result containing fixture data, permissions, referrer, or error details.
     *
     * @return Shortcode_View_Model View model for an error message or the tournament match template.
     */
    public function present_match( Tournament_Match_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Fixture not found', 'racketmanager' ) );
        }

        $vars = $this->tournament_presenter->present_tournament_match_data(
            $result->tournament,
            $result->fixture,
            $result->is_update_allowed,
            $result->referrer
        );

        return Shortcode_View_Model::for_template(
            'match-tournament',
            $vars,
            false
        );
    }

    /**
     * Renders order of play output based on the provided attributes, query variables, and request parameters.
     *
     * @param array|string $atts Order of play attributes used to build the query.
     *
     * @return string Rendered order of play markup, or an empty string when no result or presenter is available.
     */
    public function show_order_of_play( array|string $atts = [] ): string {
        $query = Get_Order_Of_Play_Query::from_atts(
            $this->normalize_atts( $atts ),
            $this->extract_query_vars(),
            $this->extract_get_params()
        );

        $result = $this->order_of_play_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_order_of_play( $result ) ) : '';
    }

    /**
     * Builds a shortcode view model for the order of play result.
     *
     * @param Order_Of_Play_Result $result Result containing finals order data, template selection, or error information.
     *
     * @return Shortcode_View_Model View model for the order of play template, or an error view model when the result or presenter is invalid.
     */
    public function present_order_of_play( Order_Of_Play_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Competition not found', 'racketmanager' ) );
        }

        $presenter = $this->order_of_play_presenter ?? $this->resolve_service( 'order_of_play_presenter' );
        if ( ! $presenter instanceof Order_Of_Play_Presenter ) {
            return Shortcode_View_Model::for_error( __( 'Competition not found', 'racketmanager' ) );
        }

        $order_of_play = $presenter->present( $result->finals_order );
        $filename      = ( '' !== $result->template ) ? 'orderofplay-' . $result->template : 'orderofplay';

        return Shortcode_View_Model::for_template(
            $filename,
            [
                'order_of_play' => $order_of_play,
            ],
            false
        );
    }

    /**
     * Displays the latest tournament output generated from the provided attributes.
     *
     * @param array|string $atts Tournament display attributes or shortcode attribute string.
     *
     * @return string Rendered latest tournament markup, or an empty string when unavailable.
     */
    public function show_latest_tournament( array|string $atts = [] ): string {
        $query = Get_Latest_Tournament_Query::from_atts(
            $this->normalize_atts( $atts ),
            $this->extract_query_vars(),
            $this->extract_get_params()
        );

        $result = $this->latest_tournament_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_latest_tournament( $result ) ) : '';
    }

    /**
     * Builds a shortcode view model for the latest tournament result.
     *
     * @param Latest_Tournament_Result $result Latest tournament lookup result.
     *
     * @return Shortcode_View_Model View model containing either an error message or redirect script.
     */
    public function present_latest_tournament( Latest_Tournament_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Tournament not found', 'racketmanager' ) );
        }

        $script = '<script>location.href = "' . esc_url( $result->redirect_url ) . '"</script>';

        return Shortcode_View_Model::for_html( $script );
    }

    /**
     * Renders the tournament withdrawal modal for the supplied attributes.
     *
     * @param array|string $atts Shortcode or render attributes used to build the withdrawal query.
     *
     * @return string Rendered withdrawal modal markup, or an empty string when unavailable.
     */
    public function show_tournament_withdrawal_modal( array|string $atts = [] ): string {
        $query = Get_Tournament_Withdrawal_Query::from_atts(
            $this->normalize_atts( $atts )
        );

        $result = $this->withdrawal_handler?->handle( $query );
        if ( ! $result ) {
            return '';
        }

        return $this->view_presenter ? $this->view_presenter->render( $this->present_withdrawal( $result ) ) : '';
    }

    /**
     * Builds the shortcode view model for a tournament withdrawal result.
     *
     * @param Tournament_Withdrawal_Result $result Withdrawal result data to present.
     *
     * @return Shortcode_View_Model View model for either an error response or the withdrawal modal template.
     */
    public function present_withdrawal( Tournament_Withdrawal_Result $result ): Shortcode_View_Model {
        if ( $result->is_error() ) {
            return Shortcode_View_Model::for_error( $result->error_message ?? __( 'Tournament id not found', 'racketmanager' ), $result->error_type );
        }

        return Shortcode_View_Model::for_template(
            'withdrawal-modal',
            [
                'tournament_id'  => $result->tournament_id,
                'player_id'      => $result->player_id,
                'modal'          => $result->modal,
                'msg'            => $result->msg,
                'events_entered' => $result->events_entered,
            ],
            'tournament'
        );
    }

    /**
     * Renders the tournament withdrawal modal using the provided attributes.
     *
     * @param array|string $atts Tournament withdrawal attributes used to render the modal.
     *
     * @return string Rendered tournament withdrawal modal markup.
     */
    public function show_tournament_withdrawal( array|string $atts = [] ): string {
        return $this->show_tournament_withdrawal_modal( $atts );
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
     * Retrieves query parameters from the current GET request.
     *
     * @return array GET request parameters, or an empty array when none are available.
     */
    private function extract_get_params(): array {
        return $_GET ?? []; // phpcs:ignore WordPress.Security.NonceVerification.Recommended.
    }

    /**
     * Extracts the current request referrer when available.
     *
     * @return string|null Non-empty referrer URL, or null when unavailable.
     */
    private function extract_referrer(): ?string {
        $referrer = wp_get_referer();

        return is_string( $referrer ) && '' !== $referrer ? $referrer : null;
    }

    /**
     * Normalises shortcode attributes to an array.
     *
     * @param array|string $atts Attributes to normalise.
     *
     * @return array Attribute array, or an empty array when the provided value is not an array.
     */
    private function normalize_atts( array|string $atts ): array {
        return is_array( $atts ) ? $atts : [];
    }

    /**
     * Resolves a service from the application container by its identifier.
     *
     * @param string $id Service identifier to retrieve from the container.
     *
     * @return mixed Resolved service, or null when the container is unavailable.
     */
    private function resolve_service( string $id ): mixed {
        return $this->racketmanager?->container->get( $id );
    }
}
