<?php
declare( strict_types=1 );
/**
 * Tournament Information Admin Controller
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Tournament_Information_Page_View_Model;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Information_Action_Dispatcher_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;

/**
 * Tournament Information Admin Controller.
 */
final readonly class Tournament_Information_Admin_Controller {

    /**
     * Construct.
     *
     * @param Tournament_Lookup_Interface                        $tournament_lookup Tournament lookup.
     * @param Tournament_Information_Action_Dispatcher_Interface $dispatcher Dispatcher.
     * @param Action_Guard_Interface                             $action_guard Action guard.
     * @param Http_Request_Interface                             $request Request.
     */
    public function __construct(
        private Tournament_Lookup_Interface $tournament_lookup,
        private Tournament_Information_Action_Dispatcher_Interface $dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Controller for admin.php?page=racketmanager-tournaments&view=information
     *
     * @param array $query Query parameters.
     * @param array $post  Posted form data.
     * @return array{view_model?:Tournament_Information_Page_View_Model, redirect?:string, message?:string, message_type?:bool|string}
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    public function information_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_teams' );

        $tournament_id = $this->extract_tournament_id( $query, $post );

        if ( $this->is_post_request() ) {
            return $this->handle_post_request( $tournament_id, $query, $post );
        }

        return $this->handle_get_request( $tournament_id );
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
     * Extract tournament id.
     *
     * @param array $query Query.
     * @param array $post Post.
     *
     * @return ?int
     */
    private function extract_tournament_id( array $query, array $post ): ?int {
        if ( isset( $query['tournament'] ) ) {
            return intval( $query['tournament'] );
        }

        if ( isset( $post['tournament_id'] ) ) {
            return intval( $post['tournament_id'] );
        }

        return null;
    }

    /**
     * Handle post request.
     *
     * @param ?int  $tournament_id Tournament id.
     * @param array $query Query.
     * @param array $post Post.
     *
     * @return array
     */
    private function handle_post_request( ?int $tournament_id, array $query, array $post ): array {
        $action_result = $this->dispatcher->handle( $tournament_id, $post );

        $result = array(
            'redirect' => Tournament_Redirect_Url_Builder::tournament_information_view( $query, $post, $tournament_id ),
        );

        if ( ! empty( $action_result->message ) ) {
            $result['message']      = $action_result->message;
            $result['message_type'] = Admin_Message_Mapper::to_legacy( $action_result->message_type );
        }

        return $result;
    }

    /**
     * Handle get request.
     *
     * @param ?int $tournament_id Tournament id.
     *
     * @return array
     */
    private function handle_get_request( ?int $tournament_id ): array {
        $tournament = $this->tournament_lookup->get_tournament( $tournament_id );

        $vm = new Tournament_Information_Page_View_Model(
            tournament: $tournament,
            errors: new Error_Bag(),
        );

        return array(
            'view_model' => $vm,
        );
    }
}
