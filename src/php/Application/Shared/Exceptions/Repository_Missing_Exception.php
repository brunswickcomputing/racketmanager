<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Shared\Exceptions;

use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;

/**
 * Exception thrown when repository is required but not provided.
 */
class Repository_Missing_Exception extends Plugin_Exception {

}
