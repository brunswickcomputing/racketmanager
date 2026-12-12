<?php
/**
 * Tournament Scheduled Tasks Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Tournament\Ports;

/**
 * Tournament Scheduled Tasks Interface.
 */
interface Tournament_Scheduled_Tasks_Interface {
    /**
     * Notify finalists for tournament.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return bool
     */
    public function notify_finalists_for_tournament( ?int $tournament_id ): bool;

    /**
     * Calculate player team rating for tournament.
     *
     * @param int|null $tournament_id Tournament ID.
     * @return bool
     */
    public function calculate_player_team_rating_for_tournament( ?int $tournament_id ): bool;
}
