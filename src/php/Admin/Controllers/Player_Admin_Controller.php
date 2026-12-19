<?php
declare( strict_types=1 );
/**
 * Player Admin Controller
 *
 * Handles the player view (view=player).
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Player_Page_View_Model;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Player_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use stdClass;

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
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post Posted form data.
     * @param array<string, mixed> $flash_data Flash data.
     *
     * @return array{view_model?:Player_Page_View_Model, redirect?:string, message?:string, message_type?:bool|string, flash_data?:array<string, mixed>}
     *
     * @throws Player_Not_Found_Exception When the player is missing.
     */
    public function player_page( array $query, array $post, array $flash_data = array() ): array {
        $this->action_guard->assert_capability( 'view_leagues' );

        $player_id = isset( $query['player_id'] ) ? intval( $query['player_id'] ) : ( isset( $post['playerId'] ) ? intval( $post['playerId'] ) : null );
        $club_id   = isset( $query['club_id'] ) ? intval( $query['club_id'] ) : ( isset( $post['club_Id'] ) ? intval( $post['club_Id'] ) : null );

        $is_post = $this->request->is_post()
            || isset( $post['updatePlayer'] )
            || isset( $post['setWTN'] );

        if ( $is_post ) {
            $result = $this->player_action_dispatcher->handle( $query, $post );

            $redirect_args = array(
                'view' => 'player',
            );
            if ( $player_id ) {
                $redirect_args['player_id'] = (string) $player_id;
            }
            if ( $club_id ) {
                $redirect_args['club_id'] = (string) $club_id;
            }

            $redirect_url = Admin_Redirect_Url_Builder::players_screen( $query, $redirect_args );

            return array(
                'redirect'     => $redirect_url,
                'message'      => $result->message,
                'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
                'flash_data'   => $result->flash_data,
            );
        }

        $errors = new Error_Bag( $flash_data['errors'] ?? array() );

        $club = null;
        if ( $club_id ) {
            $club = $this->club_service->get_club( $club_id );
        }

        $page_referrer = $flash_data['form_data']['page_referrer'] ?? ( function_exists( 'wp_get_referer' ) ? wp_get_referer() : null );
        if ( ! $page_referrer ) {
            $page_referrer = empty( $club_id )
                ? Admin_Redirect_Url_Builder::players_screen( array(), array( 'view' => 'players' ) )
                : Admin_Redirect_Url_Builder::club_screen(
                    array(),
                    array(
                        'view'    => 'players',
                        'club_id' => (string) $club_id,
                    )
                );
        }

        $player = $this->player_service->get_player( $player_id );

        $form_data      = $flash_data['form_data'] ?? array();
        $player_display = $player;
        if ( ! empty( $form_data ) ) {
            $player_display                = new stdClass();
            $player_display->id            = $player_id;
            $player_display->display_name  = $player->display_name ?? ( method_exists( $player, 'get_fullname' ) ? $player->get_fullname() : ( $player->fullname ?? '' ) );
            $player_display->firstname     = $form_data['firstname'] ?? $player->firstname;
            $player_display->surname       = $form_data['surname'] ?? $player->surname;
            $player_display->gender        = $form_data['gender'] ?? $player->gender;
            $player_display->btm           = $form_data['btm'] ?? $player->btm;
            $player_display->contactno     = $form_data['contactno'] ?? $player->contactno;
            $player_display->email         = $form_data['email'] ?? $player->email;
            $player_display->year_of_birth = $form_data['year_of_birth'] ?? $player->year_of_birth;
            $player_display->locked        = array_key_exists( 'locked', $form_data ) ? ( ! empty( $form_data['locked'] ) ? 'Locked' : '' ) : '';
            $player_display->wtn           = $player->wtn;
            $player_display->created       = $player->created ?? null;
        }

        $vm = new Player_Page_View_Model(
            player: $player_display,
            player_id: $player_id,
            club: $club,
            club_id: $club_id,
            page_referrer: $page_referrer,
            errors: $errors,
            form_valid: empty( $errors->all() ),
        );

        return array(
            'view_model' => $vm,
        );
    }
}
