<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Player\Exceptions;

use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;

/**
 * Player Not Updated Exception.
 */
class Player_Not_Updated_Exception extends Plugin_Exception {
    public const NO_CHANGES = 1;
}
