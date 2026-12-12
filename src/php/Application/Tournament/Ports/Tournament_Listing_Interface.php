<?php
/**
 * Tournament_Listing_Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Domain\Tournament\Tournament;

/**
 * Tournament listing and removal use case.
 */
interface Tournament_Listing_Interface {
    /**
     * Get tournaments with details matching criteria.
     *
     * @param array $criteria Search criteria.
     * @return array
     */
    public function get_tournaments_with_details( array $criteria = array() ): array;

    /**
     * Bulk remove tournaments.
     *
     * @param array $tournament_ids Tournament IDs.
     * @return array
     */
    public function bulk_remove_tournaments( array $tournament_ids ): array;
}
