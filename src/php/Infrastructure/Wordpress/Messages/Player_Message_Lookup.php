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
 * Provides localised player-related user message lookup by error code.
 */
final class Player_Message_Lookup {
    /**
     * Returns a localised message indicating that a player could not be found.
     *
     * @param int|string|null $player_id Optional player ID to include in the message.
     *
     * @return string Localized player not found message.
     */
    public static function player_not_found( int|string|null $player_id = null ): string {
        if ( $player_id ) {
            // Translators: %s is a player ID.
            return sprintf(
                /* translators: %s is the value inserted into the message. */
                __( 'Player with ID %s not found', 'racketmanager' ),
                $player_id
            );
        } else {
            return __( 'Player not found', 'racketmanager' );
        }
    }
}
