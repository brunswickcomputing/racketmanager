<?php
declare( strict_types=1 );

namespace Racketmanager\Cli;

use InvalidArgumentException;
use Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service;
use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use Racketmanager\Services\Container\Simple_Container;
use WP_CLI;
use wpdb;

/**
 * CLI command to migrate legacy PHP serialized data in custom database tables to JSON.
 *
 * @package Racketmanager\Cli
 */
class Migrate_Serialized_Data_Command {

    /**
     * Migration service.
     *
     * @var Serialized_Data_Migration_Service
     */
    private Serialized_Data_Migration_Service $migration_service;

    /**
     * Migrate_Serialized_Data_Command constructor.
     *
     * @param Simple_Container|null                  $container         Optional DI container.
     * @param Serialized_Data_Migration_Service|null $migration_service Optional explicit migration service.
     * @param wpdb|null                              $wpdb              Optional explicit database instance.
     */
    public function __construct(
        ?Simple_Container $container = null,
        ?Serialized_Data_Migration_Service $migration_service = null,
        ?wpdb $wpdb = null
    ) {
        if ( null === $migration_service ) {
            $container ??= Plugin_Bootstrap::container();
            if ( null !== $container && $container->has( Serialized_Data_Migration_Service::class ) ) {
                /** @var Serialized_Data_Migration_Service $migration_service */
                $migration_service = $container->get( Serialized_Data_Migration_Service::class );
            } else {
                $db = $wpdb ?? ( ( null !== $container && $container->has_definition( wpdb::class ) ) ? $container->get( wpdb::class ) : ( $GLOBALS['wpdb'] ?? null ) );
                $migration_service = new Serialized_Data_Migration_Service( $db );
            }
        }
        $this->migration_service = $migration_service;
    }

    /**
     * Migrates legacy PHP serialized columns to JSON format across custom database tables.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Simulate the migration without writing changes to the database.
     *
     * [--batch-size=<batch_size>]
     * : Number of records to process per database batch. Default: 100.
     *
     * [--table=<table>]
     * : Specific table name, suffix, or key to migrate (e.g. competitions, racketmanager_tournaments).
     *
     * ## EXAMPLES
     *
     *     # Migrate all tables
     *     wp racketmanager migrate-serialized-data
     *
     *     # Dry run migration with batch size of 500
     *     wp racketmanager migrate-serialized-data --dry-run --batch-size=500
     *
     *     # Migrate only tournaments table
     *     wp racketmanager migrate-serialized-data --table=tournaments
     *
     * @param array<int, string>    $args       Positional CLI arguments.
     * @param array<string, string> $assoc_args Associative CLI options and flags.
     * @return void
     */
    public function __invoke( array $args, array $assoc_args ): void {
        $dry_run    = isset( $assoc_args['dry-run'] );
        $batch_size = isset( $assoc_args['batch-size'] ) ? max( 1, (int) $assoc_args['batch-size'] ) : 100;
        $table      = $assoc_args['table'] ?? null;

        WP_CLI::log(
            sprintf(
                'Starting serialized data migration%s (batch size: %d)...',
                $dry_run ? ' [DRY RUN]' : '',
                $batch_size
            )
        );

        $progress_callback = static function ( string $table_name, int $scanned, int $total, int $migrated ): void {
            WP_CLI::log( sprintf( '  - %s: scanned %d/%d rows (%d to migrate)', $table_name, $scanned, $total, $migrated ) );
        };

        try {
            $summary = $this->migration_service->migrate_all(
                $batch_size,
                $dry_run,
                $progress_callback,
                $table
            );
        } catch ( InvalidArgumentException $e ) {
            WP_CLI::error( $e->getMessage() );
            return;
        }

        foreach ( $summary->table_results as $table_result ) {
            if ( $table_result->skipped ) {
                WP_CLI::log( sprintf( 'Table %s: skipped (%s)', $table_result->table, $table_result->message ) );
                continue;
            }
            WP_CLI::log(
                sprintf(
                    'Table %s: scanned %d rows, %s %d rows (%d columns converted)%s',
                    $table_result->table,
                    $table_result->scanned_rows,
                    $dry_run ? 'would migrate' : 'migrated',
                    $table_result->migrated_rows,
                    $table_result->migrated_fields,
                    ! empty( $table_result->errors ) ? sprintf( ' with %d errors', count( $table_result->errors ) ) : ''
                )
            );
        }

        if ( ! empty( $summary->errors ) ) {
            foreach ( $summary->errors as $error ) {
                if ( method_exists( WP_CLI::class, 'warning' ) ) {
                    WP_CLI::warning( $error );
                } else {
                    WP_CLI::log( 'WARNING: ' . $error );
                }
            }
        }

        $message = sprintf(
            '%s: %d total rows scanned, %d rows (%d columns) %s across %d tables with %d error(s).',
            $summary->dry_run ? 'Dry run completed' : 'Migration completed',
            $summary->total_scanned,
            $summary->total_migrated_rows,
            $summary->total_migrated_fields,
            $summary->dry_run ? 'would be migrated' : 'migrated',
            count( $summary->table_results ),
            count( $summary->errors )
        );

        if ( ! empty( $summary->errors ) ) {
            WP_CLI::error( $message );
        } else {
            WP_CLI::success( $message );
        }
    }
}
