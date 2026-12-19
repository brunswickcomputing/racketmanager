<?php
declare( strict_types=1 );

/**
 * Message lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Infrastructure\Wordpress\Messages;

/**
 * Provides localised team-related user message lookup by error code.
 */
final class Team_Message_Lookup {
    /**
     * Team not found message.
     *
     * @param mixed $team_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function team_not_found( $team_id = null ): string {
        if ( $team_id ) {
            return sprintf(
                /* translators: %s is the value inserted into the message. */
                __( 'Team with ID %s not found', 'racketmanager' ),
                $team_id
            );
        } else {
            return __( 'Team not found', 'racketmanager' );
        }
    }
    /**
     * Invalid team type message.
     *
     * @return string Localised message.
     */
    public static function invalid_team_type(): string {
        return __( 'Invalid team type', 'racketmanager' );
    }
    /**
     * Invalid team id message.
     *
     * @return string Localised message.
     */
    public static function invalid_team_id(): string {
        return __( 'Invalid team ID', 'racketmanager' );
    }
    /**
     * Club not found message.
     *
     * @param mixed $club_id Value for the message.
     *
     * @return string Localised message.
     */
    public static function club_not_found( $club_id = null ): string {
        if ( $club_id ) {
            return sprintf(
                /* translators: %s is the value inserted into the message. */
                __( 'Club with ID %s not found', 'racketmanager' ),
                $club_id
            );
        } else {
            return __( 'Club not found', 'racketmanager' );
        }
    }
}
