<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Events;

use RuntimeException;

/**
 * Thrown when a serialized domain event envelope cannot be turned back into an event.
 */
final class Domain_Event_Deserialization_Exception extends RuntimeException {
}
