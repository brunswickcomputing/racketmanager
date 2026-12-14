<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player;

/**
 * Outcome of scheduling the weekly global player ratings calculation.
 */
enum Rating_Schedule_Outcome {
    case Scheduled;
    case Already_Scheduled;
}
