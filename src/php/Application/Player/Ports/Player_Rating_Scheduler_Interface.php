<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

use WP_Error;

/**
 * Schedules player rating updates.
 */
interface Player_Rating_Scheduler_Interface {
    /**
     * Schedule player ratings for a club.
     *
     * @param int|null $club_id Club ID.
     * @return void
     */
    public function schedule_player_ratings( ?int $club_id = null ): void;

    /**
     * Schedule weekly recurring player ratings calculation for all clubs.
     *
     * @return bool|WP_Error
     */
    public function schedule_global_player_ratings(): bool|WP_Error;
}
