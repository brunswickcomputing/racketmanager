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

/**
 * Handles display and actions for adding and editing a club.
 */
final readonly class Club_Admin_Controller {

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
     * @throws Club_Not_Found_Exception When the club is missing.
     *
     * @return array{view_model?: Club_Page_View_Model, redirect?: string, message?: string, message_type?: bool|string}
     */
    public function club_page( array $query, array $post ): array {
        if ( isset( $post['addClub'] ) || isset( $post['editClub'] ) ) {
            $result = $this->club_action_dispatcher->handle( $query, $post );

            $extra_args = array();
            if ( null !== $result->tab_override && '' !== $result->tab_override ) {
                $extra_args['tab'] = $result->tab_override;
            }
            $extra_args = array_merge( $extra_args, $result->query_params );

            $redirect = Admin_Redirect_Url_Builder::club_screen( $query, $extra_args );

            return array(
                'redirect'     => $redirect,
                'message'      => null === $result->message ? null : ( $result->message instanceof Admin_Message_Item || $result->message instanceof Admin_Message_List ? Admin_Message_Presenter::render( $result->message ) : Admin_Message_Presenter::message( Club_Error_Presenter::message( $result->message, $result->error_context ) ) ),
                'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            );
        }

        $this->action_guard->assert_capability( 'edit_teams' );

        $club_id = isset( $query['club_id'] ) ? intval( $query['club_id'] ) : null;
        if ( $club_id ) {
            $club = $this->club_service->get_club( $club_id );
            if ( ! $club ) {
                throw new Club_Not_Found_Exception( __( 'Club not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Message is not output directly.
            }
            $edit        = true;
            $form_title  = __( 'Edit Club', 'racketmanager' );
            $form_action = __( 'Update', 'racketmanager' );
        } else {
            $club        = null;
            $edit        = false;
            $form_title  = __( 'Add Club', 'racketmanager' );
            $form_action = __( 'Add', 'racketmanager' );
        }

        return array(
            'view_model' => new Club_Page_View_Model( $club, $edit, $form_title, $form_action, $club_id ),
        );
    }
}
