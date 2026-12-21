<?php
declare( strict_types=1 );
/**
 * Tournament overview action dispatcher
 *
 * @package RacketManager
 * @subpackage Services/Admin/Overview
 */

namespace Racketmanager\Services\Admin\Overview;

use Racketmanager\Application\Admin\Ports\Tournament_Overview_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Overview_Action_Handler_Interface;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Overview\Tournament_Overview_Action_Request_DTO;

/**
 * Dispatches tournament overview actions to the corresponding handler.
 */
class Tournament_Overview_Action_Dispatcher implements Tournament_Overview_Action_Dispatcher_Interface {

    /**
     * Create the dispatcher.
     *
     * @param Tournament_Overview_Action_Handler_Interface $handler      Tournament overview action handler.
     * @param Action_Guard_Interface                       $action_guard Action authorization guard.
     */
    public function __construct(
        private Tournament_Overview_Action_Handler_Interface $handler,
        private Action_Guard_Interface $action_guard,
    ) {
    }

    /**
     * Dispatch the tournament overview request.
     *
     * @param object $dto Tournament overview action request DTO.
     *
     * @return Action_Result_DTO Action response.
     *
     * @phpstan-param Tournament_Overview_Action_Request_DTO $dto
     * @throws \InvalidArgumentException If the request is not a tournament overview action DTO.
     */
    public function handle( object $dto ): Action_Result_DTO {
        if ( ! $dto instanceof Tournament_Overview_Action_Request_DTO ) {
            throw new \InvalidArgumentException( 'Expected Tournament_Overview_Action_Request_DTO.' );
        }
        $post = $dto->post;

        if ( isset( $post['contactTeam'] ) || isset( $post['contactTeamActive'] ) || isset( $post['contactTeamPending'] ) ) {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_contact-teams-preview', 'edit_teams' );

            return $this->handler->contact_teams( $dto );
        }

        return new Action_Result_DTO();
    }
}
