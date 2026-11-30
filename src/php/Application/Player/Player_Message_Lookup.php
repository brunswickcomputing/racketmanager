<?php
declare( strict_types=1 );

/**
 * Message lookup.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Player;

/**
 * Provides localised player-related user message lookup by error code.
 */
final class Player_Message_Lookup {
    public static function player_not_found( $player_id = null ): string {
        if ( $player_id ) {
            return sprintf( __( 'Player with ID %s not found', 'racketmanager' ), $player_id );
        } else {
            return __( 'Player not found', 'racketmanager' );
        }
    }
}
