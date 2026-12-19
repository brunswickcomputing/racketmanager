<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player;

/**
 * Message-free codes for player validation and query failures; text lives in Player_Error_Message.
 */
enum Player_Error: string {
    case FIRST_NAME_REQUIRED        = 'player_first_name_required';
    case SURNAME_REQUIRED           = 'player_surname_required';
    case GENDER_REQUIRED            = 'player_gender_required';
    case TELEPHONE_REQUIRED         = 'player_telephone_required';
    case EMAIL_REQUIRED             = 'player_email_required';
    case EMAIL_ALREADY_USED         = 'player_email_already_used';
    case LTA_NUMBER_REQUIRED        = 'player_lta_number_required';
    case LTA_NUMBER_ALREADY_USED    = 'player_lta_number_already_used';
    case PLAYER_ID_REQUIRED         = 'player_id_required';
    case PLAYER_NOT_FOUND           = 'player_not_found_validation';
    case SEARCH_STRING_NOT_SUPPLIED = 'player_search_string_not_supplied';
}
