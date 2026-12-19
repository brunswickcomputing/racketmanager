<?php
declare( strict_types=1 );

/**
 * Tournament entry validation error codes.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Tournament;

/**
 * Message-free codes for tournament entry validation; text lives in Tournament_Error_Presenter.
 */
enum Tournament_Error: string {
    case MUST_BE_LOGGED_IN_TO_ENTER = 'must_be_logged_in_to_enter';
    case CLUB_MEMBERSHIP_REQUIRED   = 'club_membership_required';
    case EVENT_REQUIRED             = 'event_required';
    case EVENTS_NOT_AVAILABLE       = 'events_not_available';
    case TOO_MANY_EVENTS            = 'too_many_events';
    case PARTNER_NO_AGE             = 'partner_no_age';
    case PARTNER_TOO_YOUNG          = 'partner_too_young';
    case PARTNER_TOO_OLD            = 'partner_too_old';
    case PARTNER_NOT_ELIGIBLE       = 'partner_not_eligible';
    case CLOSE_DATE_NOT_SET         = 'close_date_not_set';
    case NOT_OPEN_FOR_ENTRIES       = 'not_open_for_entries';
    case SEASON_REQUIRED            = 'season_required';
    case NO_SEASONS_FOUND           = 'no_seasons_found';
    case SEASON_NOT_FOUND           = 'season_not_found';
    case TELEPHONE_REQUIRED         = 'telephone_required';
    case EMAIL_REQUIRED             = 'email_required';
    case EMAIL_USED_BY              = 'email_used_by';
    case LTA_NUMBER_REQUIRED        = 'lta_number_required';
    case LTA_NUMBER_USED_BY         = 'lta_number_used_by';
    case PLAYER_ID_REQUIRED         = 'player_id_required';
    case PLAYER_NOT_FOUND           = 'player_not_found';
    case RULES_NOT_ACCEPTED         = 'rules_not_accepted';
    case EVENT_ID_NOT_FOUND         = 'event_id_not_found';
    case NAME_REQUIRED              = 'name_required';
    case COMPETITION_NOT_SPECIFIED  = 'competition_not_specified';
    case COMPETITION_NOT_FOUND      = 'competition_not_found';
    case VENUE_REQUIRED             = 'venue_required';
    case GRADE_REQUIRED             = 'grade_required';
    case NUM_ENTRIES_REQUIRED       = 'num_entries_required';
    case ENTRY_EVENTS_UNVERIFIABLE  = 'entry_events_unverifiable';
    case ENTRY_EVENT_INVALID        = 'entry_event_invalid';
    case DATE_REQUIRED              = 'date_required';
    case DATE_FORMAT_INVALID        = 'date_format_invalid';
    case DATE_NOT_AFTER_PREVIOUS    = 'date_not_after_previous';
}
