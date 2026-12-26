<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Tournament_Setup_Page_View_Model;
use Racketmanager\Application\Tournament\DTO\Draw_Action_Request_DTO;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Draw_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Draw_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;

/**
 * Tournament Setup Event Admin Controller.
 */
final readonly class Tournament_Setup_Event_Admin_Controller {

    /**
     * Construct.
     *
     * @param Tournament_Draw_Query_Interface  $tournament_draw Tournament draw.
     * @param Tournament_Lookup_Interface      $tournament_lookup Tournament lookup.
     * @param League_Service_Interface         $league_service League service.
     * @param Draw_Action_Dispatcher_Interface $draw_action_dispatcher Draw action dispatcher.
     * @param Action_Guard_Interface           $action_guard Action guard.
     * @param League_Match_Query_Interface     $league_match_queries League query service.
     * @param Http_Request_Interface           $request Request.
     */
    public function __construct(
        private Tournament_Draw_Query_Interface $tournament_draw,
        private Tournament_Lookup_Interface $tournament_lookup,
        private League_Service_Interface $league_service,
        private Draw_Action_Dispatcher_Interface $draw_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private League_Match_Query_Interface $league_match_queries,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * @param array $query Query parameters.
     * @param array $post  Posted form data.
     * @return array{view_model?:Tournament_Setup_Page_View_Model, redirect?:string, message?:string, message_type?:bool|string}
     *
     * @throws Invalid_Status_Exception When the operation fails.
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    public function setup_event_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        $tournament_id = isset( $query['tournament'] ) ? intval( $query['tournament'] ) : null;
        $league_id     = $this->resolve_league_id( $query, $post );

        if ( $this->is_post_request() ) {
            return $this->handle_post_request( $tournament_id, $league_id, $query, $post );
        }

        return $this->handle_get_request( $tournament_id, $league_id, $query );
    }

    /**
     * Is post request.
     *
     * @return bool
     */
    private function is_post_request(): bool {
        return $this->request->is_post();
    }

    /**
     * @param int|null $tournament_id Tournament id.
     * @param int|null $league_id League id.
     * @param array    $query Query.
     * @param array    $post Post.
     * @return array{redirect:string, message?:string, message_type?:bool|string}
     */
    private function handle_post_request( ?int $tournament_id, ?int $league_id, array $query, array $post ): array {
        // Security: setup template posts with this nonce.
        $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_add_championship-fixtures', 'edit_matches' );

        $dto = new Draw_Action_Request_DTO(
            tournament_id: $tournament_id ?? 0,
            league_id: $league_id ?? 0,
            season: isset( $post['season'] ) ? sanitize_text_field( wp_unslash( strval( $post['season'] ) ) ) : null,
            post: $post
        );

        $response = $this->draw_action_dispatcher->handle( $dto );

        $redirect_url = Tournament_Redirect_Url_Builder::tournament_draw_view(
            $query,
            $post,
            'setup-event',
            $tournament_id,
            $league_id,
            // setup-event uses the same tab pattern as draw for context; default is fine.
            isset( $query['tab'] ) ? sanitize_text_field( wp_unslash( strval( $query['tab'] ) ) ) : 'finalResults'
        );

        $result = array(
            'redirect' => $redirect_url,
        );

        if ( null !== $response->message ) {
            $result['message']      = $response->message;
            $result['message_type'] = Admin_Message_Mapper::to_legacy( $response->message_type );
        }

        return $result;
    }

    /**
     * @param int|null $tournament_id Tournament id.
     * @param int|null $league_id League id.
     * @param array    $query Query.
     * @return array{view_model:Tournament_Setup_Page_View_Model}
     *
     * @throws Invalid_Status_Exception When the operation fails.
     */
    private function handle_get_request( ?int $tournament_id, ?int $league_id, array $query ): array {
        $tournament = $this->tournament_lookup->get_tournament( $tournament_id );
        $season     = isset( $query['season'] ) ? sanitize_text_field( wp_unslash( strval( $query['season'] ) ) ) : $tournament->get_season();

        $league = $this->league_service->get_league( $league_id );
        if ( ! $league ) {
            throw new Invalid_Status_Exception( __( 'League not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $match_count = $this->league_match_queries->get_matches(
            $league,
            array(
                'count' => true,
                'final' => 'all',
            )
        );

        $event_dtls       = $league->event->get_season_by_name( (string) $season );
        $competition_dtls = $league->event->competition->get_season_by_name( (string) $season );
        $match_dates      = empty( $event_dtls['match_dates'] )
            ? ( $competition_dtls['match_dates'] ?? array() )
            : $event_dtls['match_dates'];

        if ( empty( $match_dates ) ) {
            $match_dates = $this->tournament_draw->calculate_default_match_dates( $tournament, $league->event->competition );
        }

        $vm = new Tournament_Setup_Page_View_Model(
            tournament: $tournament,
            season: strval( $season ),
            match_dates: is_array( $match_dates ) ? $match_dates : array(),
            match_count: is_numeric( $match_count ) ? intval( $match_count ) : null,
            league: $league,
            errors: new Error_Bag()
        );

        return array(
            'view_model' => $vm,
        );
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
        if ( isset( $post['league_id'] ) ) {
            $league_id = isset( $query['league'] ) ? intval( $query['league'] ) : ( intval( $post['league_id'] ) );
        } else {
            $league_id = isset( $query['league'] ) ? intval( $query['league'] ) : ( null );
        }
        return $league_id;
    }
}
