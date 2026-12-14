<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Commands;

use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Throwable;
use Racketmanager\Domain\Shared\Not_Permitted_Exception;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

/**
 * Handler for executing league competition entries.
 */
readonly class Submit_League_Entry_Handler {
    /**
     * Creates a new instance with the competition entry service and club entry authority.
     *
     * @param Competition_Entry_Service_Interface $competition_entry_service Service used to manage competition entries.
     * @param Submit_Club_Entry_Authorizer        $club_entry_authorizer Authorizer used to validate club entry submissions.
     *
     * @return void
     */
    public function __construct(
        private Competition_Entry_Service_Interface $competition_entry_service,
        private Submit_Club_Entry_Authorizer $club_entry_authorizer
    ) {
    }

    /**
     * Handles a league entry submission command.
     *
     * Returns an authorisation error when the club entry check fails; otherwise, delegates the league entry request to the competition entry service.
     *
     * @param Submit_League_Entry_Command $command Command containing the club, user, admin status, and entry request data.
     *
     * @return bool True on successful submission.
     * @throws Not_Permitted_Exception When the user is not authorised for the club.
     * @throws Validation_Failed_Exception When the entry fails validation.
     *
     * @throws Throwable If authorization checking, request DTO creation, or league entry processing fails.
     */
    public function handle( Submit_League_Entry_Command $command ): bool {
        $this->club_entry_authorizer->check( $command->club_id, $command->user_id, $command->is_admin, 'league' );
        return $this->competition_entry_service->request_league_entry( $command->to_request_dto() );
    }
}
