<?php
/**
 * Lazy locator port for admin controllers and screens.
 *
 * @package RacketManager
 */

declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

/**
 * Resolves admin controllers and screens on demand, so they are only built when used.
 */
interface Controller_Locator_Interface {

    /**
     * Resolve a class lazily.
     *
     * @param string $class_name Fully qualified class name.
     *
     * @return mixed
     */
    public function get( string $class_name ): mixed;
}
