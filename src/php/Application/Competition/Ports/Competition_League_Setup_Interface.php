<?php
/**
 * Competition_League_Setup_Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Competition;

/**
 * League season setup and rating use case.
 */
interface Competition_League_Setup_Interface {
    /**
     * Get competition by identifier, name, or object.
     *
     * @param object|int|string|null $competition_id Competition ID, name, or object.
     * @param string|null            $search_term    Search term column ('id' or 'name').
     * @return Competition
     */
    public function get_competition( object|int|string|null $competition_id = null, ?string $search_term = 'id' ): Competition;

    /**
     * Get events for a competition.
     *
     * @param int|string|null $competition_id Competition ID.
     * @param int|string|null $season         Season identifier.
     * @return array
     */
    public function get_events_for_competition( null|int|string $competition_id, null|int|string $season = null ): array;

    /**
     * Replace seasons of a competition.
     *
     * @param Competition  $competition Competition entity.
     * @param array|string $seasons     Seasons data.
     * @return bool
     */
    public function update_seasons( Competition $competition, array|string $seasons ): bool;

    /**
     * Calculate team ratings for a competition season.
     *
     * @param int|null $competition_id Competition ID.
     * @param int|null $season         Season identifier.
     * @return void
     */
    public function calculate_team_ratings( ?int $competition_id, ?int $season ): void;
}
