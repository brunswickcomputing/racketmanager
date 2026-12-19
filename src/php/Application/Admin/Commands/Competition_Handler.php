<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use InvalidArgumentException;
use Racketmanager\Application\Competition\Ports\Competition_Config_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Updated_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use RuntimeException;

/**
 * Competition Handler.
 */
final readonly class Competition_Handler {
    /**
     * Construct.
     *
     * @param Competition_Event_Removal_Interface $competition_service Competition service.
     * @param Competition_Config_Interface        $competition_config Competition config.
     * @param Event_Repository_Interface          $event_repository Event repository.
     */
    public function __construct(
        private Competition_Event_Removal_Interface $competition_service,
        private Competition_Config_Interface $competition_config,
        private Event_Repository_Interface $event_repository,
    ) {
    }

    /**
     * Handle update competition config.
     *
     * @param Update_Competition_Config_Command $command Command.
     *
     * @return Action_Result_DTO
     */
    public function handle_update_competition_config( Update_Competition_Config_Command $command ): Action_Result_DTO {
        $competition_id        = $command->competition_id;
        $competition_id_passed = $command->competition_id_passed;

        if ( empty( $competition_id ) || ( null !== $competition_id_passed && $competition_id !== $competition_id_passed ) ) {
            return new Action_Result_DTO(
                message: Admin_Message::INVALID_COMPETITION_ID->value,
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $config = $command->config;

        try {
            $updates = $this->competition_config->amend_details( $competition_id, $config );

            if ( $updates ) {
                return new Action_Result_DTO(
                    message: Admin_Message::COMPETITION_UPDATED->value,
                    message_type: Admin_Message_Type::SUCCESS,
                );
            }

            return new Action_Result_DTO(
                message: Admin_Message::NO_UPDATES->value,
                message_type: Admin_Message_Type::WARNING,
            );
        } catch ( Validation_Failed_Exception $e ) {
            return new Action_Result_DTO(
                message: Admin_Message::ERROR_WITH_COMPETITION_DETAILS->value,
                message_type: Admin_Message_Type::ERROR,
                flash_data: array_merge(
                    array(
                        'errors'    => $e->errors,
                        'form_data' => $command->form_data,
                    ),
                    $e->codes ? array( 'error_context' => $e->contexts ?: array_fill_keys( array_keys( $e->errors ), $e->context ) ) : array()
                ),
            );
        } catch ( Competition_Not_Updated_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::WARNING,
            );
        } catch ( Competition_Not_Found_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }
    }

    /**
     * Handle delete events.
     *
     * @param Delete_Competition_Events_Command $command Command.
     *
     * @return Action_Result_DTO
     */
    public function handle_delete_events( Delete_Competition_Events_Command $command ): Action_Result_DTO {
        $events = $command->event;
        if ( empty( $events ) ) {
            return new Action_Result_DTO(
                message: Admin_Message::NO_EVENTS_WERE_FOUND_TO_DELETE->value,
                message_type: Admin_Message_Type::WARNING,
                tab_override: 'events',
            );
        }

        $msg = array();
        foreach ( $events as $event_id ) {
            $event = $this->event_repository->find_by_id( (int) $event_id );
            if ( null !== $event ) {
                try {
                    $this->competition_service->delete_event( $event );
                } catch ( RuntimeException | InvalidArgumentException $e ) {
                    return new Action_Result_DTO(
                        message: new Admin_Message_List( array_merge( $msg, array( $e->getMessage() ) ) ),
                        message_type: Admin_Message_Type::ERROR,
                        tab_override: 'events',
                    );
                }
                $msg[] = Admin_Message::EVENT_DELETED->item( array( 'name' => $event->name ) );
            }
        }

        if ( ! empty( $msg ) ) {
            return new Action_Result_DTO(
                message: new Admin_Message_List( $msg ),
                message_type: Admin_Message_Type::SUCCESS,
                tab_override: 'events',
            );
        }

        return new Action_Result_DTO(
            message: Admin_Message::NO_EVENTS_WERE_FOUND_TO_DELETE->value,
            message_type: Admin_Message_Type::WARNING,
            tab_override: 'events',
        );
    }
}
