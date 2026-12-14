<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Cli;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Cli\Migrate_Serialized_Data_Command;
use Racketmanager\Infrastructure\Migration\Migration_Summary;
use Racketmanager\Infrastructure\Migration\Migration_Table_Result;
use Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service;
use Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap;
use Racketmanager\Services\Container\Simple_Container;
use WP_CLI;
use wpdb;

#[AllowMockObjectsWithoutExpectations]
final class Migrate_Serialized_Data_Command_Test extends TestCase {

    private Serialized_Data_Migration_Service&MockObject $migration_service;

    protected function setUp(): void {
        parent::setUp();
        $this->migration_service = $this->createMock( Serialized_Data_Migration_Service::class );
        WP_CLI::reset();
    }

    protected function tearDown(): void {
        Plugin_Bootstrap::reset();
        WP_CLI::reset();
        parent::tearDown();
    }

    public function test_construct_resolves_service_from_bootstrapped_container(): void {
        $container = $this->createMock( Simple_Container::class );
        $container->expects( self::once() )
            ->method( 'get' )
            ->with( Serialized_Data_Migration_Service::class )
            ->willReturn( $this->migration_service );

        Plugin_Bootstrap::set_container( $container );

        $command = new Migrate_Serialized_Data_Command();
        self::assertInstanceOf( Migrate_Serialized_Data_Command::class, $command );
    }

    public function test_construct_resolves_service_from_explicit_container(): void {
        $container = $this->createMock( Simple_Container::class );
        $container->expects( self::once() )
            ->method( 'get' )
            ->with( Serialized_Data_Migration_Service::class )
            ->willReturn( $this->migration_service );

        $command = new Migrate_Serialized_Data_Command( $container );
        self::assertInstanceOf( Migrate_Serialized_Data_Command::class, $command );
    }

    public function test_construct_uses_injected_service_without_container(): void {
        $command = new Migrate_Serialized_Data_Command( null, $this->migration_service );
        self::assertInstanceOf( Migrate_Serialized_Data_Command::class, $command );
    }

    public function test_invoke_executes_migration_and_logs_results(): void {
        $table_result = new Migration_Table_Result(
            table: 'wp_racketmanager_competitions',
            scanned_rows: 5,
            migrated_rows: 2,
            migrated_fields: 3,
            errors: []
        );

        $summary = new Migration_Summary(
            dry_run: false,
            total_scanned: 5,
            total_migrated_rows: 2,
            total_migrated_fields: 3,
            errors: [],
            table_results: [ 'wp_racketmanager_competitions' => $table_result ]
        );

        $this->migration_service->expects( self::once() )
            ->method( 'migrate_all' )
            ->with( 100, false, self::callback( 'is_callable' ), null )
            ->willReturn( $summary );

        $command = new Migrate_Serialized_Data_Command( null, $this->migration_service );
        $command( [], [] );

        self::assertContains( 'Starting serialized data migration (batch size: 100)...', WP_CLI::$logs );
        self::assertContains( 'Table wp_racketmanager_competitions: scanned 5 rows, migrated 2 rows (3 columns converted)', WP_CLI::$logs );
        self::assertNotEmpty( WP_CLI::$successes );
        self::assertContains( 'Migration completed: 5 total rows scanned, 2 rows (3 columns) migrated across 1 tables with 0 error(s).', WP_CLI::$successes );
        self::assertEmpty( WP_CLI::$errors );
    }

    public function test_invoke_handles_dry_run_flag(): void {
        $table_result = new Migration_Table_Result(
            table: 'wp_racketmanager_tournaments',
            scanned_rows: 10,
            migrated_rows: 4,
            migrated_fields: 4,
            errors: []
        );

        $summary = new Migration_Summary(
            dry_run: true,
            total_scanned: 10,
            total_migrated_rows: 4,
            total_migrated_fields: 4,
            errors: [],
            table_results: [ 'wp_racketmanager_tournaments' => $table_result ]
        );

        $this->migration_service->expects( self::once() )
            ->method( 'migrate_all' )
            ->with( 50, true, self::callback( 'is_callable' ), 'tournaments' )
            ->willReturn( $summary );

        $command = new Migrate_Serialized_Data_Command( null, $this->migration_service );
        $command( [], [ 'dry-run' => true, 'batch-size' => '50', 'table' => 'tournaments' ] );

        self::assertContains( 'Starting serialized data migration [DRY RUN] (batch size: 50)...', WP_CLI::$logs );
        self::assertContains( 'Table wp_racketmanager_tournaments: scanned 10 rows, would migrate 4 rows (4 columns converted)', WP_CLI::$logs );
        self::assertContains( 'Dry run completed: 10 total rows scanned, 4 rows (4 columns) would be migrated across 1 tables with 0 error(s).', WP_CLI::$successes );
        self::assertEmpty( WP_CLI::$errors );
    }

    public function test_invoke_handles_invalid_table_filter_exception(): void {
        $this->migration_service->expects( self::once() )
            ->method( 'migrate_all' )
            ->willThrowException( new InvalidArgumentException( 'Unknown target table: invalid_table' ) );

        $command = new Migrate_Serialized_Data_Command( null, $this->migration_service );
        $command( [], [ 'table' => 'invalid_table' ] );

        self::assertContains( 'Unknown target table: invalid_table', WP_CLI::$errors );
        self::assertEmpty( WP_CLI::$successes );
    }

    public function test_invoke_reports_skipped_tables_and_errors(): void {
        $skipped_table = new Migration_Table_Result(
            table: 'wp_racketmanager_missing',
            skipped: true,
            message: 'Table does not exist'
        );

        $failed_table = new Migration_Table_Result(
            table: 'wp_racketmanager_broken',
            scanned_rows: 1,
            migrated_rows: 0,
            migrated_fields: 0,
            errors: [ 'Failed to unserialize row 1' ]
        );

        $summary = new Migration_Summary(
            dry_run: false,
            total_scanned: 1,
            total_migrated_rows: 0,
            total_migrated_fields: 0,
            errors: [ 'Failed to unserialize row 1' ],
            table_results: [
                'wp_racketmanager_missing' => $skipped_table,
                'wp_racketmanager_broken'  => $failed_table,
            ]
        );

        $this->migration_service->expects( self::once() )
            ->method( 'migrate_all' )
            ->willReturn( $summary );

        $command = new Migrate_Serialized_Data_Command( null, $this->migration_service );
        $command( [], [] );

        self::assertContains( 'Table wp_racketmanager_missing: skipped (Table does not exist)', WP_CLI::$logs );
        self::assertContains( 'Table wp_racketmanager_broken: scanned 1 rows, migrated 0 rows (0 columns converted) with 1 errors', WP_CLI::$logs );
        self::assertContains( 'Failed to unserialize row 1', WP_CLI::$warnings );
        self::assertContains( 'Migration completed: 1 total rows scanned, 0 rows (0 columns) migrated across 2 tables with 1 error(s).', WP_CLI::$errors );
        self::assertEmpty( WP_CLI::$successes );
    }

    public function test_constructor_throws_without_container(): void {
        \Racketmanager\Infrastructure\Wordpress\Bootstrap\Plugin_Bootstrap::reset();
        $this->expectException( \LogicException::class );
        $this->expectExceptionMessage( 'Container is required to resolve the migration service.' );
        new Migrate_Serialized_Data_Command();
    }
}
