<?php
declare( strict_types=1 );

/**
 * WordPress logger adapter.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress;

use Racketmanager\Application\Ports\Logger_Interface;

/**
 * Logs to the PHP error log.
 */
final class Wp_Logger implements Logger_Interface {
    /**
     * Log an error.
     *
     * @param string               $message Message.
     * @param array<string, mixed> $context Context data.
     *
     * @return void
     */
    public function error( string $message, array $context = array() ): void {
        if ( ! empty( $context ) ) {
            $encoded  = wp_json_encode( $context );
            $message .= ' ' . ( false === $encoded ? '[unencodable context]' : $encoded );
        }
        error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
    }
}
