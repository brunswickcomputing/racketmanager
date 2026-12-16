<?php
declare( strict_types=1 );
/**
 * Tournament action dispatcher
 *
 * @package RacketManager
 * @subpackage Services/Admin/Tournament
 */

namespace Racketmanager\Services\Admin\Tournament;

use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory;
use Racketmanager\Application\Admin\Ports\Tournament_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Admin\DTO\Tournament_Action_Result_DTO;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Updated_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Tournament_Service;

/**
 * Dispatches tournament admin actions.
 */
class Tournament_Action_Dispatcher implements Tournament_Action_Dispatcher_Interface {

    /**
     * Constructor.
     *
     * @param Tournament_Service     $tournament_service Tournament service.
     * @param Action_Guard_Interface $action_guard Action guard.
     */
    public function __construct(
        private readonly Tournament_Service $tournament_service,
        private readonly Action_Guard_Interface $action_guard,
    ) {
    }

    /**
     * Handle the tournament action.
     *
     * @param int|null $tournament_id Tournament id.
     * @param array    $post Posted data.
     *
     * @return Tournament_Action_Result_DTO
     * @throws Tournament_Not_Found_Exception If the tournament is not found.
     */
    public function handle( ?int $tournament_id, array $post ): Tournament_Action_Result_DTO {
        if ( isset( $post['addTournament'] ) ) {
            return $this->handle_add( $post );
        }

        if ( isset( $post['editTournament'] ) ) {
            return $this->handle_edit( $tournament_id, $post );
        }

        return new Tournament_Action_Result_DTO();
    }

    /**
     * Handle add action.
     *
     * @param array $post Posted data.
     *
     * @return Tournament_Action_Result_DTO
     */
    private function handle_add( array $post ): Tournament_Action_Result_DTO {
        $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_add-tournament', 'edit_teams' );

        $request = Tournament_Request_Factory::tournament( $post );

        try {
            $response = $this->tournament_service->add_tournament( $request );
        } catch ( Validation_Failed_Exception $e ) {
            return new Tournament_Action_Result_DTO(
                intent: Tournament_Action_Result_DTO::INTENT_ADD,
                message: __( 'Unable to add tournament', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
                raw_error: $e
            );
        }

        return new Tournament_Action_Result_DTO(
            intent: Tournament_Action_Result_DTO::INTENT_ADD,
            tournament_id: intval( $response->id ?? 0 ),
            message: __( 'Tournament added', 'racketmanager' ),
            message_type: Admin_Message_Type::SUCCESS
        );
    }

    /**
     * Handle edit action.
     *
     * @param int|null $tournament_id Tournament id.
     * @param array    $post Posted data.
     *
     * @return Tournament_Action_Result_DTO
     * @throws Tournament_Not_Found_Exception If the tournament is not found.
     */
    private function handle_edit( ?int $tournament_id, array $post ): Tournament_Action_Result_DTO {
        $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_manage-tournament', 'edit_teams' );

        $request = Tournament_Request_Factory::tournament( $post );

        try {
            $response = $this->tournament_service->update_tournament( $request );

            return new Tournament_Action_Result_DTO(
                intent: Tournament_Action_Result_DTO::INTENT_EDIT,
                tournament_id: intval( $tournament_id ?? ( $response->id ?? 0 ) ),
                message: __( 'Tournament updated', 'racketmanager' ),
                message_type: Admin_Message_Type::SUCCESS
            );
        } catch ( Validation_Failed_Exception $e ) {
            return new Tournament_Action_Result_DTO(
                intent: Tournament_Action_Result_DTO::INTENT_EDIT,
                tournament_id: $tournament_id,
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
                raw_error: $e
            );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( esc_html( $e->getMessage() ) );
        } catch ( Tournament_Not_Updated_Exception $e ) {
            return new Tournament_Action_Result_DTO(
                intent: Tournament_Action_Result_DTO::INTENT_EDIT,
                tournament_id: $tournament_id,
                message: $e->getMessage(),
                message_type: Admin_Message_Type::WARNING,
                raw_error: $e
            );
        }
    }
}
