<?php
/**
 * Fixture slug query port.
 *
 * @package Racketmanager\Domain\Fixture\Ports
 */

declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture\Ports;

use Racketmanager\Domain\Fixture\Fixture;

interface Fixture_Slug_Query_Interface {
    /**
     * Find all fixtures matching slug criteria.
     *
     * @param array $criteria The query criteria containing league, team slugs, etc.
     *
     * @return Fixture[] Matching fixtures.
     */
    public function find_by_slug_criteria( array $criteria ): array;
}
