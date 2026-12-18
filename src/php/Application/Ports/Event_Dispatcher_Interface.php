<?php
declare( strict_types=1 );

/**
 * Event dispatcher port.
 *
 * @package RacketManager
 * @subpackage Application\Ports
 */

namespace Racketmanager\Application\Ports;

/**
 * Dispatches named actions to interested listeners.
 */
interface Event_Dispatcher_Interface {
    /**
     * Dispatch an action.
     *
     * @no-named-arguments
     *
     * @param string $hook Hook name.
     * @param mixed  ...$args Hook arguments.
     * @return void
     */
    public function dispatch_action( string $hook, mixed ...$args ): void;
}
