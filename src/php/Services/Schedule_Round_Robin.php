<?php
declare( strict_types=1 );

namespace Racketmanager\Services;

use Racketmanager\Domain\Competition\Scheduling\Round_Robin_Scheduler;

/**
 * @deprecated 11.0.0 Use \Racketmanager\Domain\Competition\Scheduling\Round_Robin_Scheduler instead.
 */
if ( ! class_exists( Schedule_Round_Robin::class, false ) ) {
    class_alias( Round_Robin_Scheduler::class, Schedule_Round_Robin::class );
}
