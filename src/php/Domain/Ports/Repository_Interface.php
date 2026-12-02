<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Ports;

/**
 * Defines a contract for repositories that manage persistence and retrieval of entities.
 *
 * Implementations are responsible for locating entities by identifier, saving entity state,
 * and deleting persisted entities from the underlying storage mechanism.
 */
interface Repository_Interface {
    /**
     * Finds an object by its identifier.
     *
     * @param int|string|null $id The identifier of the object to find.
     *
     * @return object|null The matching object, or null if no object is found.
     */
    public function find_by_id( int|string|null $id ): ?object;

    /**
     * Persists the given entity.
     *
     * @param object $entity The entity to save.
     *
     * @return bool|int True or an integer result on success, or false on failure.
     */
    public function save( object $entity ): bool|int;

    /**
     * Deletes a record by its identifier.
     *
     * @param int $id The identifier of the record to delete.
     *
     * @return bool True if the record was deleted successfully, false otherwise.
     */
    public function delete( int $id ): bool;
}
