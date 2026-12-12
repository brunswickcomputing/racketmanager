<?php
/**
 * Player action dispatcher
 *
 * @package RacketManager
 * @subpackage Services/Admin/Player
 */

declare( strict_types=1 );

namespace Racketmanager\Services\Admin\Player;

use Racketmanager\Application\Admin\Ports\Player_Action_Dispatcher_Interface;
use Exception;
use Racketmanager\Application\Player\Commands\Create_Player_Handler;
use Racketmanager\Application\Player\Commands\Update_Player_Handler;
use Racketmanager\Infrastructure\Wordpress\Request\Player\Player_Request_Parser;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Exceptions\Invalid_Status_Exception;
use Racketmanager\Exceptions\Player_Not_Updated_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Player_Service;

/**
 * Dispatches player-related admin form actions to the appropriate application handler.
 *
 * Determines the requested operation from submitted form data, validates authorisation
 * through the action guard, delegates player creation and update commands to their
 * handlers, requests WTN refreshes from the player service, and handles bulk player
 * deletion requests.
 *
 * Converts validation failures, guard failures, domain exceptions, and unexpected
 * errors into Action_Result_DTO instances suitable for presenting admin messages and
 * preserving sanitised form data where needed.
 */
final readonly class Player_Action_Dispatcher implements Player_Action_Dispatcher_Interface {

    /**
     * Initialises the object with the required player services, action guard, and player handlers.
     *
     * @param Player_Service         $player_service Service for player-related operations.
     * @param Action_Guard_Interface $action_guard Guard for validating or authorizing actions.
     * @param Update_Player_Handler  $update_player_handler Handler for updating player data.
     * @param Create_Player_Handler  $create_player_handler Handler for creating player data.
     *
     * @return void
     */
    public function __construct(
        private Player_Service $player_service,
        private Action_Guard_Interface $action_guard,
        private Update_Player_Handler $update_player_handler,
        private Create_Player_Handler $create_player_handler,
    ) {
    }

    /**
     * Handles player-related actions based on the submitted post data and returns the corresponding action result.
     *
     * @param array $query Query parameters used by action handlers.
     * @param array $post Posted form data indicating which player action should be processed.
     *
     * @return Action_Result_DTO Result of the processed action, or an empty result when no supported action is requested.
     */
    public function handle( array $query, array $post ): Action_Result_DTO {
        if ( isset( $post['updatePlayer'] ) ) {
            return $this->handle_update_player( $query, $post );
        }

        if ( isset( $post['setWTN'] ) ) {
            return $this->handle_set_wtn( $query, $post );
        }

        if ( isset( $post['addPlayer'] ) ) {
            return $this->handle_add_player( $query, $post );
        }

        if ( isset( $post['doPlayerDel'] ) ) {
            return $this->handle_delete_players( $post );
        }

        return new Action_Result_DTO();
    }

    /**
     * Handles a player update request, including permission checks, request parsing, validation,
     * update execution, and result message creation.
     *
     * @param array $query Query parameters associated with the request.
     * @param array $post Posted form data containing the player update details.
     *
     * @return Action_Result_DTO Result of the update action, including message type, message text, and optional flash data.
     */
    private function handle_update_player( array $query, array $post ): Action_Result_DTO {
        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_manage-player', 'edit_teams' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $command = Player_Request_Parser::update_player( $post );
        if ( empty( $command->player_id ) ) {
            return new Action_Result_DTO(
                message: __( 'Player not found', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $sanitized_form_data = $this->sanitize_form_data( $post );

        try {
            $player = $this->update_player_handler->handle( $command );
            if ( is_wp_error( $player ) ) {
                $errors = array();
                foreach ( $player->get_error_codes() as $code ) {
                    $errors[ (string) $code ] = $player->get_error_message( $code );
                }

                return new Action_Result_DTO(
                    message: __( 'Error with player details', 'racketmanager' ),
                    message_type: Admin_Message_Type::ERROR,
                    flash_data: array(
                        'errors'    => $errors,
                        'form_data' => $sanitized_form_data,
                    ),
                );
            }

            return new Action_Result_DTO(
                message: __( 'Player updated', 'racketmanager' ),
                message_type: Admin_Message_Type::SUCCESS,
            );
        } catch ( Player_Not_Updated_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::WARNING,
                flash_data: array(
                    'form_data' => $sanitized_form_data,
                ),
            );
        } catch ( Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'form_data' => $sanitized_form_data,
                ),
            );
        }
    }

    /**
     * Handles the action for setting the latest WTN for a player.
     *
     * @param array $query Query parameters supplied with the request.
     * @param array $post Posted form data containing the player identifier.
     *
     * @return Action_Result_DTO Result of the action, including a status message and message type.
     */
    private function handle_set_wtn( array $query, array $post ): Action_Result_DTO {
        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_manage-player', 'edit_teams' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $player_id = isset( $post['playerId'] ) && '' !== strval( $post['playerId'] ) ? intval( $post['playerId'] ) : null;
        if ( empty( $player_id ) ) {
            return new Action_Result_DTO(
                message: __( 'Player not found', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        try {
            $this->player_service->get_latest_wtn( $player_id );

            return new Action_Result_DTO(
                message: __( 'WTN set', 'racketmanager' ),
                message_type: Admin_Message_Type::SUCCESS,
            );
        } catch ( Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }
    }

    /**
     * Handles the add-player request by validating the action, parsing submitted data, creating the player,
     * and returning the resulting admin action status.
     *
     * @param array $query Request query parameters for the action context.
     * @param array $post Submitted player form data.
     *
     * @return Action_Result_DTO Result containing the admin message, message type, and optional flash data.
     */
    private function handle_add_player( array $query, array $post ): Action_Result_DTO {
        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_manage-player', 'edit_teams' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $command             = Player_Request_Parser::create_player( $post );
        $sanitized_form_data = $this->sanitize_form_data( $post );

        try {
            $player = $this->create_player_handler->handle( $command );
            if ( is_wp_error( $player ) ) {
                $errors = array();
                foreach ( $player->get_error_codes() as $code ) {
                    $errors[ (string) $code ] = $player->get_error_message( $code );
                }

                return new Action_Result_DTO(
                    message: __( 'Error with player details', 'racketmanager' ),
                    message_type: Admin_Message_Type::ERROR,
                    flash_data: array(
                        'errors'    => $errors,
                        'form_data' => $sanitized_form_data,
                    ),
                );
            }

            return new Action_Result_DTO(
                message: __( 'Player added', 'racketmanager' ),
                message_type: Admin_Message_Type::SUCCESS,
            );
        } catch ( Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
                flash_data: array(
                    'form_data' => $sanitized_form_data,
                ),
            );
        }
    }

    /**
     * Handles bulk player deletion requests from posted form data.
     *
     * @param array $post Posted form data containing the action and selected player IDs.
     *
     * @return Action_Result_DTO Result of the delete action, including status message and message type.
     */
    private function handle_delete_players( array $post ): Action_Result_DTO {
        if ( ! isset( $post['action'] ) || 'delete' !== $post['action'] ) {
            return new Action_Result_DTO();
        }

        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_player-bulk', 'edit_teams' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $player_ids = isset( $post['player'] ) && is_array( $post['player'] ) ? array_values( $post['player'] ) : array();
        if ( empty( $player_ids ) ) {
            return new Action_Result_DTO(
                message: __( 'No selection made', 'racketmanager' ),
                message_type: Admin_Message_Type::WARNING,
            );
        }

        $messages      = array();
        $message_error = false;

        foreach ( $player_ids as $player_id ) {
            try {
                $deleted = $this->player_service->delete_player( (int) $player_id );
                if ( $deleted ) {
                    /* translators: %d: player ID */
                    $messages[] = sprintf( __( '%d deleted', 'racketmanager' ), (int) $player_id );
                } else {
                    /* translators: %d: player ID */
                    $messages[]    = sprintf( __( 'Unable to delete %d', 'racketmanager' ), (int) $player_id );
                    $message_error = true;
                }
            } catch ( Exception $e ) {
                $messages[]    = $e->getMessage();
                $message_error = true;
            }
        }

        return new Action_Result_DTO(
            message: implode( '<br>', $messages ),
            message_type: $message_error ? Admin_Message_Type::WARNING : Admin_Message_Type::SUCCESS,
        );
    }

    /**
     * Sanitises submitted player form data by normalising expected fields, applying text or email sanitisation,
     * converting numeric values to integers, and setting missing values to empty strings or null as appropriate.
     *
     * @param array $post Raw submitted form data.
     *
     * @return array Sanitized form data ready for further processing.
     */
    private function sanitize_form_data( array $post ): array {
        $sanitized = array(
            'firstname'     => isset( $post['firstname'] ) ? sanitize_text_field( wp_unslash( strval( $post['firstname'] ) ) ) : '',
            'surname'       => isset( $post['surname'] ) ? sanitize_text_field( wp_unslash( strval( $post['surname'] ) ) ) : '',
            'gender'        => isset( $post['gender'] ) ? sanitize_text_field( wp_unslash( strval( $post['gender'] ) ) ) : '',
            'btm'           => isset( $post['btm'] ) ? sanitize_text_field( wp_unslash( strval( $post['btm'] ) ) ) : '',
            'contactno'     => isset( $post['contactno'] ) ? sanitize_text_field( wp_unslash( strval( $post['contactno'] ) ) ) : '',
            'email'         => isset( $post['email'] ) ? sanitize_email( wp_unslash( strval( $post['email'] ) ) ) : '',
            'year_of_birth' => isset( $post['year_of_birth'] ) && '' !== strval( $post['year_of_birth'] ) ? intval( $post['year_of_birth'] ) : null,
            'playerId'      => isset( $post['playerId'] ) && '' !== strval( $post['playerId'] ) ? intval( $post['playerId'] ) : null,
            'club_Id'       => isset( $post['club_Id'] ) && '' !== strval( $post['club_Id'] ) ? intval( $post['club_Id'] ) : null,
            'page_referrer' => isset( $post['page_referrer'] ) ? sanitize_text_field( wp_unslash( strval( $post['page_referrer'] ) ) ) : null,
        );

        if ( ! empty( $post['locked'] ) ) {
            $sanitized['locked'] = 'Locked';
        }

        return $sanitized;
    }
}
