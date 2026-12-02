<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Tournament\Ports;

use Racketmanager\Domain\Ports\Repository_Interface;
use Racketmanager\Domain\Tournament\Tournament_Entry;

/**
 * Interface for Tournament_Entry_Repository.
 */
interface Tournament_Entry_Repository_Interface extends Repository_Interface {
    /**
     * Find a tournament entry by ID.
     *
     * @param int|string|null $id Tournament entry ID.
     *
     * @return Tournament_Entry|null
     */
    public function find_by_id( int|string|null $id ): ?Tournament_Entry;

    /**
     * Find a tournament entry by tournament and player.
     *
     * @param int $tournament_id Tournament ID.
     * @param int $player_id Player ID.
     *
     * @return Tournament_Entry|null
     */
    public function find_by_tournament_and_player( int $tournament_id, int $player_id ): ?Tournament_Entry;

    /**
     * Save a tournament entry.
     *
     * @param Object $entity Tournament entry to save.
     *
     * @return int|bool
     */
    public function save( object $entity ): int|bool;

    /**
     * Find tournament entries by tournament ID.
     *
     * @param int         $tournament_id Tournament ID.
     * @param string|null $status Optional status filter.
     *
     * @return array
     */
    public function find_by_tournament( int $tournament_id, ?string $status = null ): array;
}
