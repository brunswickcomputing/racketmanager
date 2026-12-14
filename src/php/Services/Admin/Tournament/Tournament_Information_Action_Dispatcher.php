<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Admin\Tournament;

use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory;
use Racketmanager\Application\Admin\Ports\Tournament_Information_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Tournament_Service;
use Throwable;

/**
 * Dispatches tournament-information admin form actions to the tournament service.
 *
 * The dispatcher authorises supported submissions before updating tournament information
 * or notifying finalists, and converts known service failures into admin-facing action
 * results.
 */
final readonly class Tournament_Information_Action_Dispatcher implements Tournament_Information_Action_Dispatcher_Interface {

    /**
     * Initialises the tournament action handler with its required services.
     *
     * @param Tournament_Service     $tournament_service Service used to manage tournament operations.
     * @param Action_Guard_Interface $action_guard Guard used to authorize or validate actions.
     *
     * @return void
     */
    public function __construct(
        private Tournament_Service $tournament_service,
        private Action_Guard_Interface $action_guard,
    ) {
    }

    /**
     * Handles tournament information updates or finalist notifications from submitted post data.
     *
     * Validates supported actions before mutating tournament state and returns an admin-facing result message.
     *
     * @param int|null             $tournament_id Tournament identifier, or null when no tournament is selected.
     * @param array<string, mixed> $post Submitted post data used to determine and hydrate the requested action.
     *
     * @return Action_Result_DTO Result message and severity for the handled action, or an empty result when no supported action is requested.
     *
     * @throws Throwable If action authorization or request DTO construction fails with an uncaught exception.
     */
    public function handle( ?int $tournament_id, array $post ): Action_Result_DTO {
        $result = new Action_Result_DTO();

        if ( isset( $post['setInformation'] ) ) {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_tournament-information', 'edit_teams' );

            try {
                $tournament_information = Tournament_Request_Factory::information( $post );
                $response               = $this->tournament_service->set_tournament_information( $tournament_id, $tournament_information );

                if ( is_WP_Error( $response ) ) {
                    $result = new Action_Result_DTO( $response->get_error_message(), Admin_Message_Type::ERROR );
                } elseif ( $response ) {
                    $result = new Action_Result_DTO( __( 'Information updated', 'racketmanager' ), Admin_Message_Type::SUCCESS );
                } else {
                    $result = new Action_Result_DTO( __( 'No updates', 'racketmanager' ), Admin_Message_Type::WARNING );
                }
            } catch ( Tournament_Not_Found_Exception $e ) {
                $result = new Action_Result_DTO( $e->getMessage(), Admin_Message_Type::ERROR );
            }
        } elseif ( isset( $post['notifyFinalists'] ) ) {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_tournament-information', 'edit_teams' );

            try {
                $response = $this->tournament_service->notify_finalists_for_tournament( $tournament_id );
                if ( $response ) {
                    $result = new Action_Result_DTO( __( 'Finalists notified', 'racketmanager' ), Admin_Message_Type::SUCCESS );
                } else {
                    $result = new Action_Result_DTO( __( 'No notification', 'racketmanager' ), Admin_Message_Type::ERROR );
                }
            } catch ( Tournament_Not_Found_Exception | Invalid_Argument_Exception $e ) {
                $result = new Action_Result_DTO( $e->getMessage(), Admin_Message_Type::ERROR );
            }
        }

        return $result;
    }
}
