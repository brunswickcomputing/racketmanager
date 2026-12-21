<?php
declare( strict_types=1 );
/**
 * Tournament contact action dispatcher
 *
 * @package RacketManager
 * @subpackage Services/Admin/Tournament
 */

namespace Racketmanager\Services\Admin\Tournament;

use Racketmanager\Application\Admin\Ports\Tournament_Contact_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Admin\DTO\Tournament_Contact_Action_Result_DTO;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Tournament_Service;

/**
 * Dispatches tournament contact admin actions.
 */
final readonly class Tournament_Contact_Action_Dispatcher implements Tournament_Contact_Action_Dispatcher_Interface {

    /**
     * Constructor.
     *
     * @param Tournament_Service     $tournament_service Tournament service.
     * @param Action_Guard_Interface $action_guard Action guard.
     */
    public function __construct(
        private Tournament_Service $tournament_service,
        private Action_Guard_Interface $action_guard,
    ) {
    }

    /**
     * Handle the contact action.
     *
     * @param int|null $tournament_id Tournament id.
     * @param array    $post Posted data.
     *
     * @return Tournament_Contact_Action_Result_DTO
     */
    public function handle( ?int $tournament_id, array $post ): Tournament_Contact_Action_Result_DTO {
        if ( isset( $post['contactTeamPreview'] ) ) {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_contact-teams', 'edit_teams' );

            return new Tournament_Contact_Action_Result_DTO(
                intent: Tournament_Contact_Action_Result_DTO::INTENT_PREVIEW,
            );
        }

        if ( isset( $post['contactTeam'] ) || isset( $post['contactTeamActive'] ) || isset( $post['contactTeamPending'] ) ) {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_contact-teams-preview', 'edit_teams' );

            $message = isset( $post['emailMessage'] ) ? htmlspecialchars_decode( strval( $post['emailMessage'] ) ) : null;
            $active  = isset( $post['contactTeamActive'] );
            $pending = isset( $post['contactTeamPending'] );
            $intent  = match ( true ) {
                $pending => Tournament_Contact_Action_Result_DTO::INTENT_SEND_PENDING,
                $active  => Tournament_Contact_Action_Result_DTO::INTENT_SEND_ACTIVE,
                default  => Tournament_Contact_Action_Result_DTO::INTENT_SEND,
            };

            try {
                $sent = $this->tournament_service->contact_teams( $tournament_id, $message, $active, $pending );

                if ( $sent ) {
                    return new Tournament_Contact_Action_Result_DTO(
                        intent: $intent,
                        message: __( 'Email sent to players', 'racketmanager' ),
                        message_type: Admin_Message_Type::SUCCESS,
                    );
                }

                return new Tournament_Contact_Action_Result_DTO(
                    intent: $intent,
                    message: __( 'Unable to send email', 'racketmanager' ),
                    message_type: Admin_Message_Type::ERROR,
                );
            } catch ( Tournament_Not_Found_Exception $e ) {
                return new Tournament_Contact_Action_Result_DTO(
                    intent: $intent,
                    message: $e->getMessage(),
                    message_type: Admin_Message_Type::ERROR,
                );
            }
        }

        return new Tournament_Contact_Action_Result_DTO();
    }
}
