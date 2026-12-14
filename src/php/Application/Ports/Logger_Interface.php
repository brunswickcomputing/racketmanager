<?php
declare( strict_types=1 );

/**
 * Logger port.
 *
 * @package RacketManager
 * @subpackage Application
 */

namespace Racketmanager\Application\Ports;

/**
 * Application logging.
 */
interface Logger_Interface {
    /**
     * Log an error.
     *
     * @param string               $message Message.
     * @param array<string, mixed> $context Context data.
     *
     * @return void
     */
    public function error( string $message, array $context = array() ): void;
}
