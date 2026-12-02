<?php
declare( strict_types=1 );
/**
 * Player_Error_Repository_Interface interface
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Repositories
 */

namespace Racketmanager\Domain\Player\Ports;

use Racketmanager\Domain\Ports\Repository_Interface;
use Racketmanager\Domain\Player\Player_Error;

/**
 * Interface to implement the Player_Error repository
 */
interface Player_Error_Repository_Interface extends Repository_Interface {
    /**
     * Save a player error.
     *
     * @param object $entity Entity to save.
     *
     * @return int|bool
     */
    public function save( object $entity ): bool|int;

    /**
     * Find a player error by its ID.
     *
     * @param int|string|null $id Player error identifier.
     *
     * @return Player_Error|null
     */
    public function find_by_id( int|string|null $id ): ?Player_Error;

    /**
     * Find a player error by its ID.
     *
     * @param int $player_error_id Player error identifier.
     *
     * @return Player_Error|null
     */
    public function find( int $player_error_id ): ?Player_Error;

    /**
     * Find all player errors with details.
     *
     * @param string|null $message Message.
     *
     * @return array
     */
    public function find_all_with_details( ?string $message = null ): array;

    /**
     * Delete a player error.
     *
     * @param int $id Player error identifier.
     *
     * @return bool
     */
    public function delete( int $id ): bool;

    /**
     * Delete player errors for a player.
     *
     * @param int $player_id Player identifier.
     *
     * @return bool
     */
    public function delete_for_player( int $player_id ): bool;
}
