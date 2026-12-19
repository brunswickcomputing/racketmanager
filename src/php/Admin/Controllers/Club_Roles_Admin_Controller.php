<?php
declare( strict_types=1 );
/**
 * Club Roles Admin Controller
 *
 * Handles display and actions for club roles.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Club_Roles_Page_View_Model;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Club_Role_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Role_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;

/**
 * Club Roles Admin Controller.
 */
final readonly class Club_Roles_Admin_Controller {

    /**
     * Constructor.
     *
     * @param Club_Query_Service_Interface          $club_service Club service.
     * @param Club_Role_Service_Interface           $club_role_service Club role service.
     * @param Registration_Service_Interface        $registration_service Registration service.
     * @param Club_Role_Action_Dispatcher_Interface $club_role_action_dispatcher Club role action dispatcher.
     * @param Action_Guard_Interface                $action_guard Action guard.
     */
    public function __construct(
        private Club_Query_Service_Interface $club_service,
        private Club_Role_Service_Interface $club_role_service,
        private Registration_Service_Interface $registration_service,
        private Club_Role_Action_Dispatcher_Interface $club_role_action_dispatcher,
        private Action_Guard_Interface $action_guard,
    ) {
    }

    /**
     * @param array<string, mixed> $query Query args.
     * @param array<string, mixed> $post Post data.
     *
     * @return array{view_model?: Club_Roles_Page_View_Model, redirect?: string, message?: string, message_type?: bool|string}
     * @throws Club_Not_Found_Exception When the club is not found.
     */
    public function club_roles_page( array $query, array $post ): array {
        if ( isset( $post['addRole'] ) || isset( $post['delRole'] ) ) {
            $result = $this->club_role_action_dispatcher->handle( $query, $post );

            $extra_args = array();
            if ( null !== $result->tab_override && '' !== $result->tab_override ) {
                $extra_args['tab'] = $result->tab_override;
            }
            $extra_args = array_merge( $extra_args, $result->query_params );

            $redirect = Admin_Redirect_Url_Builder::club_screen( $query, $extra_args );

            return array(
                'redirect'     => $redirect,
                'message'      => $result->message,
                'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            );
        }

        $this->action_guard->assert_capability( 'edit_teams' );

        $club_id = isset( $query['club_id'] ) ? intval( $query['club_id'] ) : null;
        if ( ! $club_id ) {
            throw new Club_Not_Found_Exception( esc_html__( 'Club not found', 'racketmanager' ) );
        }

        $club = $this->club_service->get_club( $club_id );
        if ( ! $club ) {
            throw new Club_Not_Found_Exception( esc_html__( 'Club not found', 'racketmanager' ) );
        }

        $roles        = $this->club_role_service->get_roles_for_club( $club_id );
        $club_players = $this->registration_service->get_registered_players_list( 'active', null, $club_id );

        return array(
            'view_model' => new Club_Roles_Page_View_Model(
                club: $club,
                roles: $roles,
                club_players: $club_players,
                club_id: $club_id,
            ),
        );
    }
}
