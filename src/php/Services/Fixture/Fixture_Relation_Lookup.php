<?php

declare( strict_types=1 );

namespace Racketmanager\Services\Fixture;

use Racketmanager\Domain\Ports\Fixture_Lookup_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Throwable;

/**
 * Fixture lookup that returns fixtures with their league and team relations attached.
 *
 * The repository only persists/reads the aggregate; relation composition is applied here, above the repository.
 */
readonly class Fixture_Relation_Lookup implements Fixture_Lookup_Interface {
    /**
     * Creates a fixture service with its repository and relation loader dependencies.
     *
     * @param Fixture_Repository_Interface $fixture_repository Repository used to access fixture data.
     * @param Fixture_Relation_Loader      $relation_loader Loader used to resolve fixture relations.
     *
     * @return void
     */
    public function __construct(
        private Fixture_Repository_Interface $fixture_repository,
        private Fixture_Relation_Loader $relation_loader
    ) {
    }

    /**
     * Finds a fixture by ID and loads its relations when it exists.
     *
     * @param int $id Fixture identifier to look up.
     *
     * @return object|null Fixture with loaded relations, or null when no fixture exists for the ID.
     *
     * @throws Throwable If the repository lookup or relation loading fails.
     */
    public function find_by_id_with_relations( int $id ): ?object {
        $fixture = $this->fixture_repository->find_by_id( $id );
        if ( null === $fixture ) {
            return null;
        }

        return $this->relation_loader->load( $fixture );
    }
}
