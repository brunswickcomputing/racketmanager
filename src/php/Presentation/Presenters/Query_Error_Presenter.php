<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Application\Common\Query_Error;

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
        };
    }
}
