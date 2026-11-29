<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Login\Queries;

use Racketmanager\Application\Login\DTOs\Password_Reset_Form_Result;
use Racketmanager\Application\Auth\Auth_Error_Lookup;
use function __;

/**
 * Handles requests for rendering the password reset form.
 *
 * Validates that the reset login and key are present, resolves any supplied
 * authentication error codes into displayable messages, and returns either an
 * invalid-link response or a template result populated with the reset form data.
 */
class Get_Password_Reset_Form_Handler {
    /**
     * Handles a password reset form query and returns the rendered reset form result.
     *
     * Validates the reset link parameters, resolves any provided error codes into
     * displayable messages, and prepares the template variables required to render
     * the password reset form.
     *
     * @param Get_Password_Reset_Form_Query $query Password reset form query containing login, key, display, and error data.
     *
     * @return Password_Reset_Form_Result Password reset form result containing either an error message or the rendered form template.
     */
    public function handle( Get_Password_Reset_Form_Query $query ): Password_Reset_Form_Result {
        if ( empty( $query->login ) || empty( $query->key ) ) {
            return Password_Reset_Form_Result::html(
                __( 'Invalid password reset link.', 'racketmanager' )
            );
        }

        $errors      = [];
        $error_codes = [];
        if ( ! empty( $query->error ) ) {
            $error_codes = explode( ',', $query->error );
            foreach ( $error_codes as $code ) {
                $errors[] = Auth_Error_Lookup::message( trim( $code ) );
            }
        }

        $vars = [
            'show_title'  => $query->show_title,
            'login'       => $query->login,
            'key'         => $query->key,
            'errors'      => $errors,
            'error_codes' => $error_codes,
        ];

        return Password_Reset_Form_Result::template( 'form-password-reset', $vars );
    }
}
