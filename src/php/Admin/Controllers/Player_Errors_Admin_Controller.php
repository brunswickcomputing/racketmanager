<?php
declare( strict_types=1 );
/**
 * Player Errors Admin Controller
 *
 * Handles the player errors view (view=errors).
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Player_Errors_Page_View_Model;
use Racketmanager\Application\Admin\Ports\Player_Error_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Player\Ports\Player_Error_Reader_Interface;

/**
 * Player errors admin page controller.
 */
final readonly class Player_Errors_Admin_Controller {
    /**
     * Constructor.
     *
     * @param Player_Error_Reader_Interface            $player_service Player service.
     * @param Player_Error_Action_Dispatcher_Interface $player_error_action_dispatcher Player error action dispatcher.
     * @param Action_Guard_Interface                   $action_guard Action guard.
     * @param Http_Request_Interface                   $request Request.
     */
    public function __construct(
        private Player_Error_Reader_Interface $player_service,
        private Player_Error_Action_Dispatcher_Interface $player_error_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post Posted form data.
     * @param array<string, mixed> $flash_data Flash data.
     *
     * @return array{view_model?:Player_Errors_Page_View_Model, redirect?:string, message?:string, message_type?:bool|string, flash_data?:array<string, mixed>}
     */
    public function player_errors_page( array $query, array $post, array $flash_data = array() ): array {
        $this->action_guard->assert_capability( 'edit_leagues' );

        $is_post = $this->request->is_post()
            || isset( $post['doPlayerErrorBulk'] );

        if ( $is_post ) {
            $result       = $this->player_error_action_dispatcher->handle( $post );
            $redirect_url = Admin_Redirect_Url_Builder::players_screen( $query, array( 'view' => 'errors' ) );

            return array(
                'redirect'     => $redirect_url,
                'message'      => $result->message,
                'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
                'flash_data'   => $result->flash_data,
            );
        }

        $errors        = new Error_Bag( $flash_data['errors'] ?? array() );
        $status        = isset( $query['status'] ) ? sanitize_text_field( wp_unslash( strval( $query['status'] ) ) ) : null;
        $player_errors = $this->player_service->get_player_errors( $status );

        $vm = new Player_Errors_Page_View_Model(
            player_errors: $player_errors,
            status: $status,
            racketmanager_tab: 'errors',
            errors: $errors,
            tab_title: __( 'Errors', 'racketmanager' ),
        );

        return array(
            'view_model' => $vm,
        );
    }
}
