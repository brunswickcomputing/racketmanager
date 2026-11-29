<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Login\Queries;

use Racketmanager\Application\Login\DTOs\Member_Account_Form_Result;
use Racketmanager\Repositories\Interfaces\User_Repository_Interface;
use Racketmanager\Application\Common\Email_Opt_In_Lookup;
use function __;

/**
 * Handles requests to display the member account form.
 *
 * Validates that the current request is associated with a signed-in user,
 * retrieves the matching user account, loads available email opt-in choices,
 * and returns the appropriate form rendering result.
 */
readonly class Get_Member_Account_Form_Handler {
    /**
     * Initialises the service with the user repository dependency.
     *
     * @param User_Repository_Interface $user_repository Repository used for user data operations.
     *
     * @return void
     */
    public function __construct(
        private User_Repository_Interface $user_repository
    ) {}

    /**
     * Handles the member account form query and returns the appropriate form result.
     *
     * @param Get_Member_Account_Form_Query $query Query containing authentication state and user identifier.
     *
     * @return Member_Account_Form_Result Result containing either an access message or the member account form template data.
     */
    public function handle( Get_Member_Account_Form_Query $query ): Member_Account_Form_Result {
        if ( ! $query->is_logged_in || ! $query->user_id ) {
            return Member_Account_Form_Result::html(
                __( 'You must be signed in to access this page', 'racketmanager' )
            );
        }

        $user = $this->user_repository->find( $query->user_id );

        $opt_in_choices = Email_Opt_In_Lookup::all();

        return Member_Account_Form_Result::template(
            'form-member-account',
            [
                'user'           => $user,
                'opt_in_choices' => $opt_in_choices,
            ],
        );
    }
}
