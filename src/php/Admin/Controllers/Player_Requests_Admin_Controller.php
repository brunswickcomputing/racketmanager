<?php
declare( strict_types=1 );
/**
 * Player Requests Admin Controller
 *
 * Handles the player requests view (view=requests).
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Player_Requests_Page_View_Model;
use Racketmanager\Application\Admin\Ports\Player_Request_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;

/**
 * Player Requests Admin Controller.
 */
final readonly class Player_Requests_Admin_Controller {

    /**
     * Constructor.
     *
     * @param Registration_Service_Interface             $registration_service Registration service.
     * @param Club_Query_Service_Interface               $club_service Club service.
     * @param Player_Request_Action_Dispatcher_Interface $player_request_action_dispatcher Player request action dispatcher.
     * @param Action_Guard_Interface                     $action_guard Action guard.
     * @param Http_Request_Interface                     $request Request.
     */
    public function __construct(
        private Registration_Service_Interface $registration_service,
        private Club_Query_Service_Interface $club_service,
        private Player_Request_Action_Dispatcher_Interface $player_request_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * @param array<string, mixed> $query Query args.
     * @param array<string, mixed> $post Post data.
     * @param array<string, mixed> $flash_data Flash data.
     *
     * @return array{view_model?:Player_Requests_Page_View_Model, redirect?:string, message?:string, message_type?:bool|string, flash_data?:array<string, mixed>}
     */
    public function player_requests_page( array $query, array $post, array $flash_data = array() ): array {
        $this->action_guard->assert_capability( 'view_leagues' );

        $is_post = $this->request->is_post()
            || isset( $post['doPlayerRequest'] );

        if ( $is_post ) {
            $result       = $this->player_request_action_dispatcher->handle( $post );
            $redirect_url = Admin_Redirect_Url_Builder::players_screen( $query, array( 'view' => 'requests' ) );

            return array(
                'redirect'     => $redirect_url,
                'message'      => $result->message,
                'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
                'flash_data'   => $result->flash_data,
            );
        }

        $errors  = new Error_Bag( $flash_data['errors'] ?? array() );
        $club_id = isset( $query['club'] ) && 'all' !== $query['club'] ? intval( $query['club'] ) : null;
        $status  = isset( $query['status'] ) ? sanitize_text_field( wp_unslash( strval( $query['status'] ) ) ) : 'outstanding';

        $clubs           = $this->club_service->get_clubs();
        $player_requests = $this->registration_service->get_registered_players_list( null, $status, $club_id );

        $vm = new Player_Requests_Page_View_Model(
            player_requests: $player_requests,
            clubs: $clubs,
            club_id: $club_id,
            status: $status,
            racketmanager_tab: 'requests',
            errors: $errors,
            tab_title: __( 'Requests', 'racketmanager' ),
        );

        return array(
            'view_model' => $vm,
        );
    }
}
