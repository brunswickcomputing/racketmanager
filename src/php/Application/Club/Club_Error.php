<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club;

/**
 * Message-free error codes raised by Club validation; outer layers map them to text.
 */
enum Club_Error: string {
    case NAME_REQUIRED             = 'name_required';
    case SHORTCODE_REQUIRED        = 'shortcode_required';
    case TYPE_REQUIRED             = 'type_required';
    case ADDRESS_REQUIRED          = 'address_required';
    case MATCH_SECRETARY_REQUIRED  = 'match_secretary_required';
    case MATCH_SECRETARY_NOT_FOUND = 'match_secretary_not_found';
    case TELEPHONE_REQUIRED        = 'telephone_required';
    case EMAIL_REQUIRED            = 'email_required';
    case EMAIL_ALREADY_USED        = 'email_already_used';
    case CLUB_ROLE_NOT_FOUND       = 'club_role_not_found';
    case USER_REQUIRED             = 'user_required';
    case USER_NOT_FOUND            = 'user_not_found';
    case CLUB_NOT_FOUND            = 'club_not_found';
}
