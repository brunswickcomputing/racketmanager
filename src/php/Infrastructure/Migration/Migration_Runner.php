<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration;

use Racketmanager\Application\Admin\DTO\Database_Upgrade_Result;
use Racketmanager\Application\Admin\Exceptions\Database_Upgrade_Failed_Exception;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Throwable;
use wpdb;

/**
 * Runs pending versioned migrations in order.
 *
 * Steps access the database through Checked_Database, which throws on every failed query.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final readonly class Migration_Runner {
    /**
     * @param Option_Service       $option_service Option service.
     * @param wpdb                 $wpdb           Database connection (HTML error display is silenced during a run).
     * @param Abstract_Migration[] $migrations     Migrations in ascending version order.
     * @param string               $target_version dbversion written on full success.
     */
    public function __construct(
        private Option_Service $option_service,
        private wpdb $wpdb,
        private array $migrations,
        private string $target_version,
    ) {
    }

    /**
     * Run all pending migrations.
     *
     * @return Database_Upgrade_Result
     * @throws Database_Upgrade_Failed_Exception When a step fails.
     */
    public function run(): Database_Upgrade_Result {
        $options   = $this->option_service->get_options();
        $installed = $options['dbversion'] ?? null;
        $log       = array();
        $applied   = array();

        $previous_show           = $this->wpdb->show_errors;
        $this->wpdb->show_errors = false;
        try {
            foreach ( $this->migrations as $migration ) {
                $version = $migration->version();
                if ( null !== $installed && ! version_compare( (string) $installed, $version, '<' ) ) {
                    continue;
                }
                try {
                    $migration->up();
                } catch ( Throwable $e ) {
                    $log = array_merge( $log, $migration->drain_log() );
                    throw new Database_Upgrade_Failed_Exception( $version, $e->getMessage(), $log, $applied, $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                }
                $log       = array_merge( $log, $migration->drain_log() );
                $applied[] = $version;
            }
        } finally {
            $this->wpdb->show_errors = $previous_show;
        }

        $options['dbversion']   = $this->target_version;
        $this->wpdb->last_error = '';
        try {
            $this->option_service->update_plugin_options( $options );
        } catch ( Throwable $e ) {
            throw new Database_Upgrade_Failed_Exception( $this->target_version, $e->getMessage(), $log, $applied, $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $write_error = $this->take_last_error();
        if ( '' !== $write_error ) {
            throw new Database_Upgrade_Failed_Exception( $this->target_version, $write_error, $log, $applied ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        return new Database_Upgrade_Result( $log, $applied );
    }

    /**
     * Returns and clears the connection's last error.
     *
     * @return string
     */
    private function take_last_error(): string {
        $error                  = $this->wpdb->last_error;
        $this->wpdb->last_error = '';
        return $error;
    }
}
