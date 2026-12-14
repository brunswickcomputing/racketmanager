<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Shared\Exceptions;

use RuntimeException;

/**
 * Base exception for the RacketManager plugin.
 *
 * Create domain- or service-specific exceptions by extending this class under
 * the Racketmanager\Domain\Shared\Exceptions namespace (e.g., Exceptions\Domain\InvalidClubData).
 */
class Plugin_Exception extends RuntimeException {}
