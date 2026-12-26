<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Application\Admin\Ports\Championship_Finals_Presenter_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Draw_Admin_Controller_Interface;
use Racketmanager\Application\Admin\DTO\Tournament_Draw_Page_View_Model;
use Racketmanager\Application\Tournament\DTO\Draw_Action_Request_DTO;
use Racketmanager\Application\Admin\DTO\Championship\Draw_Action_Response_DTO;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Draw_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Draw_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Throwable;

/**
 * Handles draw-page orchestration and tab selection.
 */
final readonly class Tournament_Draw_Admin_Controller implements Tournament_Draw_Admin_Controller_Interface {

    /**
     * Initialises the championship finals dependencies.
     *
     * @param Tournament_Draw_Query_Interface         $tournament_draw Tournament draw port.
     * @param Tournament_Lookup_Interface             $tournament_lookup Tournament lookup port.
     * @param League_Service_Interface                $league_service Provides league data and operations.
     * @param Draw_Action_Dispatcher_Interface        $draw_action_dispatcher Dispatches draw-related actions.
     * @param Action_Guard_Interface                  $action_guard Validates whether actions are allowed.
     * @param Championship_Finals_Presenter_Interface $finals_presenter Presents championship finals data.
     * @param Http_Request_Interface                  $request Request source used to detect HTTP method.
     *
     * @return void
     */
    public function __construct(
        private Tournament_Draw_Query_Interface $tournament_draw,
        private Tournament_Lookup_Interface $tournament_lookup,
        private League_Service_Interface $league_service,
        private Draw_Action_Dispatcher_Interface $draw_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Championship_Finals_Presenter_Interface $finals_presenter,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Determines whether the current HTTP request uses the POST method.
     *
     * @return bool True when the request method is POST; otherwise false.
     */
    private function is_post_request(): bool {
        return $this->request->is_post();
    }

    /**
     * Builds the tournament draw page response.
     *
     * The method validates edit permissions, may dispatch a draw action from POST data, and returns a redirect URL for post/redirect/get handling when processing a POST request.
     *
     * @param array<string, mixed> $query Query parameters used to resolve the tournament, league, page, view, and active tab.
     * @param array<string, mixed> $post Posted form data used to dispatch draw actions and build redirect state.
     *
     * @return array{view_model: Tournament_Draw_Page_View_Model, redirect_tab: string, message?: string, message_type?: string, redirect?: string} Page response data for rendering and optional redirect/message handling.
     *
     * @throws League_Not_Found_Exception | Throwable If the requested league cannot be found.
     */
    public function draw_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        $tournament_id = isset( $query['tournament'] ) ? (int) $query['tournament'] : null;
        $league_id     = $this->resolve_league_id( $query, $post );

        $tournament = $this->tournament_lookup->get_tournament( $tournament_id );

        $league = $this->league_service->get_league( $league_id );
        if ( ! $league ) {
            throw new League_Not_Found_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }

        $response = $this->dispatch_action( $tournament_id, $league_id, $post );

        $data = $this->tournament_draw->get_draw_data( $tournament, $league, $query, $post, $response->tab_override );

        $finals = $this->finals_presenter->present_finals( $data->finals, $tournament, $league, $data->season );

        $page = isset( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-tournaments';
        $view = isset( $query['view'] ) ? sanitize_text_field( wp_unslash( strval( $query['view'] ) ) ) : 'draw';

        $vm = new Tournament_Draw_Page_View_Model(
            tournament: $tournament,
            league: $league,
            tab: $data->tab,
            season: $data->season,
            matches: $data->matches,
            teams: $data->teams,
            finals: $finals,
            page: $page,
            view: $view,
        );

        $result = array(
            'view_model'   => $vm,
            // For PRG redirects: the tab the user should land on after POST.
            'redirect_tab' => $vm->tab,
        );

        if ( null !== $response->message ) {
            $result['message']      = $response->message;
            $result['message_type'] = Admin_Message_Mapper::to_legacy( $response->message_type );
        }

        if ( $this->is_post_request() ) {
            $result['redirect'] = Tournament_Redirect_Url_Builder::tournament_draw_view(
                $query,
                $post,
                'draw',
                $tournament_id,
                $league_id,
                $result['redirect_tab']
            );
        }

        return $result;
    }

    /**
     * Builds and dispatches a draw action request.
     *
     * Sanitises the submitted season value before creating the request DTO.
     *
     * @param int|null            $tournament_id Tournament identifier, or null when unavailable.
     * @param int|null            $league_id League identifier, or null when unavailable.
     * @param array<string,mixed> $post Submitted action payload.
     *
     * @return Draw_Action_Response_DTO Response returned by the draw action dispatcher.
     *
     * @throws Throwable If the draw action dispatcher fails while handling the request.
     */
    private function dispatch_action( ?int $tournament_id, ?int $league_id, array $post ): Draw_Action_Response_DTO {
        $dto = new Draw_Action_Request_DTO(
            tournament_id: $tournament_id,
            league_id: $league_id,
            season: isset( $post['season'] ) ? sanitize_text_field( wp_unslash( strval( $post['season'] ) ) ) : null,
            post: $post
        );

        return $this->draw_action_dispatcher->handle( $dto );
    }

    /**
     * Resolves the league identifier from request query or post data.
     *
     * Uses the `league` query value when present; otherwise, falls back to the
     * `league_id` post value.
     *
     * @param array $query Query parameters that may contain a `league` value.
     * @param array $post Post data that may contain a `league_id` value.
     *
     * @return int|null The resolved league ID, or null when no league value is provided.
     */
    private function resolve_league_id( array $query, array $post ): ?int {
        $candidates = array(
            $query['league'] ?? null,
            $query['league_id'] ?? null,
            $post['league_id'] ?? null,
        );
        foreach ( $candidates as $candidate ) {
            if ( null !== $candidate ) {
                return (int) $candidate;
            }
        }
        return null;
    }
}
