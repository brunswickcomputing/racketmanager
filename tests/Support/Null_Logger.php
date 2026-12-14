<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Support;

use Racketmanager\Application\Ports\Logger_Interface;

/**
 * Test double that discards log messages.
 */
final class Null_Logger implements Logger_Interface {
    /**
     * Discard the message.
     *
     * @param string               $message Message.
     * @param array<string, mixed> $context Context.
     *
     * @return void
     */
    public function error( string $message, array $context = array() ): void {}
}
