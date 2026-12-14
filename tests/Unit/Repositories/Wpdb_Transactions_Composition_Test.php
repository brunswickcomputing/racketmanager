<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Transaction_Exception;
use Racketmanager\Infrastructure\Wordpress\Wpdb_Transaction_Manager;
use Racketmanager\Repositories\Concerns\Transaction_State;
use Racketmanager\Repositories\Concerns\Wpdb_Transactions;
use RuntimeException;
use Throwable;
use wpdb;

/**
 * Repository transactions must use savepoints inside an outer transaction.
 */
final class Wpdb_Transactions_Composition_Test extends TestCase {
    /**
     * @return array{wpdb, object}
     */
    private function connection_and_repository(): array {
        $db = new class() extends wpdb {
            /** @var array<int, string> */
            public array $statements = array();
            /** @var array<string, int> */
            public array $fail_next = array();

            public function __construct() {}

            public function query( $sql ) {
                $this->statements[] = $sql;
                if ( ( $this->fail_next[ $sql ] ?? 0 ) > 0 ) {
                    --$this->fail_next[ $sql ];
                    $this->last_error = 'statement failed';
                    return false;
                }
                return 1;
            }
        };
        $repo = new class( $db ) {
            use Wpdb_Transactions;

            public function __construct( private readonly wpdb $wpdb ) {}

            public function unit( bool $fail = false, ?callable $work = null ): void {
                $this->begin_transaction();
                try {
                    $work?->__invoke();
                    if ( $fail ) {
                        $this->rollback();
                        return;
                    }
                    $this->commit();
                } catch ( Throwable $e ) {
                    $this->rollback();
                    throw $e;
                }
            }
        };
        return array( $db, $repo );
    }

    public function test_standalone_uses_real_transaction(): void {
        [ $db, $repo ] = $this->connection_and_repository();
        $repo->unit();
        self::assertSame( array( 'START TRANSACTION', 'COMMIT' ), $db->statements );
    }

    public function test_manager_and_repository_commit_and_nested_stack_order(): void {
        [ $db, $repo ] = $this->connection_and_repository();
        $manager      = new Wpdb_Transaction_Manager( $db );
        $manager->run( static fn() => $repo->unit( false, static fn() => $repo->unit() ) );
        self::assertSame(
            array( 'START TRANSACTION', 'SAVEPOINT rm_sp_1', 'SAVEPOINT rm_sp_2', 'RELEASE SAVEPOINT rm_sp_2', 'RELEASE SAVEPOINT rm_sp_1', 'COMMIT' ),
            $db->statements
        );
        self::assertFalse( Transaction_State::for_connection( $db )->is_outer_active() );
    }

    public function test_manager_can_commit_after_repository_rolls_back_its_own_unit(): void {
        [ $db, $repo ] = $this->connection_and_repository();
        ( new Wpdb_Transaction_Manager( $db ) )->run( static fn() => $repo->unit( true ) );
        self::assertSame(
            array( 'START TRANSACTION', 'SAVEPOINT rm_sp_1', 'ROLLBACK TO SAVEPOINT rm_sp_1', 'COMMIT' ),
            $db->statements
        );
    }

    public function test_outer_exception_after_repository_success_rolls_back(): void {
        [ $db, $repo ] = $this->connection_and_repository();
        try {
            ( new Wpdb_Transaction_Manager( $db ) )->run(
                static function () use ( $repo ): void {
                    $repo->unit();
                    throw new RuntimeException( 'outer failure' );
                }
            );
            self::fail( 'Expected exception' );
        } catch ( RuntimeException $e ) {
            self::assertSame( 'outer failure', $e->getMessage() );
        }
        self::assertSame(
            array( 'START TRANSACTION', 'SAVEPOINT rm_sp_1', 'RELEASE SAVEPOINT rm_sp_1', 'ROLLBACK' ),
            $db->statements
        );
        self::assertFalse( Transaction_State::for_connection( $db )->is_outer_active() );
    }

    public function test_failed_savepoint_cannot_be_swallowed_into_outer_commit(): void {
        [ $db, $repo ]                        = $this->connection_and_repository();
        $db->fail_next['SAVEPOINT rm_sp_1'] = 1;
        $manager                             = new Wpdb_Transaction_Manager( $db );
        try {
            $manager->run(
                static function () use ( $repo ): void {
                    try {
                        $repo->unit();
                    } catch ( RuntimeException $e ) {
                        self::assertStringContainsString( 'SAVEPOINT', $e->getMessage() );
                    }
                }
            );
            self::fail( 'Expected rollback-only exception' );
        } catch ( Transaction_Exception ) {
            self::assertSame( array( 'START TRANSACTION', 'SAVEPOINT rm_sp_1', 'ROLLBACK' ), $db->statements );
        }
        self::assertFalse( Transaction_State::for_connection( $db )->is_outer_active() );
    }

