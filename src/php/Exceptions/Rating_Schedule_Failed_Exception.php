<?php
declare( strict_types=1 );

namespace Racketmanager\Exceptions;

use RuntimeException;

/**
 * Thrown when the player ratings calculation could not be scheduled.
 */
class Rating_Schedule_Failed_Exception extends RuntimeException {
}
