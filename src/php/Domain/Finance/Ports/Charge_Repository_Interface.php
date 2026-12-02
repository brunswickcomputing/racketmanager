<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Finance\Ports;

use Racketmanager\Domain\Ports\Repository_Interface;
use Racketmanager\Domain\Finance\Charge;

/**
 * Interface for Charge_Repository.
 */
interface Charge_Repository_Interface extends Repository_Interface {
    /**
     * Save a charge.
     *
     * @param object $entity Entity to save.
     *
     * @return int|bool
     */
    public function save( object $entity ): int|bool;

    /**
     * Find a charge by ID.
     *
     * @param int|string|null $id Charge ID.
     *
     * @return Charge|null
     */
    public function find_by_id( int|string|null $id ): ?Charge;

    /**
     * Find charges by criteria.
     *
     * @param array $criteria Criteria to find charges by.
     * @return array
     */
    public function find_by( array $criteria ): array;
}
