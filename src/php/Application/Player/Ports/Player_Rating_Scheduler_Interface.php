<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Ports;

use Racketmanager\Application\Player\Rating_Schedule_Outcome;
use Racketmanager\Domain\Player\Exceptions\Rating_Schedule_Failed_Exception;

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
     * @return Rating_Schedule_Outcome Scheduled, or already scheduled.
     * @throws Rating_Schedule_Failed_Exception When the event cannot be scheduled.
     */
    public function schedule_global_player_ratings(): Rating_Schedule_Outcome;
}
