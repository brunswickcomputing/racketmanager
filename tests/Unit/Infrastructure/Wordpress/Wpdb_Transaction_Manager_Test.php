<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress;

use ArrayObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Racketmanager\Infrastructure\Wordpress\Transaction_Exception;
use Racketmanager\Infrastructure\Wordpress\Wpdb_Transaction_Manager;

final class Wpdb_Transaction_Manager_Test extends TestCase {
    /**
     * @param array<int, string> $failing Statements that return false.
     * @return array{0: \wpdb, 1: ArrayObject<int, string>}
     */
    private function make_db( array $failing = array() ): array {
        $log = new ArrayObject();
        $db  = new class( $log, $failing ) extends \wpdb {
            public function __construct( private ArrayObject $log, private array $failing ) {}
            public function query( $query ) {
                $this->log[] = $query;
                if ( in_array( $query, $this->failing, true ) ) {
                    $this->last_error = 'db error';
                    return false;
                }
                return 1;
            }
        };
        return array( $db, $log );
    }

    public function test_commits_and_returns_result(): void {
        [ $db, $log ] = $this->make_db();
        $result       = ( new Wpdb_Transaction_Manager( $db ) )->run( static fn() => 42 );
        $this->assertSame( 42, $result );
        $this->assertSame( array( 'START TRANSACTION', 'COMMIT' ), $log->getArrayCopy() );
    }

    public function test_rolls_back_and_rethrows(): void {
        [ $db, $log ] = $this->make_db();
        $manager      = new Wpdb_Transaction_Manager( $db );
        try {
            $manager->run( static fn() => throw new RuntimeException( 'boom' ) );
            $this->fail( 'Expected exception' );
        } catch ( RuntimeException $e ) {
            $this->assertSame( 'boom', $e->getMessage() );
        }
        $this->assertSame( array( 'START TRANSACTION', 'ROLLBACK' ), $log->getArrayCopy() );
        $manager->run( static fn() => 1 );
        $this->assertSame( array( 'START TRANSACTION', 'ROLLBACK', 'START TRANSACTION', 'COMMIT' ), $log->getArrayCopy() );
    }

    public function test_nested_runs_use_single_transaction(): void {
        [ $db, $log ] = $this->make_db();
        $manager      = new Wpdb_Transaction_Manager( $db );
        $manager->run( fn() => $manager->run( static fn() => 1 ) );
        $this->assertSame( array( 'START TRANSACTION', 'COMMIT' ), $log->getArrayCopy() );
    }

    public function test_nested_failure_rolls_back_once(): void {
        [ $db, $log ] = $this->make_db();
        $manager      = new Wpdb_Transaction_Manager( $db );
        try {
            $manager->run( fn() => $manager->run( static fn() => throw new RuntimeException( 'x' ) ) );
            $this->fail( 'Expected exception' );
        } catch ( RuntimeException ) {
            $this->assertSame( array( 'START TRANSACTION', 'ROLLBACK' ), $log->getArrayCopy() );
        }
    }

    public function test_swallowed_nested_failure_does_not_commit(): void {
        [ $db, $log ] = $this->make_db();
        $manager      = new Wpdb_Transaction_Manager( $db );
        try {
            $manager->run(
                function () use ( $manager ) {
                    try {
                        $manager->run( static fn() => throw new RuntimeException( 'inner' ) );
                    } catch ( RuntimeException ) {
                        return 'swallowed';
                    }
                }
            );
            $this->fail( 'Expected exception' );
        } catch ( Transaction_Exception ) {
            $this->assertSame( array( 'START TRANSACTION', 'ROLLBACK' ), $log->getArrayCopy() );
        }
        $manager->run( static fn() => 1 );
        $this->assertSame( 'COMMIT', $log[ count( $log ) - 1 ] );
    }

    public function test_begin_failure_does_not_run_work(): void {
        [ $db, $log ] = $this->make_db( array( 'START TRANSACTION' ) );
        $manager      = new Wpdb_Transaction_Manager( $db );
        $ran          = false;
        try {
            $manager->run(
                static function () use ( &$ran ) {
                    $ran = true;
                }
            );
            $this->fail( 'Expected exception' );
        } catch ( Transaction_Exception $e ) {
            $this->assertStringContainsString( 'db error', $e->getMessage() );
        }
        $this->assertFalse( $ran );
        $this->assertSame( array( 'START TRANSACTION' ), $log->getArrayCopy() );
    }

    public function test_commit_failure_rolls_back_and_throws(): void {
        [ $db, $log ] = $this->make_db( array( 'COMMIT' ) );
        $manager      = new Wpdb_Transaction_Manager( $db );
        try {
            $manager->run( static fn() => 1 );
            $this->fail( 'Expected exception' );
        } catch ( Transaction_Exception $e ) {
            $this->assertStringContainsString( 'db error', $e->getMessage() );
        }
        $this->assertSame( array( 'START TRANSACTION', 'COMMIT', 'ROLLBACK' ), $log->getArrayCopy() );
    }

    public function test_rollback_failure_preserves_original_exception(): void {
        [ $db ]  = $this->make_db( array( 'ROLLBACK' ) );
        $manager = new Wpdb_Transaction_Manager( $db );
        try {
            $manager->run( static fn() => throw new RuntimeException( 'original' ) );
            $this->fail( 'Expected exception' );
        } catch ( RuntimeException $e ) {
            $this->assertSame( 'original', $e->getMessage() );
        }
    }
}
