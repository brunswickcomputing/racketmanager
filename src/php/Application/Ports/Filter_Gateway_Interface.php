<?php
declare( strict_types=1 );

/**
 * Filter gateway port.
 *
 * @package RacketManager
 * @subpackage Application\Ports
 */

namespace Racketmanager\Application\Ports;

/**
 * Applies named filters to a value.
 */
interface Filter_Gateway_Interface {
    /**
     * Apply a filter.
     *
     * @no-named-arguments
     *
     * @param string $hook Hook name.
     * @param mixed  $value Value to filter.
     * @param mixed  ...$args Extra arguments.
     * @return mixed
     */
    public function apply( string $hook, mixed $value, mixed ...$args ): mixed;
}
