<?php
declare( strict_types=1 );
/**
 * Club Admin Controller
 *
 * Handles display and actions for adding and editing a club.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Club_Page_View_Model;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Club_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Presentation\Presenters\Admin_Message_Presenter;
use Racketmanager\Application\Admin\DTO\Admin_Message_Item;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;
use Racketmanager\Presentation\Presenters\Club_Error_Presenter;
use Throwable;

/**
 * Handles display and actions for adding and editing a club.
 */
final readonly class Club_Admin_Controller {

    private const string CAPABILITY_EDIT_TEAMS = 'edit_teams';

    /**
     * Constructor.
     *
     * @param Club_Query_Service_Interface     $club_service           Club service.
     * @param Club_Action_Dispatcher_Interface $club_action_dispatcher Action dispatcher.
     * @param Action_Guard_Interface           $action_guard           Capability guard.
     */
    public function __construct(
        private Club_Query_Service_Interface $club_service,
        private Club_Action_Dispatcher_Interface $club_action_dispatcher,
        private Action_Guard_Interface $action_guard,
    ) {
    }

    /**
     * @param array<string, mixed> $query Query arguments.
     * @param array<string, mixed> $post  Posted data.
     *
     * @throws Club_Not_Found_Exception | Throwable When the club is missing.
     *
     * @return array{view_model?: Club_Page_View_Model, redirect?: string, message?: string, message_type?: bool|string}
     */
    public function club_page( array $query, array $post ): array {
        if ( $this->is_club_action( $post ) ) {
            return $this->handle_club_action( $query, $post );
        }
        $this->action_guard->assert_capability( self::CAPABILITY_EDIT_TEAMS );
        $club_id = isset( $query['club_id'] ) ? intval( $query['club_id'] ) : null;
        return array(
            'view_model' => $this->build_club_page_view_model( $club_id ),
        );
    }

    /**
     * Determines whether the posted data requests a club add or edit action.
     *
     * @param array<string, mixed> $post Posted data.
     *
     * @return bool True when an add or edit club action is present.
     */
    private function is_club_action( array $post ): bool {
        return isset( $post['addClub'] ) || isset( $post['editClub'] );
    }

    /**
     * Handles a club action and returns redirect response data.
     *
     * Dispatches the action, which may mutate club state, then maps the action result to the legacy admin response format.
     *
     * @param array<string, mixed> $query Query arguments.
     * @param array<string, mixed> $post Posted data.
     *
     * @return array{redirect: string, message: string, message_type: bool|string}
     * @throws Throwable When action dispatching, redirect construction, or message rendering fails.
     */
    private function handle_club_action( array $query, array $post ): array {
        $result = $this->club_action_dispatcher->handle( $query, $post );
        return array(
            'redirect'     => Admin_Redirect_Url_Builder::club_screen( $query, $this->build_redirect_args( $result ) ),
            'message'      => $this->render_action_message( $result->message, $result->error_context ),
            'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
        );
    }

    /**
     * Builds redirect query arguments from an action result.
     *
     * @param object{tab_override: string|null, query_params: array<string, mixed>} $result Action result data.
     *
     * @return array<string, mixed> Redirect query arguments.
     */
    private function build_redirect_args( object $result ): array {
        $extra_args = array();
        if ( null !== $result->tab_override && '' !== $result->tab_override ) {
            $extra_args['tab'] = $result->tab_override;
        }
        return array_merge( $extra_args, $result->query_params );
    }

    /**
     * Renders an admin action message when one is available.
     *
     * @param string|Admin_Message_Item|Admin_Message_List|null $message Message data to render.
     * @param mixed                                             $error_context Context used to format non-admin messages.
     *
     * @return string|null Rendered message markup, or null when no message is provided.
     */
    private function render_action_message( Admin_Message_Item|Admin_Message_List|string|null $message, mixed $error_context ): ?string {
        if ( null === $message ) {
            return null;
        }
        if ( $message instanceof Admin_Message_Item || $message instanceof Admin_Message_List ) {
            return Admin_Message_Presenter::render( $message );
        }
        return Admin_Message_Presenter::message( Club_Error_Presenter::message( $message, $error_context ) );
    }

    /**
     * Builds the view model for adding or editing a club.
     *
     * @param int|null $club_id Club ID to edit, or null to create a new club.
     *
     * @return Club_Page_View_Model View model for the club page.
     * @throws Club_Not_Found_Exception When the requested club cannot be found.
     */
    private function build_club_page_view_model( ?int $club_id ): Club_Page_View_Model {
        $club = $club_id ? $this->find_club_or_fail( $club_id ) : null;
        $edit = null !== $club;
        return new Club_Page_View_Model(
            $club,
            $edit,
            $edit ? __( 'Edit Club', 'racketmanager' ) : __( 'Add Club', 'racketmanager' ),
            $edit ? __( 'Update', 'racketmanager' ) : __( 'Add', 'racketmanager' ),
            $club_id
        );
    }

    /**
     * Finds a club by ID or throws when it does not exist.
     *
     * @param int $club_id Club ID.
     *
     * @return object Club data.
     * @throws Club_Not_Found_Exception When the club is missing.
     */
    private function find_club_or_fail( int $club_id ): object {
        return $this->club_service->get_club( $club_id );
    }
}
