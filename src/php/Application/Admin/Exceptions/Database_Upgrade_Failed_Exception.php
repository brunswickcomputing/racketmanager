<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown when a database upgrade step fails; keeps progress made before the failure.
 *
 * @package RacketManager
 * @subpackage Application/Admin/Exceptions
 */
final class Database_Upgrade_Failed_Exception extends RuntimeException {
    /**
     * @param string         $failed_version Version that failed.
     * @param string         $reason         Failure message.
     * @param string[]       $log            Progress lines up to and including the failure.
     * @param string[]       $applied        Versions completed before the failure.
     * @param Throwable|null $previous       Original error.
     */
    public function __construct(
        private readonly string $failed_version,
        string $reason,
        private readonly array $log = array(),
        private readonly array $applied = array(),
        ?Throwable $previous = null,
    ) {
        parent::__construct( $reason, 0, $previous );
    }

    /**
     * @return string
     */
    public function failed_version(): string {
        return $this->failed_version;
    }

    /**
     * @return string[]
     */
    public function log(): array {
        return $this->log;
    }

    /**
     * @return string[]
     */
    public function applied_versions(): array {
        return $this->applied;
    }
}
