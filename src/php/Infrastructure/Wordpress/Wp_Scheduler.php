<?php
declare( strict_types=1 );

/**
 * WordPress cron event scheduler adapter.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress;

/**
 * Encapsulates WordPress cron scheduling and hook clearing operations.
 */
final class Wp_Scheduler {
    /**
     * Clear scheduled event hook.
     *
     * @param string            $name Event hook name.
     * @param array<int, mixed> $args Event arguments.
     *
     * @return void
     */
    public static function clear_scheduled_event( string $name, array $args ): void {
        if ( wp_next_scheduled( $name, $args ) ) {
            wp_clear_scheduled_hook( $name, $args );
        }
    }
}
