<?php
declare( strict_types=1 );

/**
 * Competition validation error codes.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Competition;

/**
 * Message-free codes for competition config and entry validation; text lives in Competition_Error_Presenter.
 */
enum Competition_Error: string {
    case START_TIME_MUST_BE_SPECIFIED             = 'start_time_must_be_specified';
    case COURTS_AVAILABLE_REQUIRED                = 'you_must_specify_the_number_of_courts_available';
    case TIME_INCREMENT_MUST_BE_SPECIFIED         = 'time_increment_must_be_specified';
    case NAME_MUST_BE_SPECIFIED                   = 'name_must_be_specified';
    case SPORT_MUST_BE_SPECIFIED                  = 'sport_must_be_specified';
    case COMPETITION_TYPE_NOT_SPECIFIED           = 'competition_type_not_specified';
    case COMPETITION_TYPE_NOT_VALID               = 'competition_type_not_valid';
    case TYPE_MUST_BE_SPECIFIED                   = 'type_must_be_specified';
    case ENTRY_TYPE_MUST_BE_SPECIFIED             = 'entry_type_must_be_specified';
    case AGE_GROUP_NOT_SPECIFIED                  = 'age_group_not_specified';
    case AGE_GROUP_NOT_VALID                      = 'age_group_not_valid';
    case GRADE_MUST_BE_SPECIFIED                  = 'grade_must_be_specified';
    case MAXIMUM_TEAMS_MUST_BE_SPECIFIED          = 'maximum_teams_must_be_specified';
    case NUMBER_OF_TEAMS_PER_CLUB_MUST_BE_SET     = 'number_of_teams_per_club_must_be_set';
    case PROMOTED_RELEGATED_REQUIRED              = 'number_of_promoted_relegated_teams_must_be_set';
    case PROMOTED_RELEGATED_EXCEEDS_TEAMS         = 'number_of_promoted_relegated_teams_must_be_at_most_number_of';
    case LOWEST_PROMOTION_POSITION_MUST_BE_SET    = 'lowest_promotion_position_must_be_set';
    case MAXIMUM_NUMBER_OF_ENTRIES_MUST_BE_SET    = 'maximum_number_of_entries_must_be_set';
    case RANKING_TYPE_MUST_BE_SET                 = 'ranking_type_must_be_set';
    case POINT_RULE_MUST_BE_SET                   = 'point_rule_must_be_set';
    case SCORING_METHOD_MUST_BE_SET               = 'scoring_method_must_be_set';
    case NUMBER_OF_SETS_MUST_BE_SET               = 'number_of_sets_must_be_set';
    case NUMBER_OF_RUBBERS_MUST_BE_SET            = 'number_of_rubbers_must_be_set';
    case MATCH_DATE_OPTION_MUST_BE_SET            = 'match_date_option_must_be_set';
    case FIXTURE_TYPES_MUST_BE_SET                = 'fixture_types_must_be_set';
    case ROUND_LENGTH_MUST_BE_SET                 = 'round_length_must_be_set';
    case DIFFERENCE_BETWEEN_FIXTURES_MUST_BE_SET  = 'difference_between_fixtures_must_be_set';
    case NUMBER_OF_FILLER_WEEKS_MUST_BE_SET       = 'number_of_filler_weeks_must_be_set';
    case POINT_FORMAT_MUST_BE_SET                 = 'point_format_must_be_set';
    case SECONDARY_POINT_FORMAT_MUST_BE_SET       = 'secondary_point_format_must_be_set';
    case NUMBER_OF_MATCHES_PER_PAGE_MUST_BE_SET   = 'number_of_matches_per_page_must_be_set';
    case DEFAULT_MATCH_START_TIME_MUST_BE_SET     = 'default_match_start_time_must_be_set';
    case DEFAULT_MATCH_START_TIME_HOUR_NOT_SET    = 'default_match_start_time_hour_not_set';
    case DEFAULT_MATCH_START_TIME_MINUTES_NOT_SET = 'default_match_start_time_minutes_not_set';
    case MINIMUM_WEEKDAY_START_TIME_MUST_BE_SET   = 'minimum_weekday_start_time_must_be_set';
    case MAXIMUM_WEEKDAY_START_TIME_MUST_BE_SET   = 'maximum_weekday_start_time_must_be_set';
    case WEEKDAY_MAX_START_BEFORE_MIN             = 'maximum_weekday_start_time_must_be_greater_than_minimum';
    case MINIMUM_WEEKEND_START_TIME_MUST_BE_SET   = 'minimum_weekend_start_time_must_be_set';
    case MAXIMUM_WEEKEND_START_TIME_MUST_BE_SET   = 'maximum_weekend_start_time_must_be_set';
    case WEEKEND_MAX_START_BEFORE_MIN             = 'maximum_weekend_start_time_must_be_greater_than_minimum';
    case NUMBER_OF_MATCH_DAYS_MUST_BE_SET         = 'number_of_match_days_must_be_set';
    case DATE_MUST_BE_SET                         = 'date_must_be_set';
    case UNTYPED_DATE_REQUIRED                    = 'untyped_date_required';
    case DATE_ORDER                               = 'date_order';
    case FEE_LEAD_TIME_MUST_BE_SET                = 'fee_lead_time_must_be_set';
    case AGE_LIMIT_MUST_BE_SPECIFIED              = 'age_limit_must_be_specified';
    case AGE_OFFSET_MUST_BE_SPECIFIED             = 'age_offset_must_be_specified';
    case OFFSET_MUST_BE_SPECIFIED                 = 'offset_must_be_specified';
    case PRIMARY_LEAGUE_MUST_BE_SPECIFIED         = 'primary_league_must_be_specified';
    case COMPETITION_NOT_SPECIFIED                = 'competition_not_specified';
    case COMPETITION_NOT_FOUND                    = 'competition_not_found';
    case COMPETITION_ALREADY_FOUND                = 'competition_already_found';
    case SEASON_IS_REQUIRED                       = 'season_is_required';
    case VENUE_IS_REQUIRED                        = 'venue_is_required';
    case EVENT_ALREADY_EXISTS                     = 'event_already_exists';
    case LOGIN_REQUIRED_FOR_ENTRY                 = 'you_must_be_logged_in_to_submit_an_entry';
    case COMPETITION_NOT_OPEN_FOR_ENTRIES         = 'competition_not_open_for_entries';
    case NO_SEASONS_FOUND                         = 'no_seasons_found';
    case SEASON_NOT_FOUND                         = 'season_not_found';
    case CLUB_NOT_FOUND                           = 'club_not_found';
    case LEAGUE_ID_NOT_FOUND                      = 'league_id_not_found';
    case LEAGUE_NOT_FOUND                         = 'league_not_found';
    case PLAYER_ID_REQUIRED                       = 'player_id_required';
    case PLAYER_NOT_FOUND                         = 'player_not_found';
    case YOU_MUST_SELECT_A_EVENT_TO_ENTER         = 'you_must_select_a_event_to_enter';
    case EVENTS_NOT_AVAILABLE_FOR_SEASON          = 'events_not_available_for_season';
    case NO_TEAMS_SELECTED_FOR_THIS_EVENT         = 'no_teams_selected_for_this_event';
    case TEAM_NOT_FOUND                           = 'team_not_found';
    case TEAM_ID_NOT_FOUND                        = 'team_id_not_found';
    case TEAM_IN_CONFLICTING_DIVISIONS            = 'team_is_already_registered_in_conflicting_divisions';
    case HIGHER_TEAM_WITHDRAWN                    = 'higher_team_withdrawn';
    case CAPTAIN_NOT_SELECTED                     = 'captain_not_selected';
    case CAPTAIN_ID_MUST_BE_NUMERIC               = 'captain_id_must_be_numeric';
    case TELEPHONE_NUMBER_REQUIRED                = 'telephone_number_required';
    case EMAIL_REQUIRED                           = 'email_required';
    case EMAIL_ADDRESS_IS_REQUIRED                = 'email_address_is_required';
    case EMAIL_USED_BY                            = 'email_used_by';
    case MATCH_DAY_NOT_SELECTED                   = 'match_day_not_selected';
    case MATCH_DAY_NOT_VALID_FOR_EVENT            = 'match_day_not_valid_for_event';
    case MATCH_TIME_NOT_SELECTED                  = 'match_time_not_selected';
    case MATCH_TIME_LESS_THAN_EARLIEST_START      = 'match_time_less_than_earliest_start';
    case MATCH_TIME_GREATER_THAN_LATEST_START     = 'match_time_greater_than_latest_start';
    case NOT_ENOUGH_COURTS                        = 'not_enough_courts';
    case INVALID_TIME                             = 'invalid_time';
    case MATCH_OVERLAP                            = 'match_overlap';
    case ONLY_HIGHEST_TEAMS_AT_WEEKEND            = 'only_the_highest_numbered_team_s_can_play_at_the_weekend';
    case WEEKEND_GAMES_WITH_FREE_WEEKDAY          = 'weekend_games_not_allowed_when_free_weekday_slots';
    case YOU_MUST_AGREE_TO_THE_RULES              = 'you_must_agree_to_the_rules';
    case EVENT_ID_NOT_FOUND                       = 'event_id_not_found';
    case EVENT_NOT_FOUND                          = 'event_not_found';
}
