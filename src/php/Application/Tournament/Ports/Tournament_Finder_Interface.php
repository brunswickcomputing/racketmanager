<?php
/**
 * Tournament Finder Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

/**
 * Tournament Finder Interface.
 */
interface Tournament_Finder_Interface {
    /**
     * Get tournaments matching criteria.
     *
     * @param array $criteria Search criteria.
     * @return array
     */
    public function get_tournaments( array $criteria = array() ): array;

    /**
     * Get tournaments for a player.
     *
     * @param int|null $player_id Player ID.
     * @return array
     */
    public function get_tournaments_for_player( ?int $player_id ): array;

    /**
     * Get tournaments with details matching criteria.
     *
     * @param array $criteria Search criteria.
     * @return array
     */
    public function get_tournaments_with_details( array $criteria = array() ): array;
}
