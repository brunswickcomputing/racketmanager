<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Commands;

use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Throwable;
use Racketmanager\Domain\Shared\Not_Permitted_Exception;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

/**
 * Handler for executing cup competition entries.
 */
readonly class Submit_Cup_Entry_Handler {
    /**
     * Creates an instance with the required competition entry service and club entry authority.
     *
     * @param Competition_Entry_Service_Interface $competition_entry_service Handles competition entry operations.
     * @param Submit_Club_Entry_Authorizer        $club_entry_authorizer Authorizes club entry submissions.
     *
     * @return void
     */
    public function __construct(
        private Competition_Entry_Service_Interface $competition_entry_service,
        private Submit_Club_Entry_Authorizer $club_entry_authorizer
    ) {
    }

    /**
     * Handles a cup entry submission command.
     *
     * Checks club entry authorisation before submitting the cup entry request, returning the authorisation error without calling the entry service when access is denied.
     *
     * @param Submit_Cup_Entry_Command $command Cup entry submission command.
     *
     * @return bool True on successful submission.
     * @throws Not_Permitted_Exception When the user is not authorised for the club.
     * @throws Validation_Failed_Exception When the entry fails validation.
     * @throws Throwable If authorization checking, request DTO creation, or cup entry submission fails.
     */
    public function handle( Submit_Cup_Entry_Command $command ): bool {
        $this->club_entry_authorizer->check( $command->club_id, $command->user_id, $command->is_admin, 'cup' );
        return $this->competition_entry_service->request_cup_entry( $command->to_request_dto() );
    }
}
