<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Ports;

use Racketmanager\Domain\Fixture\Fixture;

/**
 * Port for loading fixture league and team relations.
 */
interface Fixture_Relation_Loader_Interface {
    /**
     * Load all relations on the fixture.
     *
     * @param Fixture $fixture Fixture.
     *
     * @return Fixture
     */
    public function load( Fixture $fixture ): Fixture;

    /**
     * Load the team relations on the fixture.
     *
     * @param Fixture $fixture Fixture.
     *
     * @return Fixture
     */
    public function load_teams( Fixture $fixture ): Fixture;
}
