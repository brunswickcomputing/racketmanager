<?php
declare( strict_types=1 );

/**
 * WordPress event dispatcher adapter.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress;

use Racketmanager\Application\Ports\Event_Dispatcher_Interface;

use function do_action;

/**
 * Dispatches through do_action().
 */
final class Wp_Event_Dispatcher implements Event_Dispatcher_Interface {
    /**
     * Dispatch an action.
     *
     * @no-named-arguments
     *
     * @param string $hook Hook name.
     * @param mixed  ...$args Hook arguments.
     * @return void
     */
    public function dispatch_action( string $hook, mixed ...$args ): void {
        do_action( $hook, ...$args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Generic adapter.
    }
}
