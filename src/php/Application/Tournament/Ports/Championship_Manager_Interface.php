<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Domain\Tournament\Championship;

/**
 * Port for updating championship final results.
 */
interface Championship_Manager_Interface {
    /**
     * Update final results.
     *
     * @param Championship $championship Championship.
     * @param array        $matches      Fixtures.
     * @param array        $home_points  Home points.
     * @param array        $away_points  Away points.
     * @param array        $custom       Custom values.
     * @param int          $round        Round.
     *
     * @return int Number of updated fixtures.
     */
    public function update_final_results( Championship $championship, array $matches, array $home_points, array $away_points, array $custom, int $round ): int;
}
