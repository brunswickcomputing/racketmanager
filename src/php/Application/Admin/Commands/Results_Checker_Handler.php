<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

use Racketmanager\Application\Fixture\Ports\Results_Checker_Manager_Interface;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;

/**
 * Handles bulk moderation requests for result checker entries.
 *
 * Coordinates result checker lookup, approval, handling, and deletion. Returns an
 * action result describing whether the requested operation succeeded, partially
 * succeeded with missing entries, or failed because no selected entries were found.
 */
final readonly class Results_Checker_Handler {
    /**
     * Initialises the results checker dependencies.
     *
     * @param Results_Checker_Manager_Interface    $results_checker_manager Manager used to handle results checker operations.
     * @param Results_Checker_Repository_Interface $results_checker_repository Repository used to access results checker data.
     *
     * @return void
     */
    public function __construct(
        private Results_Checker_Manager_Interface $results_checker_manager,
        private Results_Checker_Repository_Interface $results_checker_repository,
    ) {
    }

    /**
     * Handles moderation actions for selected result checks and returns the action outcome.
     *
     * @param Moderate_Results_Checker_Command $command Command containing the selected result check IDs and requested action.
     *
     * @return Action_Result_DTO Result describing the moderation outcome and message type.
     */
    public function handle( Moderate_Results_Checker_Command $command ): Action_Result_DTO {
        $selected_ids    = $command->results_checker;
        $action          = $command->action;
        $processed_count = 0;
        $not_found_count = 0;

        foreach ( $selected_ids as $results_checker_id ) {
            $result_check = $this->results_checker_repository->find_by_id( (int) $results_checker_id );
            if ( null !== $result_check ) {
                if ( 'approve' === $action ) {
                    $this->results_checker_manager->approve( $result_check );
                    ++$processed_count;
                } elseif ( 'handle' === $action ) {
                    $this->results_checker_manager->handle( $result_check );
                    ++$processed_count;
                } elseif ( 'delete' === $action ) {
                    $this->results_checker_repository->delete( $result_check->id );
                    ++$processed_count;
                }
            } else {
                ++$not_found_count;
            }
        }

        if ( 0 === $processed_count && $not_found_count > 0 ) {
            return new Action_Result_DTO(
                message: Admin_Message::RESULT_CHECK_NOT_FOUND->item(),
                message_type: Admin_Message_Type::ERROR,
                tab_override: 'resultschecker',
            );
        }

        $success_message = match ( $action ) {
            'approve' => Admin_Message::RESULT_CHECKS_APPROVED->item(),
            'handle'  => Admin_Message::RESULT_CHECKS_HANDLED->item(),
            'delete'  => Admin_Message::RESULT_CHECKS_DELETED->item(),
        };

        if ( $not_found_count > 0 ) {
            return new Action_Result_DTO(
                message: new Admin_Message_List( array( $success_message, Admin_Message::RESULT_CHECK_MISSING->item() ) ),
                message_type: Admin_Message_Type::WARNING,
                tab_override: 'resultschecker',
            );
        }

        return new Action_Result_DTO(
            message: $success_message,
            message_type: Admin_Message_Type::SUCCESS,
            tab_override: 'resultschecker',
        );
    }
}
