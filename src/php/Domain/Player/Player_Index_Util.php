<?php
declare( strict_types=1 );

/**
 * Player sorting and initial-based grouping utility.
 *
 * @package RacketManager
 * @subpackage Domain
 */

namespace Racketmanager\Domain\Player;

/**
 * Sorts players alphabetically by surname, then first name, and groups by surname initial.
 */
final class Player_Index_Util {
    /**
     * Get a list of players grouped by surname initial.
     *
     * @param array<int, object> $players List of players or raw database entry objects.
     *
     * @return array<string, array<int, object>> List of players grouped by initial.
     */
    public static function group_by_initial( array $players ): array {
        $player_list = [];
        $firstname   = array_column( $players, 'firstname' );
        $surname     = array_column( $players, 'surname' );
        array_multisort( $surname, SORT_ASC, $firstname, SORT_ASC, $players );
        foreach ( $players as $player ) {
            $key = strtoupper( substr( (string) ( $player->surname ?? '' ), 0, 1 ) );
            if ( false === array_key_exists( $key, $player_list ) ) {
                $player_list[ $key ] = [];
            }
            $index = ( $player->surname ?? '' ) . ', ' . ( $player->firstname ?? '' );
            if ( $player instanceof Player ) {
                $player->set_index( $index );
            } else {
                // Supports raw database query result objects (stdClass) from Tournament_Entry_Repository::find_by_tournament().
                $player->index = $index;
            }
            $player_list[ $key ][] = $player;
        }
        return $player_list;
    }
}
