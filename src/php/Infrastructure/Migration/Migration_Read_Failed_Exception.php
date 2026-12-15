<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration;

use RuntimeException;

/**
 * Raised when a raw read query issued by the serialized data migration fails.
 */
final class Migration_Read_Failed_Exception extends RuntimeException {
}
