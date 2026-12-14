<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Commands;

use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

/**
 * Handler for validating/submitting tournament partner requests.
 */
class Submit_Tournament_Partner_Handler {
    /**
     * Creates the handler.
     *
     * @param Competition_Entry_Service_Interface $competition_entry_service Competition entry service.
     */
    public function __construct(
        private readonly Competition_Entry_Service_Interface $competition_entry_service
    ) {
    }

    /**
     * Handle tournament partner validation/submission.
     *
     * @param Submit_Tournament_Partner_Command $command Partner command.
     * @return bool
     * @throws Validation_Failed_Exception When validation fails.
     */
    public function handle( Submit_Tournament_Partner_Command $command ): mixed {
        return $this->competition_entry_service->validate_tournament_partner( $command->to_request_dto() );
    }
}
