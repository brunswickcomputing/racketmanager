<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Common;

/**
 * Message-free codes for query handler failures; text lives in Query_Error_Presenter.
 */
enum Query_Error: string {
    case TOURNAMENT_NOT_FOUND               = 'tournament_not_found';
    case TOURNAMENT_ID_NOT_FOUND            = 'tournament_id_not_found';
    case SEASON_NOT_FOUND_FOR_COMPETITION   = 'season_not_found_for_competition';
    case SEASON_NOT_FOUND                   = 'season_not_found';
    case COMPETITION_NOT_FOUND              = 'competition_not_found';
    case FIXTURE_NOT_FOUND                  = 'fixture_not_found';
    case CLUB_NOT_FOUND                     = 'club_not_found';
    case NO_SEASON_SPECIFIED                = 'no_season_specified';
    case USER_NOT_AUTHORISED_FOR_CLUB_ENTRY = 'user_not_authorised_for_club_entry';
    case NO_CLUB_SPECIFIED                  = 'no_club_specified';
    case INVALID_COMPETITION_TYPE           = 'invalid_competition_type';
    case COMPETITION_TYPE_NOT_SET           = 'competition_type_not_set';
    case NO_SEASONS_FOUND_FOR_COMPETITION   = 'no_seasons_found_for_competition';
    case PLAYER_NOT_FOUND                   = 'player_not_found';
    case EVENT_NOT_FOUND                    = 'event_not_found';
    case EVENT_NOT_FOUND_FOR_COMPETITION    = 'event_not_found_for_competition';
    case LEAGUE_NOT_FOUND                   = 'league_not_found';
    case NO_EVENT_ID_SUPPLIED               = 'no_event_id_supplied';
    case NO_TEAM_ID_FOUND                   = 'no_team_id_found';
    case NO_TEAM_ID_SUPPLIED                = 'no_team_id_supplied';
    case CLUB_ID_NOT_SUPPLIED               = 'club_id_not_supplied';
    case SEASON_NOT_FOUND_FOR_EVENT         = 'season_not_found_for_event';
    case TEAM_NOT_FOUND                     = 'team_not_found';
    case TEAM_NOT_FOUND_IN_LEAGUE           = 'team_not_found_in_league';
    case INVOICE_NOT_FOR_CLUB               = 'invoice_not_for_club';
    case MATCH_ID_NOT_FOUND                 = 'match_id_not_found';
    case MATCH_NOT_FOUND                    = 'match_not_found';
    case INVOICE_NOT_FOUND                  = 'invoice_not_found';
    case LOGIN_REQUIRED_FAVOURITES          = 'login_required_favourites';
    case NO_CLUBS_FOUND                     = 'no_clubs_found';
    case NO_EVENTS_FOUND                    = 'no_events_found';
    case LOGIN_REQUIRED_MEMBERSHIPS         = 'login_required_memberships';
    case LOGIN_REQUIRED_MESSAGE             = 'login_required_message';
    case MESSAGE_NOT_FOUND                  = 'message_not_found';
    case NOT_AUTHORISED_MESSAGE             = 'not_authorised_message';
    case MATCH_ID_NOT_SUPPLIED              = 'match_id_not_supplied';
    case RESULT_CONFIRM_OR_CHALLENGE        = 'result_confirm_or_challenge';
    case CHALLENGE_REASON_REQUIRED          = 'challenge_reason_required';
    case INVALID_OPTION_SELECTED            = 'invalid_option_selected';
    case REQUEST_PROBLEM                    = 'request_problem';
    case ACTION_LINK_EXPIRED                = 'action_link_expired';
}
