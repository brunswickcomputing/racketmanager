<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Season\Ports;

use Racketmanager\Domain\Ports\Repository_Interface;
use Racketmanager\Domain\Season\Season;

/**
 * Defines the repository contract for managing Season entities.
 *
 * Provides persistence and retrieval operations for seasons, including saving
 * an entity, finding a season by identifier or lookup type, retrieving all
 * seasons, and deleting a season by its identifier.
 *
 * Implementations should return a Season instance when a matching record is
 * found, null when no matching record exists, and a boolean status or persisted
 * identifier for save operations according to the storage implementation.
 */
interface Season_Repository_Interface extends Repository_Interface {
    /**
     * Saves the specified entity.
     *
     * @param object $entity The entity to save.
     *
     * @return bool|int True or an integer result on success, or false on failure.
     */
    public function save( object $entity ): bool|int;

    /**
     * Finds a season by the specified identifier.
     *
     * @param int|string|null $id The identifier value to search for.
     * @param string          $type The identifier type or field to match.
     *
     * @return Season|null The matching season, or null if no match is found.
     */
    public function find_by_id( int|string|null $id, string $type = 'id' ): ?Season;

    /**
     * Finds all available records.
     *
     * @return array The collection of found records.
     */
    public function find_all(): array;

    /**
     * Deletes the record identified by the given ID.
     *
     * @param int $id The identifier of the record to delete.
     *
     * @return bool True if the record was deleted successfully, false otherwise.
     */
    public function delete( int $id ): bool;
}
