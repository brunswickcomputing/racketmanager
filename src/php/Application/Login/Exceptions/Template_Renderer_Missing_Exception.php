<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Login\Exceptions;

use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;

/**
 * Exception thrown when template renderer is required but not provided.
 */
class Template_Renderer_Missing_Exception extends Plugin_Exception {

}
