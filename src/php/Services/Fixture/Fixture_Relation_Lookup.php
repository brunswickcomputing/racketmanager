<?php
/**
 * Fixture_Relation_Lookup class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Services
 */

declare( strict_types=1 );

namespace Racketmanager\Services\Fixture;

use Racketmanager\Domain\Ports\Fixture_Lookup_Interface;
use Racketmanager\Repositories\Interfaces\Fixture_Repository_Interface;

/**
 * Fixture lookup that returns fixtures with their league and team relations attached.
 *
 * The repository only persists/reads the aggregate; relation composition is applied here, above the repository.
 */
class Fixture_Relation_Lookup implements Fixture_Lookup_Interface {
    public function __construct(
        private readonly Fixture_Repository_Interface $fixture_repository,
        private readonly Fixture_Relation_Loader $relation_loader
    ) {
    }

    /**
     * Find a fixture by ID and attach league and team relations.
     *
     * @param int $id Fixture ID.
     * @return object|null Fixture with relations, or null if not found.
     */
    public function find_by_id_with_relations( int $id ): ?object {
        $fixture = $this->fixture_repository->find_by_id( $id );
        if ( null === $fixture ) {
            return null;
        }

        return $this->relation_loader->load( $fixture );
    }
}
