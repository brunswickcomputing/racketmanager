<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Player_Page_View_Model;
use Racketmanager\Application\Admin\Ports\Player_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use stdClass;
use Throwable;

/**
 * Single player admin page controller.
 */
final readonly class Player_Admin_Controller {
    /**
     * Constructor.
     *
     * @param Player_Reader_Interface            $player_service Player service.
     * @param Club_Query_Service_Interface       $club_service Club service.
     * @param Player_Action_Dispatcher_Interface $player_action_dispatcher Player action dispatcher.
     * @param Action_Guard_Interface             $action_guard Action guard.
     * @param Http_Request_Interface             $request Request.
     */
    public function __construct(
        private Player_Reader_Interface $player_service,
        private Club_Query_Service_Interface $club_service,
        private Player_Action_Dispatcher_Interface $player_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Builds the player page response from request data.
     *
     * When handling a POST request, this method delegates to the post handler, which may dispatch player actions and return an alternate response payload.
     *
     * @param array<string, mixed> $query Query parameters, including optional player and club identifiers.
     * @param array<string, mixed> $post Posted form data, including optional player and club identifiers.
     * @param array<string, mixed> $flash_data Flash data used to restore validation errors and submitted form values.
     *
     * @return array<string, mixed> Player page response data containing the view model, or a delegated POST response.
     *
     * @throws Throwable If authorization, parameter resolution, service lookup, POST handling, or view model creation fails.
     */
    public function player_page( array $query, array $post, array $flash_data = array() ): array {
        $this->action_guard->assert_capability( 'view_leagues' );

        $player_id = $this->resolve_int_param( $query, 'player_id', $post, 'playerId' );
        $club_id   = $this->resolve_int_param( $query, 'club_id', $post, 'club_Id' );

        if ( $this->is_post_request( $post ) ) {
            return $this->handle_post( $query, $post, $player_id, $club_id );
        }

        $errors    = new Error_Bag( $flash_data['errors'] ?? array() );
        $form_data = $flash_data['form_data'] ?? array();
        $club      = $club_id ? $this->club_service->get_club( $club_id ) : null;
        $player    = $this->player_service->get_player( $player_id );

        return array(
            'view_model' => new Player_Page_View_Model(
                player: $this->build_player_display( $player, $player_id, $form_data ),
                player_id: $player_id,
                club: $club,
                club_id: $club_id,
                page_referrer: $this->resolve_page_referrer( $form_data, $club_id ),
                errors: $errors,
                form_valid: empty( $errors->all() ),
            ),
        );
    }

    /**
     * Resolves an integer parameter from query input with a post fallback.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param string               $query_key Query parameter key.
     * @param array<string, mixed> $post Post parameters.
     * @param string               $post_key Post parameter key.
     *
     * @return int|null Resolved integer value, or null when neither parameter exists.
     */
    private function resolve_int_param( array $query, string $query_key, array $post, string $post_key ): ?int {
        if ( isset( $query[ $query_key ] ) ) {
            return intval( $query[ $query_key ] );
        }
        return isset( $post[ $post_key ] ) ? intval( $post[ $post_key ] ) : null;
    }

    /**
     * Determines whether the current request should be treated as a POST request.
     *
     * @param array<string, mixed> $post Posted form data.
     *
     * @return bool True when the request is POST or contains a player update or WTN submission flag.
     */
    private function is_post_request( array $post ): bool {
        return $this->request->is_post()
               || isset( $post['updatePlayer'] )
               || isset( $post['setWTN'] );
    }

    /**
     * Handles a player POST action and returns the legacy admin response data.
     *
     * Dispatches the submitted data through the player action dispatcher, then builds
     * the redirect URL and maps the action result into the legacy message format.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post Submitted POST data.
     * @param int|null             $player_id Player ID used for redirect context.
     * @param int|null             $club_id Club ID used for redirect context.
     *
     * @return array{redirect: string, message: mixed, message_type: mixed, flash_data: mixed} Legacy admin response data.
     *
     * @throws Throwable If dispatching the player action or building the response data fails.
     */
    private function handle_post( array $query, array $post, ?int $player_id, ?int $club_id ): array {
        $result = $this->player_action_dispatcher->handle( $query, $post );

        return array(
            'redirect'     => Admin_Redirect_Url_Builder::players_screen( $query, $this->build_player_redirect_args( $player_id, $club_id ) ),
            'message'      => $result->message,
            'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            'flash_data'   => $result->flash_data,
        );
    }

    /**
     * Builds redirect arguments for the player view.
     *
     * @param int|null $player_id Player ID to include when available.
     * @param int|null $club_id Club ID to include when available.
     *
     * @return array{view: string, player_id?: string, club_id?: string} Redirect arguments.
     */
    private function build_player_redirect_args( ?int $player_id, ?int $club_id ): array {
        $args = array( 'view' => 'player' );
        if ( $player_id ) {
            $args['player_id'] = (string) $player_id;
        }
        if ( $club_id ) {
            $args['club_id'] = (string) $club_id;
        }
        return $args;
    }

    /**
     * Resolves the page referrer URL from submitted form data or the request context.
     *
     * @param array    $form_data Submitted form data.
     * @param int|null $club_id Club ID used to build the default referrer.
     *
     * @return string Resolved referrer URL.
     */
    private function resolve_page_referrer( array $form_data, ?int $club_id ): string {
        $referrer = $form_data['page_referrer'] ?? ( function_exists( 'wp_get_referer' ) ? wp_get_referer() : null );
        return $referrer ?: $this->default_referrer( $club_id );
    }

    /**
     * Builds the default referrer URL for the player list context.
     *
     * Uses the general players screen when the club ID is empty; otherwise, links to the club-specific players view.
     *
     * @param int|null $club_id Club ID used to build a club-specific referrer, or null for the general players screen.
     *
     * @return string Default referrer URL.
     */
    private function default_referrer( ?int $club_id ): string {
        if ( empty( $club_id ) ) {
            return Admin_Redirect_Url_Builder::players_screen( array(), array( 'view' => 'players' ) );
        }
        return Admin_Redirect_Url_Builder::club_screen(
            array(),
            array(
                'view'    => 'players',
                'club_id' => (string) $club_id,
            )
        );
    }

    /**
     * Builds a player display object from existing player data and submitted form data.
     *
     * Returns the original player object when no form data is provided; otherwise, submitted
     * values override matching player properties for display purposes.
     *
     * @param object              $player Player source object.
     * @param int|null            $player_id Player identifier.
     * @param array<string,mixed> $form_data Submitted form data used to override display values.
     *
     * @return object Player display object.
     *
     * @throws Throwable If the player object's get_fullname() method throws while resolving the display name.
     */
    private function build_player_display( object $player, ?int $player_id, array $form_data ): object {
        if ( empty( $form_data ) ) {
            return $player;
        }

        $display                = new stdClass();
        $display->id            = $player_id;
        $display->display_name  = $player->display_name ?? ( method_exists( $player, 'get_fullname' ) ? $player->get_fullname() : ( $player->fullname ?? '' ) );
        $display->firstname     = $form_data['firstname'] ?? $player->firstname;
        $display->surname       = $form_data['surname'] ?? $player->surname;
        $display->gender        = $form_data['gender'] ?? $player->gender;
        $display->btm           = $form_data['btm'] ?? $player->btm;
        $display->contactno     = $form_data['contactno'] ?? $player->contactno;
        $display->email         = $form_data['email'] ?? $player->email;
        $display->year_of_birth = $form_data['year_of_birth'] ?? $player->year_of_birth;
        $display->locked        = ! empty( $form_data['locked'] ) ? 'Locked' : '';
        $display->wtn           = $player->wtn;
        $display->created       = $player->created ?? null;

        return $display;
    }
}
