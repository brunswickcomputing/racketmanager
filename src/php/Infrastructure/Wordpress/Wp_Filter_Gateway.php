<?php
declare( strict_types=1 );

/**
 * WordPress filter gateway adapter.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress;

use Racketmanager\Application\Ports\Filter_Gateway_Interface;

use function apply_filters;

/**
 * Applies filters through apply_filters().
 */
final class Wp_Filter_Gateway implements Filter_Gateway_Interface {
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
    public function apply( string $hook, mixed $value, mixed ...$args ): mixed {
        return apply_filters( $hook, $value, ...$args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Generic adapter.
    }
}
