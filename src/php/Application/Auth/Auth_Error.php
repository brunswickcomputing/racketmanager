<?php
declare( strict_types=1 );

/**
 * Authentication error and notice codes.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Auth;

/**
 * Message-free codes for authentication and account form errors; text lives in Auth_Error_Presenter.
 */
enum Auth_Error: string {
    case EMPTY_PASSWORD           = 'empty_password';
    case INCORRECT_PASSWORD       = 'incorrect_password';
    case EMAIL                    = 'email';
    case EMAIL_EXISTS             = 'email_exists';
    case CLOSED                   = 'closed';
    case CAPTCHA                  = 'captcha';
    case EMPTY_USERNAME           = 'empty_username';
    case INVALID_EMAIL            = 'invalid_email';
    case INVALIDCOMBO             = 'invalidcombo';
    case INVALID_USERNAME         = 'invalid_username';
    case EXPIREDKEY               = 'expiredkey';
    case INVALIDKEY               = 'invalidkey';
    case PASSWORD_RESET_MISMATCH  = 'password_reset_mismatch';
    case PASSWORD_RESET_EMPTY     = 'password_reset_empty';
    case FIRSTNAME_FIELD_EMPTY    = 'firstname_field_empty';
    case FIRST_NAME               = 'first_name';
    case LASTNAME_FIELD_EMPTY     = 'lastname_field_empty';
    case LAST_NAME                = 'last_name';
    case GENDER_FIELD_EMPTY       = 'gender_field_empty';
    case NO_UPDATES               = 'no_updates';
    case FORM_HAS_TIMEDOUT        = 'form_has_timedout';
    case BTM_FIELD_EMPTY          = 'btm_field_empty';
    case SECURITY                 = 'security';
    case REGISTRATION_NOT_ALLOWED = 'registration_not_allowed';
    case SIGN_IN_REQUIRED         = 'sign_in_required';
    case ALREADY_SIGNED_IN        = 'already_signed_in';
    case INVALID_RESET_LINK       = 'invalid_reset_link';
}
