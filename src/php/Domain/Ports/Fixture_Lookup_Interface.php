<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Ports;

/**
 * Domain port for fixture lookup required for domain naming and resolution.
 *
 * @package RacketManager
 * @subpackage Domain\Ports
 */
interface Fixture_Lookup_Interface {

    /**
     * Find a fixture by ID and attach league and team relations.
     *
     * @param int $id The fixture ID.
     * @return object|null The fixture object with relations, or null if not found.
     */
    public function find_by_id_with_relations( int $id ): ?object;
}
