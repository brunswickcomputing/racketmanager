<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Commands;

use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Domain\DTO\Tournament\Tournament_Entry_Response_DTO;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

/**
 * Handler for executing tournament entries.
 */
readonly class Submit_Tournament_Entry_Handler {
    /**
     * Creates the handler.
     *
     * @param Competition_Entry_Service_Interface $competition_entry_service Competition entry service.
     */
    public function __construct(
        private Competition_Entry_Service_Interface $competition_entry_service
    ) {
    }

    /**
     * Handle the tournament entry submission.
     *
     * @param Submit_Tournament_Entry_Command $command Entry command.
     * @return Tournament_Entry_Response_DTO
     * @throws Validation_Failed_Exception When validation fails.
     */
    public function handle( Submit_Tournament_Entry_Command $command ): mixed {
        return $this->competition_entry_service->request_tournament_entry( $command->to_request_dto() );
    }
}