    public function test_failed_rollback_to_savepoint_cannot_be_swallowed_into_outer_commit(): void {
        [ $db, $repo ]                                    = $this->connection_and_repository();
        $db->fail_next['ROLLBACK TO SAVEPOINT rm_sp_1'] = 2;
        try {
            ( new Wpdb_Transaction_Manager( $db ) )->run(
                static function () use ( $repo ): void {
                    try {
                        $repo->unit( true );
                    } catch ( RuntimeException $e ) {
                        self::assertStringContainsString( 'SAVEPOINT', $e->getMessage() );
                    }
                }
            );
            self::fail( 'Expected rollback-only exception' );
        } catch ( Transaction_Exception ) {
            self::assertSame(
                array( 'START TRANSACTION', 'SAVEPOINT rm_sp_1', 'ROLLBACK TO SAVEPOINT rm_sp_1', 'ROLLBACK TO SAVEPOINT rm_sp_1', 'ROLLBACK' ),
                $db->statements
            );
        }
        self::assertFalse( Transaction_State::for_connection( $db )->is_outer_active() );
    }

    public function test_two_connections_and_two_managers_on_same_connection_do_not_clobber_transactions(): void {
        [ $db, $repo ]         = $this->connection_and_repository();
        [ $other, $other_repo ] = $this->connection_and_repository();
        $first                = new Wpdb_Transaction_Manager( $db );
        $second               = new Wpdb_Transaction_Manager( $db );
        $first->run(
            static function () use ( $second, $repo, $other_repo ): void {
                $second->run( static fn() => $repo->unit() );
                $other_repo->unit();
            }
        );
        self::assertSame( array( 'START TRANSACTION', 'SAVEPOINT rm_sp_1', 'RELEASE SAVEPOINT rm_sp_1', 'COMMIT' ), $db->statements );
        self::assertSame( array( 'START TRANSACTION', 'COMMIT' ), $other->statements );
        self::assertFalse( Transaction_State::for_connection( $db )->is_outer_active() );
        self::assertFalse( Transaction_State::for_connection( $other )->is_outer_active() );
    }

    public function test_manager_commit_failure_clears_state_after_repository_unit(): void {
        [ $db, $repo ]            = $this->connection_and_repository();
        $db->fail_next['COMMIT'] = 1;
        $manager                 = new Wpdb_Transaction_Manager( $db );
        try {
            $manager->run( static fn() => $repo->unit() );
            self::fail( 'Expected exception' );
        } catch ( Transaction_Exception ) {
            self::assertSame( array( 'START TRANSACTION', 'SAVEPOINT rm_sp_1', 'RELEASE SAVEPOINT rm_sp_1', 'COMMIT', 'ROLLBACK' ), $db->statements );
        }
        self::assertFalse( Transaction_State::for_connection( $db )->is_outer_active() );
        $manager->run( static fn() => $repo->unit() );
        self::assertSame( array( 'START TRANSACTION', 'SAVEPOINT rm_sp_2', 'RELEASE SAVEPOINT rm_sp_2', 'COMMIT' ), array_slice( $db->statements, 5 ) );
    }

    public function test_manager_rollback_failure_clears_state_after_repository_unit(): void {
        [ $db, $repo ]              = $this->connection_and_repository();
        $db->fail_next['ROLLBACK'] = 1;
        $manager                   = new Wpdb_Transaction_Manager( $db );
        try {
            $manager->run(
                static function () use ( $repo ): void {
                    $repo->unit();
                    throw new RuntimeException( 'original' );
                }
            );
            self::fail( 'Expected exception' );
        } catch ( RuntimeException $e ) {
            self::assertSame( 'original', $e->getMessage() );
        }
        self::assertSame( array( 'START TRANSACTION', 'SAVEPOINT rm_sp_1', 'RELEASE SAVEPOINT rm_sp_1', 'ROLLBACK' ), $db->statements );
        self::assertFalse( Transaction_State::for_connection( $db )->is_outer_active() );
    }
}
