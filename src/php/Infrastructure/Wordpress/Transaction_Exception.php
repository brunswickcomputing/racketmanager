<?php
declare( strict_types=1 );

/**
 * Transaction failure exception.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress;

use RuntimeException;

/**
 * Thrown when a database transaction cannot be started or committed.
 */
final class Transaction_Exception extends RuntimeException {}
