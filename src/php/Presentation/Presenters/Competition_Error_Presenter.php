<?php
declare( strict_types=1 );

/**
 * Maps competition validation error codes to localised messages.
 *
 * @package RacketManager
 * @subpackage Presentation
 */

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Infrastructure\Wordpress\Messages\Match_Day_Lookup;
use Racketmanager\Application\Competition\Competition_Error;

/**
 * Presenter holding the user-visible text for Competition_Error codes.
 */
final class Competition_Error_Presenter {
    /**
     * Localised message for a code string; unknown codes are returned unchanged.
     *
     * @param string $error_code Error code.
     * @param array  $context    Scalar context values for placeholders.
     *
     * @return string
     */
    public static function message( string $error_code, array $context = [] ): string {
        $error = Competition_Error::tryFrom( $error_code );
        return null === $error ? $error_code : self::message_for( $error, $context );
    }

    /**
     * Localised message for an error (exhaustive).
     *
     * @param Competition_Error $error   Error case.
     * @param array             $context Scalar context values for placeholders.
     *
     * @return string
     */
    public static function message_for( Competition_Error $error, array $context = [] ): string {
        return match ( $error ) {
            Competition_Error::START_TIME_MUST_BE_SPECIFIED => __( 'Start time must be specified', 'racketmanager' ),
            Competition_Error::COURTS_AVAILABLE_REQUIRED => __( 'You must specify the number of courts available', 'racketmanager' ),
            Competition_Error::TIME_INCREMENT_MUST_BE_SPECIFIED => __( 'Time increment must be specified', 'racketmanager' ),
            Competition_Error::NAME_MUST_BE_SPECIFIED => __( 'Name must be specified', 'racketmanager' ),
            Competition_Error::SPORT_MUST_BE_SPECIFIED => __( 'Sport must be specified', 'racketmanager' ),
            Competition_Error::COMPETITION_TYPE_NOT_SPECIFIED => __( 'Competition type not specified', 'racketmanager' ),
            Competition_Error::COMPETITION_TYPE_NOT_VALID => __( 'Competition type not valid', 'racketmanager' ),
            Competition_Error::TYPE_MUST_BE_SPECIFIED => __( 'Type must be specified', 'racketmanager' ),
            Competition_Error::ENTRY_TYPE_MUST_BE_SPECIFIED => __( 'Entry type must be specified', 'racketmanager' ),
            Competition_Error::AGE_GROUP_NOT_SPECIFIED => __( 'Age group not specified', 'racketmanager' ),
            Competition_Error::AGE_GROUP_NOT_VALID => __( 'Age group not valid', 'racketmanager' ),
            Competition_Error::GRADE_MUST_BE_SPECIFIED => __( 'Grade must be specified', 'racketmanager' ),
            Competition_Error::MAXIMUM_TEAMS_MUST_BE_SPECIFIED => __( 'Maximum teams must be specified', 'racketmanager' ),
            Competition_Error::NUMBER_OF_TEAMS_PER_CLUB_MUST_BE_SET => __( 'Number of teams per club must be set', 'racketmanager' ),
            Competition_Error::PROMOTED_RELEGATED_REQUIRED => __( 'Number of promoted/relegated teams must be set', 'racketmanager' ),
            Competition_Error::PROMOTED_RELEGATED_EXCEEDS_TEAMS => __( 'Number of promoted/relegated teams must be at most number of teams per club', 'racketmanager' ),
            Competition_Error::LOWEST_PROMOTION_POSITION_MUST_BE_SET => __( 'Lowest promotion position must be set', 'racketmanager' ),
            Competition_Error::MAXIMUM_NUMBER_OF_ENTRIES_MUST_BE_SET => __( 'Maximum number of entries must be set', 'racketmanager' ),
            Competition_Error::RANKING_TYPE_MUST_BE_SET => __( 'Ranking type must be set', 'racketmanager' ),
            Competition_Error::POINT_RULE_MUST_BE_SET => __( 'Point rule must be set', 'racketmanager' ),
            Competition_Error::SCORING_METHOD_MUST_BE_SET => __( 'Scoring method must be set', 'racketmanager' ),
            Competition_Error::NUMBER_OF_SETS_MUST_BE_SET => __( 'Number of sets must be set', 'racketmanager' ),
            Competition_Error::NUMBER_OF_RUBBERS_MUST_BE_SET => __( 'Number of rubbers must be set', 'racketmanager' ),
            Competition_Error::MATCH_DATE_OPTION_MUST_BE_SET => __( 'Match date option must be set', 'racketmanager' ),
            Competition_Error::FIXTURE_TYPES_MUST_BE_SET => __( 'Fixture types must be set', 'racketmanager' ),
            Competition_Error::ROUND_LENGTH_MUST_BE_SET => __( 'Round length must be set', 'racketmanager' ),
            Competition_Error::DIFFERENCE_BETWEEN_FIXTURES_MUST_BE_SET => __( 'Difference between fixtures must be set', 'racketmanager' ),
            Competition_Error::NUMBER_OF_FILLER_WEEKS_MUST_BE_SET => __( 'Number of filler weeks must be set', 'racketmanager' ),
            Competition_Error::POINT_FORMAT_MUST_BE_SET => __( 'Point format must be set', 'racketmanager' ),
            Competition_Error::SECONDARY_POINT_FORMAT_MUST_BE_SET => __( 'Secondary point format must be set', 'racketmanager' ),
            Competition_Error::NUMBER_OF_MATCHES_PER_PAGE_MUST_BE_SET => __( 'Number of matches per page must be set', 'racketmanager' ),
            Competition_Error::DEFAULT_MATCH_START_TIME_MUST_BE_SET => __( 'Default match start time must be set', 'racketmanager' ),
            Competition_Error::DEFAULT_MATCH_START_TIME_HOUR_NOT_SET => __( 'Default match start time hour not set', 'racketmanager' ),
            Competition_Error::DEFAULT_MATCH_START_TIME_MINUTES_NOT_SET => __( 'Default match start time minutes not set', 'racketmanager' ),
            Competition_Error::MINIMUM_WEEKDAY_START_TIME_MUST_BE_SET => __( 'Minimum weekday start time must be set', 'racketmanager' ),
            Competition_Error::MAXIMUM_WEEKDAY_START_TIME_MUST_BE_SET => __( 'Maximum weekday start time must be set', 'racketmanager' ),
            Competition_Error::WEEKDAY_MAX_START_BEFORE_MIN => __( 'Maximum weekday start time must be greater than minimum', 'racketmanager' ),
            Competition_Error::MINIMUM_WEEKEND_START_TIME_MUST_BE_SET => __( 'Minimum weekend start time must be set', 'racketmanager' ),
            Competition_Error::MAXIMUM_WEEKEND_START_TIME_MUST_BE_SET => __( 'Maximum weekend start time must be set', 'racketmanager' ),
            Competition_Error::WEEKEND_MAX_START_BEFORE_MIN => __( 'Maximum weekend start time must be greater than minimum', 'racketmanager' ),
            Competition_Error::NUMBER_OF_MATCH_DAYS_MUST_BE_SET => __( 'Number of match days must be set', 'racketmanager' ),
            Competition_Error::DATE_MUST_BE_SET => ucfirst( (string) ( $context['type'] ?? '' ) ) . ' ' . __( 'date must be set', 'racketmanager' ),
            Competition_Error::UNTYPED_DATE_REQUIRED => __( 'Date must be set', 'racketmanager' ),
            Competition_Error::DATE_ORDER => sprintf(
                /* translators: %1$s is the current date type, %2$s is the previous date type. */
                __( '%1$s date must be after %2$s date', 'racketmanager' ),
                (string) ( $context['type'] ?? '' ),
                (string) ( $context['prev_type'] ?? '' )
            ),
            Competition_Error::FEE_LEAD_TIME_MUST_BE_SET => __( 'Fee lead time must be set', 'racketmanager' ),
            Competition_Error::AGE_LIMIT_MUST_BE_SPECIFIED => __( 'Age limit must be specified', 'racketmanager' ),
            Competition_Error::AGE_OFFSET_MUST_BE_SPECIFIED => __( 'Age offset must be specified', 'racketmanager' ),
            Competition_Error::OFFSET_MUST_BE_SPECIFIED => __( 'Offset must be specified', 'racketmanager' ),
            Competition_Error::PRIMARY_LEAGUE_MUST_BE_SPECIFIED => __( 'Primary league must be specified', 'racketmanager' ),
            Competition_Error::COMPETITION_NOT_SPECIFIED => __( 'Competition not specified', 'racketmanager' ),
            Competition_Error::COMPETITION_NOT_FOUND => __( 'Competition not found', 'racketmanager' ),
            Competition_Error::COMPETITION_ALREADY_FOUND => __( 'Competition already found', 'racketmanager' ),
            Competition_Error::SEASON_IS_REQUIRED => __( 'Season is required', 'racketmanager' ),
            Competition_Error::VENUE_IS_REQUIRED => __( 'Venue is required', 'racketmanager' ),
            Competition_Error::EVENT_ALREADY_EXISTS => __( 'Event already exists', 'racketmanager' ),
            Competition_Error::LOGIN_REQUIRED_FOR_ENTRY => __( 'You must be logged in to submit an entry', 'racketmanager' ),
            Competition_Error::COMPETITION_NOT_OPEN_FOR_ENTRIES => __( 'Competition not open for entries', 'racketmanager' ),
            Competition_Error::NO_SEASONS_FOUND => __( 'No seasons found', 'racketmanager' ),
            Competition_Error::SEASON_NOT_FOUND => __( 'Season not found', 'racketmanager' ),
            Competition_Error::CLUB_NOT_FOUND => __( 'Club not found', 'racketmanager' ),
            Competition_Error::LEAGUE_ID_NOT_FOUND => __( 'League id not found', 'racketmanager' ),
            Competition_Error::LEAGUE_NOT_FOUND => __( 'League not found', 'racketmanager' ),
            Competition_Error::PLAYER_ID_REQUIRED => __( 'Player id required', 'racketmanager' ),
            Competition_Error::PLAYER_NOT_FOUND => __( 'Player not found', 'racketmanager' ),
            Competition_Error::YOU_MUST_SELECT_A_EVENT_TO_ENTER => __( 'You must select a event to enter', 'racketmanager' ),
            Competition_Error::EVENTS_NOT_AVAILABLE_FOR_SEASON => __( 'One or more selected events are not available for this season', 'racketmanager' ),
            Competition_Error::NO_TEAMS_SELECTED_FOR_THIS_EVENT => __( 'No teams selected for this event', 'racketmanager' ),
            Competition_Error::TEAM_NOT_FOUND => __( 'Team not found', 'racketmanager' ),
            Competition_Error::TEAM_ID_NOT_FOUND => __( 'Team id not found', 'racketmanager' ),
            Competition_Error::TEAM_IN_CONFLICTING_DIVISIONS => __( 'Team is already registered in conflicting divisions', 'racketmanager' ),
            Competition_Error::HIGHER_TEAM_WITHDRAWN => __( 'A higher ranked team cannot be withdrawn if there are still active lower ranked teams', 'racketmanager' ),
            Competition_Error::CAPTAIN_NOT_SELECTED => __( 'Captain not selected', 'racketmanager' ),
            Competition_Error::CAPTAIN_ID_MUST_BE_NUMERIC => __( 'Captain ID must be numeric', 'racketmanager' ),
            Competition_Error::TELEPHONE_NUMBER_REQUIRED => __( 'Telephone number required', 'racketmanager' ),
            Competition_Error::EMAIL_REQUIRED => __( 'Email required', 'racketmanager' ),
            Competition_Error::EMAIL_ADDRESS_IS_REQUIRED => __( 'Email address is required', 'racketmanager' ),
            Competition_Error::EMAIL_USED_BY => sprintf(
                /* translators: %s is the name of the player using the email address. */
                __( 'Email address already used by %s', 'racketmanager' ),
                (string) ( $context['name'] ?? '' )
            ),
            Competition_Error::MATCH_DAY_NOT_SELECTED => __( 'Match day not selected', 'racketmanager' ),
            Competition_Error::MATCH_DAY_NOT_VALID_FOR_EVENT => __( 'Match day not valid for event', 'racketmanager' ),
            Competition_Error::MATCH_TIME_NOT_SELECTED => __( 'Match time not selected', 'racketmanager' ),
            Competition_Error::MATCH_TIME_LESS_THAN_EARLIEST_START => __( 'Match time less than earliest start', 'racketmanager' ),
            Competition_Error::MATCH_TIME_GREATER_THAN_LATEST_START => __( 'Match time greater than latest start', 'racketmanager' ),
            Competition_Error::NOT_ENOUGH_COURTS => sprintf(
                /* translators: %1$s is the match day, %2$s the match time, %3$s the number of courts needed. */
                __( 'There are not enough courts available for %1$s at %2$s. You need %3$s courts.', 'racketmanager' ),
                Match_Day_Lookup::label( (string) ( $context['match_day'] ?? '' ) ),
                (string) ( $context['match_time'] ?? '' ),
                (string) ( $context['courts_needed'] ?? '' )
            ),
            Competition_Error::INVALID_TIME => __( 'Invalid time', 'racketmanager' ),
            Competition_Error::MATCH_OVERLAP => __( 'Match overlap', 'racketmanager' ),
            Competition_Error::ONLY_HIGHEST_TEAMS_AT_WEEKEND => __( 'Only the highest numbered team(s) can play at the weekend', 'racketmanager' ),
            Competition_Error::WEEKEND_GAMES_WITH_FREE_WEEKDAY => __( 'Weekend games not allowed when free weekday slots', 'racketmanager' ),
            Competition_Error::YOU_MUST_AGREE_TO_THE_RULES => __( 'You must agree to the rules', 'racketmanager' ),
            Competition_Error::EVENT_ID_NOT_FOUND => __( 'Event id not found', 'racketmanager' ),
            Competition_Error::EVENT_NOT_FOUND => __( 'Event not found', 'racketmanager' ),
        };
    }
}
