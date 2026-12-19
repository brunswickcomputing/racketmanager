<?php
/**
 * Maps admin action message codes to localised messages.
 *
 * @package RacketManager
 * @subpackage Presentation
 */

declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Admin\DTO\Admin_Message_Item;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;

/**
 * Presenter holding the user-visible text for Admin_Message codes.
 */
final class Admin_Message_Presenter {
    /**
     * Localised message for a code string; unknown codes are returned unchanged.
     *
     * @param string $code Message code.
     *
     * @return string
     */
    public static function message( string $code ): string {
        $case = Admin_Message::tryFrom( $code );
        if ( null !== $case ) {
            return self::message_for( $case );
        }
        return $code;
    }

    /**
     * Render structured messages once; never inspect legacy text for embedded codes.
     *
     * @param Admin_Message_Item|Admin_Message_List $message Structured message.
     *
     * @return string
     */
    public static function render( Admin_Message_Item|Admin_Message_List $message ): string {
        if ( $message instanceof Admin_Message_Item ) {
            return self::message_for( $message->code, $message->context );
        }

        return implode( '<br>', array_map( static fn( string|Admin_Message_Item $line ): string => $line instanceof Admin_Message_Item ? self::render( $line ) : $line, $message->lines ) );
    }

    /**
     * Localised message for a case (exhaustive).
     *
     * @param Admin_Message              $item Message case.
     * @param array<string, scalar|null> $context Scalar context.
     *
     * @return string
     */
    public static function message_for( Admin_Message $item, array $context = array() ): string {
        $c = array_replace(
            array(
                'name'    => '',
                'id'      => '',
                'count'   => 0,
                'error'   => '',
                'final'   => '',
                'row'     => 0,
                'date'    => '',
                'skipped' => 0,
                'round'   => '',
            ),
            $context
        );
        return match ( $item ) {
            Admin_Message::TEAM_ADDED => __( 'Team added', 'racketmanager' ),
            Admin_Message::TEAM_UPDATED => __( 'Team updated', 'racketmanager' ),
            Admin_Message::TEAM_DETAILS_UNCHANGED => __( 'Team details unchanged', 'racketmanager' ),
            Admin_Message::NO_TEAMS_SELECTED => __( 'No teams selected', 'racketmanager' ),
            Admin_Message::SEASON_ADDED_TO_COMPETITION => __( 'Season added to competition', 'racketmanager' ),
            Admin_Message::INVALID_COMPETITION_ID => __( 'Invalid competition id', 'racketmanager' ),
            Admin_Message::COMPETITION_UPDATED => __( 'Competition updated', 'racketmanager' ),
            Admin_Message::NO_UPDATES => __( 'No updates', 'racketmanager' ),
            Admin_Message::ERROR_WITH_COMPETITION_DETAILS => __( 'Error with competition details', 'racketmanager' ),
            Admin_Message::NO_EVENTS_WERE_FOUND_TO_DELETE => __( 'No events were found to delete', 'racketmanager' ),
            Admin_Message::SEASON_NOT_FOUND => __( 'Season not found', 'racketmanager' ),
            Admin_Message::MATCH_DATES_UPDATED => __( 'Match dates updated', 'racketmanager' ),
            Admin_Message::LEAGUE_RATINGS_SET => __( 'League ratings set', 'racketmanager' ),
            Admin_Message::RESULT_CHECK_NOT_FOUND => __( 'Result check not found', 'racketmanager' ),
            Admin_Message::ROLE_ADDED => __( 'Role added', 'racketmanager' ),
            Admin_Message::UNABLE_TO_ADD_ROLE => __( 'Unable to add role', 'racketmanager' ),
            Admin_Message::NO_ROLES_SELECTED => __( 'No roles selected', 'racketmanager' ),
            Admin_Message::CLUB_ADDED => __( 'Club added', 'racketmanager' ),
            Admin_Message::CLUB_NOT_FOUND => __( 'Club not found', 'racketmanager' ),
            Admin_Message::NO_CLUBS_SELECTED => __( 'No clubs selected', 'racketmanager' ),
            Admin_Message::PLAYER_RATINGS_CALCULATION_SCHEDULED => __( 'Player ratings calculation scheduled', 'racketmanager' ),
            Admin_Message::PLAYER_RATINGS_CALCULATION_ALREADY_SCHEDULED => __( 'Player ratings calculation already scheduled', 'racketmanager' ),
            Admin_Message::ERROR_SCHEDULING_PLAYER_RATINGS_CALCULATION => __( 'Error scheduling player ratings calculation', 'racketmanager' ),
            Admin_Message::INVALID_TEAM_ID => __( 'Invalid team ID', 'racketmanager' ),
            Admin_Message::TEAM_RANKING_SAVED => __( 'Team ranking saved', 'racketmanager' ),
            Admin_Message::STANDINGS_TABLE_UPDATED => __( 'Standings Table updated', 'racketmanager' ),
            Admin_Message::ERROR_WITH_PLAYER_DETAILS => __( 'Error with player details', 'racketmanager' ),
            Admin_Message::NO_PLAYERS_SELECTED => __( 'No players selected', 'racketmanager' ),
            Admin_Message::PLAYER_RATINGS_SCHEDULED => __( 'Player ratings scheduled', 'racketmanager' ),
            Admin_Message::UPDATED => __( 'Updated', 'racketmanager' ),
            Admin_Message::NO_SEASON_SET => __( 'No season set', 'racketmanager' ),
            Admin_Message::NO_EVENT_SET => __( 'No event set', 'racketmanager' ),
            Admin_Message::PROMOTION_AND_RELEGATION_HAS_ALREADY_OCCURRED => __( 'Promotion and relegation has already occurred', 'racketmanager' ),
            Admin_Message::PROMOTION_AND_RELEGATION_ACTIONED => __( 'Promotion and relegation actioned', 'racketmanager' ),
            Admin_Message::ERROR_WITH_PROMOTION_AND_RELEGATION => __( 'Error with promotion and relegation', 'racketmanager' ),
            Admin_Message::NO_TEAMS_TO_ADD => __( 'No teams to add', 'racketmanager' ),
            Admin_Message::NO_LEAGUES_SCHEDULED_NONE => __( 'No leagues scheduled', 'racketmanager' ),
            Admin_Message::MATCHES_GENERATED_ALL => __( 'Matches generated', 'racketmanager' ),
            Admin_Message::ITEM_DELETED => ( $c['name'] ?? '' ) . ' ' . __( 'deleted', 'racketmanager' ),
            Admin_Message::ITEM_DELETE_FAILED => ( $c['name'] ?? '' ) . ' ' . __( 'failed to delete', 'racketmanager' ),
            Admin_Message::ITEM_WITHDRAWN => ( $c['name'] ?? '' ) . ' ' . __( 'withdrawn', 'racketmanager' ),
            Admin_Message::ITEM_ADDED => ( $c['name'] ?? '' ) . ' ' . __( 'added', 'racketmanager' ),
            Admin_Message::ITEM_NOT_ADDED => ( $c['name'] ?? '' ) . ' ' . __( 'could not be added', 'racketmanager' ),
            Admin_Message::ROLE_DELETED => __( 'Role deleted', 'racketmanager' ),
            Admin_Message::PLAYER_REGISTERED_TO_CLUB => __( 'Player registered to club', 'racketmanager' ),
            /* translators: %s: club id. */
            Admin_Message::PLAYER_REMOVED_FROM_CLUB => sprintf( __( '%s - Player has been removed from club', 'racketmanager' ), $c['id'] ),
            Admin_Message::CLUB_UPDATED => __( 'Club updated', 'racketmanager' ),
            Admin_Message::CLUB_DETAILS_UNCHANGED => __( 'Club details unchanged', 'racketmanager' ),
            Admin_Message::UNABLE_TO_ADD_CLUB => __( 'Unable to add club', 'racketmanager' ),
            Admin_Message::UNABLE_TO_UPDATE_CLUB => __( 'Unable to update club', 'racketmanager' ),
            /* translators: %s: event name. */
            Admin_Message::EVENT_DELETED => sprintf( __( '%s has been deleted', 'racketmanager' ), $c['name'] ),
            Admin_Message::RESULT_CHECKS_APPROVED => __( 'Result check(s) approved', 'racketmanager' ),
            Admin_Message::RESULT_CHECKS_HANDLED => __( 'Result check(s) handled', 'racketmanager' ),
            Admin_Message::RESULT_CHECKS_DELETED => __( 'Result check(s) deleted', 'racketmanager' ),
            Admin_Message::RESULT_CHECK_MISSING => __( 'Result check not found', 'racketmanager' ),
            /* translators: %d: match id. */
            Admin_Message::MATCH_DELETED => sprintf( __( 'Match id %d deleted', 'racketmanager' ), (int) $c['id'] ),
            /* translators: %d: number of matches. */
            Admin_Message::MATCH_RESULTS_UPDATED => sprintf( __( 'Updated Results of %d matches', 'racketmanager' ), (int) $c['count'] ),
            /* translators: %1$d: number of matches, %2$s: error message. */
            Admin_Message::MATCHES_UPDATED_BEFORE_ERROR => sprintf( __( 'Updated %1$d matches before error: %2$s', 'racketmanager' ), (int) $c['count'], $c['error'] ),
            /* translators: %s: error message. */
            Admin_Message::ERROR_SAVING_RESULTS => sprintf( __( 'Error saving results: %s', 'racketmanager' ), $c['error'] ),
            /* translators: %s: final round name. */
            Admin_Message::MATCHES_ALREADY_EXIST => sprintf( __( 'Matches already exist for %s', 'racketmanager' ), $c['final'] ),
            /* translators: %1$d: row number, %2$s: date value. */
            Admin_Message::INVALID_MATCH_DATE_FORMAT => sprintf( __( 'Invalid date format provided for match row %1$d: "%2$s"', 'racketmanager' ), (int) $c['row'], $c['date'] ),
            /* translators: %1$d: row number, %2$s: error message. */
            Admin_Message::MATCH_ROW_ERROR => sprintf( __( 'Match row %1$d: %2$s', 'racketmanager' ), (int) $c['row'], $c['error'] ),
            /* translators: %d: number of matches. */
            Admin_Message::MATCHES_ADDED => sprintf( _n( '%d Match added', '%d Matches added', (int) $c['count'], 'racketmanager' ), (int) $c['count'] ),
            /* translators: %d: number of matches. */
            Admin_Message::MATCHES_UPDATED => sprintf( _n( '%d Match updated', '%d Matches updated', (int) $c['count'], 'racketmanager' ), (int) $c['count'] ),
            /* translators: %d: number of leagues skipped. */
            Admin_Message::NO_LEAGUES_SCHEDULED => sprintf( _n( 'No leagues scheduled (%d league skipped)', 'No leagues scheduled (%d leagues skipped)', (int) $c['skipped'], 'racketmanager' ), (int) $c['skipped'] ),
            /* translators: %d: number of leagues skipped. */
            Admin_Message::MATCHES_GENERATED => sprintf( _n( 'Matches generated (%d league skipped)', 'Matches generated (%d leagues skipped)', (int) $c['skipped'], 'racketmanager' ), (int) $c['skipped'] ),
            Admin_Message::INVALID_COMPETITION_OR_SEASON => __( 'Invalid competition or season', 'racketmanager' ),
            Admin_Message::INVALID_ENTRY_EVENTS => __( 'Invalid entry events', 'racketmanager' ),
            Admin_Message::ERRORS_FOUND => __( 'Errors found', 'racketmanager' ),
            Admin_Message::INVALID_FIELD => __( 'Invalid field', 'racketmanager' ),
            Admin_Message::SEASON_UPDATED => __( 'Season updated', 'racketmanager' ),
            Admin_Message::INVALID_ENTRY_EVENTS_FORMAT => __( 'Invalid entry events format', 'racketmanager' ),
            Admin_Message::ENTRY_EVENTS_NOT_AVAILABLE => __( 'One or more selected entry events are not available for this competition season', 'racketmanager' ),
            /* translators: %s: round. */
            Admin_Message::MATCH_DATE_MISSING_FOR_ROUND => sprintf( __( 'Match date missing for round %s', 'racketmanager' ), $c['round'] ),
            /* translators: %s: round. */
            Admin_Message::MATCH_DATE_AFTER_NEXT_ROUND => sprintf( __( 'Match date for round %s after next round date', 'racketmanager' ), $c['round'] ),
        };
    }
}
