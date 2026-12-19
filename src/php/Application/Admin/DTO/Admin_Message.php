<?php
/**
 * Admin action outcome message codes.
 *
 * @package RacketManager
 * @subpackage Application/Admin
 */

declare( strict_types=1 );

namespace Racketmanager\Application\Admin\DTO;

/**
 * Codes for admin action outcomes; text is mapped in the presentation layer.
 */
enum Admin_Message: string {
    case TEAM_ADDED                                    = 'team_added';
    case TEAM_UPDATED                                  = 'team_updated';
    case TEAM_DETAILS_UNCHANGED                        = 'team_details_unchanged';
    case NO_TEAMS_SELECTED                             = 'no_teams_selected';
    case SEASON_ADDED_TO_COMPETITION                   = 'season_added_to_competition';
    case INVALID_COMPETITION_ID                        = 'invalid_competition_id';
    case COMPETITION_UPDATED                           = 'competition_updated';
    case NO_UPDATES                                    = 'no_updates';
    case ERROR_WITH_COMPETITION_DETAILS                = 'error_with_competition_details';
    case NO_EVENTS_WERE_FOUND_TO_DELETE                = 'no_events_were_found_to_delete';
    case SEASON_NOT_FOUND                              = 'season_not_found';
    case MATCH_DATES_UPDATED                           = 'match_dates_updated';
    case LEAGUE_RATINGS_SET                            = 'league_ratings_set';
    case RESULT_CHECK_NOT_FOUND                        = 'result_check_not_found';
    case ROLE_ADDED                                    = 'role_added';
    case UNABLE_TO_ADD_ROLE                            = 'unable_to_add_role';
    case NO_ROLES_SELECTED                             = 'no_roles_selected';
    case CLUB_ADDED                                    = 'club_added';
    case CLUB_NOT_FOUND                                = 'club_not_found';
    case NO_CLUBS_SELECTED                             = 'no_clubs_selected';
    case PLAYER_RATINGS_CALCULATION_SCHEDULED          = 'player_ratings_calculation_scheduled';
    case PLAYER_RATINGS_CALCULATION_ALREADY_SCHEDULED  = 'player_ratings_calculation_already_scheduled';
    case ERROR_SCHEDULING_PLAYER_RATINGS_CALCULATION   = 'error_scheduling_player_ratings_calculation';
    case INVALID_TEAM_ID                               = 'invalid_team_id';
    case TEAM_RANKING_SAVED                            = 'team_ranking_saved';
    case STANDINGS_TABLE_UPDATED                       = 'standings_table_updated';
    case ERROR_WITH_PLAYER_DETAILS                     = 'error_with_player_details';
    case NO_PLAYERS_SELECTED                           = 'no_players_selected';
    case PLAYER_RATINGS_SCHEDULED                      = 'player_ratings_scheduled';
    case UPDATED                                       = 'updated';
    case NO_SEASON_SET                                 = 'no_season_set';
    case NO_EVENT_SET                                  = 'no_event_set';
    case PROMOTION_AND_RELEGATION_HAS_ALREADY_OCCURRED = 'promotion_and_relegation_has_already_occurred';
    case PROMOTION_AND_RELEGATION_ACTIONED             = 'promotion_and_relegation_actioned';
    case ERROR_WITH_PROMOTION_AND_RELEGATION           = 'error_with_promotion_and_relegation';
    case NO_TEAMS_TO_ADD                               = 'no_teams_to_add';
    case NO_LEAGUES_SCHEDULED_NONE                     = 'no_leagues_scheduled_none';
    case MATCHES_GENERATED_ALL                         = 'matches_generated_all';
    case ITEM_DELETED                                  = 'item_deleted';
    case ITEM_DELETE_FAILED                            = 'item_delete_failed';
    case ITEM_WITHDRAWN                                = 'item_withdrawn';
    case ITEM_ADDED                                    = 'item_added';
    case ITEM_NOT_ADDED                                = 'item_not_added';
    case ROLE_DELETED                                  = 'role_deleted';
    case PLAYER_REGISTERED_TO_CLUB                     = 'player_registered_to_club';
    case PLAYER_REMOVED_FROM_CLUB                      = 'player_removed_from_club';
    case CLUB_UPDATED                                  = 'club_updated';
    case CLUB_DETAILS_UNCHANGED                        = 'club_details_unchanged';
    case UNABLE_TO_ADD_CLUB                            = 'unable_to_add_club';
    case UNABLE_TO_UPDATE_CLUB                         = 'unable_to_update_club';
    case EVENT_DELETED                                 = 'event_deleted';
    case RESULT_CHECKS_APPROVED                        = 'result_checks_approved';
    case RESULT_CHECKS_HANDLED                         = 'result_checks_handled';
    case RESULT_CHECKS_DELETED                         = 'result_checks_deleted';
    case RESULT_CHECK_MISSING                          = 'result_check_missing';
    case MATCH_DELETED                                 = 'match_deleted';
    case MATCH_RESULTS_UPDATED                         = 'match_results_updated';
    case MATCHES_UPDATED_BEFORE_ERROR                  = 'matches_updated_before_error';
    case ERROR_SAVING_RESULTS                          = 'error_saving_results';
    case MATCHES_ALREADY_EXIST                         = 'matches_already_exist';
    case INVALID_MATCH_DATE_FORMAT                     = 'invalid_match_date_format';
    case MATCH_ROW_ERROR                               = 'match_row_error';
    case MATCHES_ADDED                                 = 'matches_added';
    case MATCHES_UPDATED                               = 'matches_updated';
    case NO_LEAGUES_SCHEDULED                          = 'no_leagues_scheduled';
    case MATCHES_GENERATED                             = 'matches_generated';
    case INVALID_COMPETITION_OR_SEASON                 = 'invalid_competition_or_season';
    case INVALID_ENTRY_EVENTS                          = 'invalid_entry_events';
    case ERRORS_FOUND                                  = 'errors_found';
    case INVALID_FIELD                                 = 'invalid_field';
    case SEASON_UPDATED                                = 'season_updated';
    case INVALID_ENTRY_EVENTS_FORMAT                   = 'invalid_entry_events_format';
    case ENTRY_EVENTS_NOT_AVAILABLE                    = 'entry_events_not_available';
    case MATCH_DATE_MISSING_FOR_ROUND                  = 'match_date_missing_for_round';
    case MATCH_DATE_AFTER_NEXT_ROUND                   = 'match_date_after_next_round';

    /**
     * @param array<string, scalar|null> $context Scalar values for placeholders.
     */
    public function item( array $context = array() ): Admin_Message_Item {
        return new Admin_Message_Item( $this, $context );
    }
}
