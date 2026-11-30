<?php
declare( strict_types=1 );

/**
 * Message lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Team;

/**
 * Provides localised team-related user message lookup by error code.
 */
final class Team_Message_Lookup {
    public static function team_not_found( $team_id = null ): string {
        if ( $team_id ) {
            return sprintf( __( 'Team with ID %s not found', 'racketmanager' ), $team_id );
        } else {
            return __( 'Team not found', 'racketmanager' );
        }
    }
    public static function invalid_team_type(): string {
        return __( 'Invalid team type', 'racketmanager' );
    }
    public static function invalid_team_id(): string {
        return __( 'Invalid team ID', 'racketmanager' );
    }
    public static function club_not_found( $club_id = null ): string {
        if ( $club_id ) {
            return sprintf( __( 'Club with ID %s not found', 'racketmanager' ), $club_id );
        } else {
            return __( 'Club not found', 'racketmanager' );
        }
    }
}
