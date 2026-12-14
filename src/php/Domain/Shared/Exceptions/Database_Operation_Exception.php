<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Shared\Exceptions;

// phpcs:disable Squiz.Commenting.FunctionComment.Missing -- Legacy exception accessors.
/**
 * Database Operation Exception.
 */
class Database_Operation_Exception extends Plugin_Exception {

    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        public readonly int $processed_count = 0
    ) {
        parent::__construct( $message, $code, $previous );
    }
}
