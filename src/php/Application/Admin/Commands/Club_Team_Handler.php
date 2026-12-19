<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

use Racketmanager\Application\Club\Ports\Club_Command_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Team\Exceptions\Team_Not_Found_Exception;

/**
 * Handles club team admin commands.
 */
final readonly class Club_Team_Handler {
    /**
     * @param Club_Command_Service_Interface $club_service Club service.
     * @param Team_Service_Interface         $team_service Team service.
     */
    public function __construct(
        private Club_Command_Service_Interface $club_service,
        private Team_Service_Interface $team_service,
    ) {
    }

    /**
     * Add a team to a club.
     *
     * @param Add_Club_Team_Command $command Command.
     *
     * @return Action_Result_DTO
     */
    public function handle_add_team( Add_Club_Team_Command $command ): Action_Result_DTO {
        $club_id   = $command->club_id;
        $team_type = $command->team_type;

        try {
            $this->club_service->create_team( $club_id, $team_type );
            return new Action_Result_DTO(
                message: Admin_Message::TEAM_ADDED->value,
                message_type: Admin_Message_Type::SUCCESS,
            );
        } catch ( Club_Not_Found_Exception | Invalid_Argument_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }
    }

    /**
     * Edit a club team.
     *
     * @param Edit_Club_Team_Command $command Command.
     *
     * @return Action_Result_DTO
     */
    public function handle_edit_team( Edit_Club_Team_Command $command ): Action_Result_DTO {
        $team_id   = $command->team_id;
        $club_id   = $command->club_id;
        $team_type = $command->team_type;

        try {
            $response = $this->team_service->amend_team_for_club( $team_id, $club_id, $team_type );
            if ( $response ) {
                return new Action_Result_DTO(
                    message: Admin_Message::TEAM_UPDATED->value,
                    message_type: Admin_Message_Type::SUCCESS,
                );
            }

            return new Action_Result_DTO(
                message: Admin_Message::TEAM_DETAILS_UNCHANGED->value,
                message_type: Admin_Message_Type::WARNING,
            );
        } catch ( Team_Not_Found_Exception | Club_Not_Found_Exception | Invalid_Argument_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }
    }

    /**
     * Delete club teams.
     *
     * @param Delete_Club_Teams_Command $command Command.
     *
     * @return Action_Result_DTO
     */
    public function handle_delete_teams( Delete_Club_Teams_Command $command ): Action_Result_DTO {
        $teams = $command->team;
        if ( empty( $teams ) ) {
            return new Action_Result_DTO(
                message: Admin_Message::NO_TEAMS_SELECTED->value,
                message_type: Admin_Message_Type::WARNING,
            );
        }

        $messages  = array();
        $has_error = false;
        foreach ( $teams as $team_id ) {
            try {
                $team = $this->team_service->get_team_by_id( (int) $team_id );
            } catch ( Team_Not_Found_Exception ) {
                $team = null;
            }
            if ( null !== $team ) {
                $deleted = $this->team_service->delete_team( (int) $team_id );
                if ( $deleted ) {
                    $messages[] = Admin_Message::ITEM_DELETED->item( array( 'name' => ( $team->get_name() ?: (string) $team_id ) ) );
                } else {
                    $has_error  = true;
                    $messages[] = Admin_Message::ITEM_DELETE_FAILED->item( array( 'name' => ( $team->get_name() ?: (string) $team_id ) ) );
                }
            }
        }

        return new Action_Result_DTO(
            message: new Admin_Message_List( $messages ),
            message_type: $has_error ? Admin_Message_Type::ERROR : Admin_Message_Type::SUCCESS,
        );
    }
}
