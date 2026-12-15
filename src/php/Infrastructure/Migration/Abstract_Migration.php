<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration;

/**
 * Base class for a single versioned database migration.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
abstract class Abstract_Migration {
    /**
     * Progress lines collected during up().
     *
     * @var string[]
     */
    private array $log = array();

    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    abstract public function version(): string;

    /**
     * Apply the migration.
     *
     * @return void
     */
    abstract public function up(): void;

    /**
     * Return and clear the progress lines recorded so far.
     *
     * @return string[]
     */
    final public function drain_log(): array {
        $lines     = $this->log;
        $this->log = array();
        return $lines;
    }

    /**
     * Record a progress line.
     *
     * @param string $line Message.
     *
     * @return void
     */
    final protected function log( string $line ): void {
        $this->log[] = $line;
    }
}
