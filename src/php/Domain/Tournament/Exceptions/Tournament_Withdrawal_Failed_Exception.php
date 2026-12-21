<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Tournament\Exceptions;

use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;

/**
 * Tournament withdrawal could not be persisted completely.
 */
class Tournament_Withdrawal_Failed_Exception extends Plugin_Exception {

}
