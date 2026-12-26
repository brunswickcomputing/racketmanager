<?php
declare( strict_types=1 );
/**
 * Competition Seasons Admin Controller
 *
 * Handles the competition seasons screen (view=seasons).
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Competition_Seasons_Page_View_Model;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Application\Admin\Ports\Season_Delete_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;

/**
 * Handles the admin competition seasons screen workflow.
 *
 * The controller verifies access, resolves the requested competition, dispatches submitted season actions, and returns either a redirect payload or a view model for rendering.
 */
final readonly class Competition_Seasons_Admin_Controller {

    /**
     * Creates a season administration controller with its required services.
     *
     * @param Competition_Lookup_Interface              $competition_lookup Competition lookup port.
     * @param Season_Delete_Action_Dispatcher_Interface $dispatcher Dispatcher used to run season delete actions.
     * @param Action_Guard_Interface                    $action_guard Guard used to authorize or validate the action.
     * @param Http_Request_Interface                    $request Request source used to detect HTTP method.
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private Season_Delete_Action_Dispatcher_Interface $dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Builds the seasons page response for a competition.
     *
     * Validates the current user's capability, resolves the competition from request data, and dispatches season actions when handling a POST action request.
     *
     * @param array<string, mixed> $query Query parameters used to resolve the competition and build redirect URLs.
     * @param array<string, mixed> $post Posted form data used to resolve the competition and dispatch season actions.
     *
     * @return array{redirect?: string, message?: string, message_type?: string|false, view_model?: Competition_Seasons_Page_View_Model} Page response data containing either a redirect result or a view model.
     *
     * @throws Invalid_Status_Exception If the competition ID is missing or the competition cannot be found.
     */
    public function seasons_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_leagues' );

        $competition_id = $this->resolve_competition_id( $query, $post );

        try {
            $competition = $this->competition_lookup->get_by_id( $competition_id );
        } catch ( Competition_Not_Found_Exception ) {
            throw new Invalid_Status_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }

        if ( $this->is_post_request() && isset( $post['doActionSeason'] ) ) {
            return $this->handle_post_request( $query, $post, $competition_id );
        }

        return array(
            'view_model' => new Competition_Seasons_Page_View_Model(
                competition: $competition,
                competition_id: $competition_id,
            ),
        );
    }

    /**
     * Resolves the competition identifier from request query or post data.
     *
     * @param array<string, mixed> $query Request query parameters.
     * @param array<string, mixed> $post Request post parameters.
     *
     * @return int The resolved competition ID.
     *
     * @throws Competition_Not_Found_Exception When no valid competition ID is provided.
     */
    private function resolve_competition_id( array $query, array $post ): int {
        $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : intval( $post['competition_id'] ?? 0 );

        if ( ! $competition_id ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }

        return $competition_id;
    }

    /**
     * Determines whether the current HTTP request uses the POST method.
     *
     * @return bool True when the request method is POST, otherwise false.
     */
    private function is_post_request(): bool {
        return $this->request->is_post();
    }

    /**
     * Handles a season administration POST request and builds the redirect response payload.
     *
     * Delegates valid season actions to the dispatcher and maps any resulting admin message type to its legacy value.
     *
     * @param array<string, mixed> $query Current request query parameters used to build the redirect URL.
     * @param array<string, mixed> $post Submitted POST data containing the action and optional competition ID.
     * @param int                  $competition_id ID of the competition to manage.
     *
     * @return array{redirect: string, message: string, message_type: string|false} Redirect URL and admin message data.
     */
    private function handle_post_request( array $query, array $post, int $competition_id ): array {
        $action_result = $this->dispatcher->handle( $query, $post );
        $message       = $action_result->message;
        $message_type  = null !== $action_result->message_type ? Admin_Message_Mapper::to_legacy( $action_result->message_type ) : false;

        $redirect_url = Admin_Redirect_Url_Builder::competition_screen(
            $query,
            array(
                'view'           => 'seasons',
                'competition_id' => $competition_id,
            )
        );

        return array(
            'redirect'     => $redirect_url,
            'message'      => $message,
            'message_type' => $message_type,
        );
    }
}
