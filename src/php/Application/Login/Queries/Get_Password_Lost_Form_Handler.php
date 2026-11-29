<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Login\Queries;

use Racketmanager\Application\Login\DTOs\Password_Lost_Form_Result;
use Racketmanager\Application\Auth\Auth_Error_Lookup;
use function __;

/**
 * Handles requests for the lost password form.
 *
 * Produces a response for users who are already signed in, translates supplied
 * authentication error codes into messages, and prepares template data for
 * rendering the lost password form or confirmation state.
 */
class Get_Password_Lost_Form_Handler {
    /**
     * Handles a lost password form query and returns the appropriate form result.
     *
     * @param Get_Password_Lost_Form_Query $query Lost password form query data, including login state, errors, title visibility, and confirmation status.
     *
     * @return Password_Lost_Form_Result Rendered lost password form result or signed-in message.
     */
    public function handle( Get_Password_Lost_Form_Query $query ): Password_Lost_Form_Result {
        if ( $query->is_logged_in ) {
            return Password_Lost_Form_Result::html(
                __( 'You are already signed in', 'racketmanager' )
            );
        }

        $errors      = [];
        $error_codes = [];
        if ( ! empty( $query->errors ) ) {
            $error_codes = explode( ',', $query->errors );
            foreach ( $error_codes as $code ) {
                $errors[] = Auth_Error_Lookup::message( trim( $code ) );
            }
        }

        $vars = [
            'show_title'         => $query->show_title,
            'errors'             => $errors,
            'error_codes'        => $error_codes,
            'lost_password_sent' => 'confirm' === $query->checkemail,
        ];

        return Password_Lost_Form_Result::template( 'form-password-lost', $vars );
    }
}
