<?php
/**
 * Tournament Fixture Query Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Domain\Tournament\Tournament;

/**
 * Tournament Fixture Query Interface.
 */
interface Tournament_Fixture_Query_Interface {
    /**
     * Get winners for tournament.
     *
     * @param Tournament $tournament Tournament entity.
     * @return array
     */
    public function get_winners_for_tournament( Tournament $tournament ): array;

    /**
     * Get fixture dates for tournament.
     *
     * @param Tournament $tournament Tournament entity.
     * @return array
     */
    public function get_fixture_dates_for_tournament( Tournament $tournament ): array;

    /**
     * Get fixtures by date for tournament.
     *
     * @param Tournament  $tournament Tournament entity.
     * @param string|null $match_date Match date string.
     * @return array
     */
    public function get_fixtures_by_date_for_tournament( Tournament $tournament, ?string $match_date ): array;
}
