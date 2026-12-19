<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Application\Common\Query_Error;
use function __;
use function array_map;
use function is_array;
use function is_string;

/**
 * Presenter holding the user-visible text for Query_Error codes.
 */
final class Query_Error_Presenter {
    /**
     * Localised message for a code string; unknown strings are returned unchanged.
     *
     * @param string $error_code Error code.
     *
     * @return string
     */
    public static function message( string $error_code ): string {
        $error = Query_Error::tryFrom( $error_code );
        return null === $error ? $error_code : self::message_for( $error );
    }

    /**
     * Localised message for a code.
     *
     * @param Query_Error $error Error code.
     *
     * @return string
     */
    public static function message_for( Query_Error $error ): string {
        return match ( $error ) {
            Query_Error::TOURNAMENT_NOT_FOUND => __( 'Tournament not found', 'racketmanager' ),
            Query_Error::TOURNAMENT_ID_NOT_FOUND => __( 'Tournament id not found', 'racketmanager' ),
            Query_Error::SEASON_NOT_FOUND_FOR_COMPETITION => __( 'Season not found for competition', 'racketmanager' ),
            Query_Error::SEASON_NOT_FOUND => __( 'Season not found', 'racketmanager' ),
            Query_Error::COMPETITION_NOT_FOUND => __( 'Competition not found', 'racketmanager' ),
            Query_Error::FIXTURE_NOT_FOUND => __( 'Fixture not found', 'racketmanager' ),
            Query_Error::CLUB_NOT_FOUND => __( 'Club not found', 'racketmanager' ),
            Query_Error::NO_SEASON_SPECIFIED => __( 'No season specified', 'racketmanager' ),
            Query_Error::USER_NOT_AUTHORISED_FOR_CLUB_ENTRY => __( 'User not authorised for club entry for this competition', 'racketmanager' ),
            Query_Error::NO_CLUB_SPECIFIED => __( 'No club specified', 'racketmanager' ),
            Query_Error::INVALID_COMPETITION_TYPE => __( 'Invalid competition type specified', 'racketmanager' ),
            Query_Error::COMPETITION_TYPE_NOT_SET => __( 'Competition type not set', 'racketmanager' ),
            Query_Error::NO_SEASONS_FOUND_FOR_COMPETITION => __( 'No seasons found for competition', 'racketmanager' ),
            Query_Error::PLAYER_NOT_FOUND => __( 'Player not found', 'racketmanager' ),
            Query_Error::EVENT_NOT_FOUND => __( 'Event not found', 'racketmanager' ),
            Query_Error::EVENT_NOT_FOUND_FOR_COMPETITION => __( 'Event not found for competition', 'racketmanager' ),
            Query_Error::LEAGUE_NOT_FOUND => __( 'League not found', 'racketmanager' ),
            Query_Error::NO_EVENT_ID_SUPPLIED => __( 'No event id supplied', 'racketmanager' ),
            Query_Error::NO_TEAM_ID_FOUND => __( 'No team ID found', 'racketmanager' ),
            Query_Error::NO_TEAM_ID_SUPPLIED => __( 'No team id supplied', 'racketmanager' ),
            Query_Error::CLUB_ID_NOT_SUPPLIED => __( 'Club id not supplied', 'racketmanager' ),
            Query_Error::SEASON_NOT_FOUND_FOR_EVENT => __( 'Season not found for event', 'racketmanager' ),
            Query_Error::TEAM_NOT_FOUND => __( 'Team not found', 'racketmanager' ),
            Query_Error::TEAM_NOT_FOUND_IN_LEAGUE => __( 'Team not found in league', 'racketmanager' ),
            Query_Error::INVOICE_NOT_FOR_CLUB => __( 'Invoice not for this club', 'racketmanager' ),
            Query_Error::MATCH_ID_NOT_FOUND => __( 'Match id not found', 'racketmanager' ),
            Query_Error::MATCH_NOT_FOUND => __( 'Match not found', 'racketmanager' ),
            Query_Error::INVOICE_NOT_FOUND => __( 'Invoice not found', 'racketmanager' ),
            Query_Error::LOGIN_REQUIRED_FAVOURITES => __( 'You must be logged in to view favourites', 'racketmanager' ),
            Query_Error::NO_CLUBS_FOUND => __( 'No clubs found', 'racketmanager' ),
            Query_Error::NO_EVENTS_FOUND => __( 'No events found', 'racketmanager' ),
            Query_Error::LOGIN_REQUIRED_MEMBERSHIPS => __( 'You must be logged in to view memberships', 'racketmanager' ),
            Query_Error::LOGIN_REQUIRED_MESSAGE => __( 'You must be logged in to view a message', 'racketmanager' ),
            Query_Error::MESSAGE_NOT_FOUND => __( 'Message not found', 'racketmanager' ),
            Query_Error::NOT_AUTHORISED_MESSAGE => __( 'You are not authorised to view this message', 'racketmanager' ),
            Query_Error::MATCH_ID_NOT_SUPPLIED => __( 'Match id not supplied', 'racketmanager' ),
            Query_Error::RESULT_CONFIRM_OR_CHALLENGE => __( 'Either confirm or challenge result', 'racketmanager' ),
            Query_Error::CHALLENGE_REASON_REQUIRED => __( 'You must enter a reason for challenging the result', 'racketmanager' ),
            Query_Error::INVALID_OPTION_SELECTED => __( 'Invalid option selected', 'racketmanager' ),
            Query_Error::REQUEST_PROBLEM => __( 'There was a problem with your request. Please try again or refresh the page', 'racketmanager' ),
            Query_Error::ACTION_LINK_EXPIRED => __( 'Sorry, the action could not be completed. The link or form you are using has expired or is invalid. Please try again, or go back to the previous page and try again', 'racketmanager' ),
        };
    }

    /**
     * Replace error codes in a validator details object with localised text.
     *
     * @param object $details Validator details with msg and err_msgs properties.
     *
     * @return object
     */
    public static function localise_details( object $details ): object {
        if ( isset( $details->msg ) && is_string( $details->msg ) ) {
            $details->msg = self::message( $details->msg );
        }
        if ( isset( $details->err_msgs ) && is_array( $details->err_msgs ) ) {
            $details->err_msgs = array_map(
                static fn( $message ) => is_string( $message ) ? self::message( $message ) : $message,
                $details->err_msgs
            );
        }
        return $details;
    }
}
