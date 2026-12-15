<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Migration;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Migration\Abstract_Migration;
use Racketmanager\Application\Admin\Exceptions\Database_Upgrade_Failed_Exception;
use Racketmanager\Infrastructure\Migration\Checked_Database;
use Racketmanager\Infrastructure\Migration\Migration_Runner;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use RuntimeException;
use wpdb;

final class Migration_Runner_Test extends TestCase {
    /** @var string[] */
    private array $calls = array();

    private function migration( string $version, ?callable $on_up = null ): Abstract_Migration {
        $calls = &$this->calls;
        return new class( $version, $on_up, $calls ) extends Abstract_Migration {
            public function __construct( private string $v, private $cb, private array &$calls ) {
            }
            public function version(): string {
                return $this->v;
            }
            public function up(): void {
                $this->calls[] = $this->v;
                $this->log( 'starting ' . $this->v );
                if ( $this->cb ) {
                    ( $this->cb )();
                }
            }
        };
    }

    private function db(): wpdb {
        $db              = $this->createStub( wpdb::class );
        $db->last_error  = '';
        $db->show_errors = true;
        $db->suppress_errors = false;
        return $db;
    }

    private function options( ?string $installed, int $expected_updates, ?array &$saved = null ): Option_Service {
        $o = $this->createMock( Option_Service::class );
        $o->method( 'get_options' )->willReturn( null === $installed ? array( 'x' => 1 ) : array( 'dbversion' => $installed ) );
        $o->expects( $this->exactly( $expected_updates ) )->method( 'update_plugin_options' )
            ->willReturnCallback(
                function ( array $opts ) use ( &$saved ) {
                    $saved = $opts;
                    return true;
                }
            );
        return $o;
    }

    public function test_runs_only_pending_in_order_and_updates_dbversion(): void {
        $saved  = null;
        $runner = new Migration_Runner( $this->options( '1.1.0', 1, $saved ), $this->db(), array( $this->migration( '1.0.0' ), $this->migration( '1.2.0' ), $this->migration( '1.3.0' ) ), '1.3.0' );
        $result = $runner->run();
        $this->assertSame( array( '1.2.0', '1.3.0' ), $this->calls );
        $this->assertSame( array( '1.2.0', '1.3.0' ), $result->applied_versions );
        $this->assertSame( array( 'starting 1.2.0', 'starting 1.3.0' ), $result->log );
        $this->assertSame( '1.3.0', $saved['dbversion'] );
    }

    public function test_fresh_install_runs_all(): void {
        $runner = new Migration_Runner( $this->options( null, 1 ), $this->db(), array( $this->migration( '1.0.0' ), $this->migration( '1.1.0' ) ), '1.1.0' );
        $runner->run();
        $this->assertSame( array( '1.0.0', '1.1.0' ), $this->calls );
    }

    public function test_exception_stops_run_and_keeps_dbversion(): void {
        $runner = new Migration_Runner(
            $this->options( '0.1.0', 0 ),
            $this->db(),
            array(
                $this->migration( '1.0.0' ),
                $this->migration(
                    '1.1.0',
                    static function (): void {
                        throw new RuntimeException( 'boom' );
                    }
                ),
                $this->migration( '1.2.0' ),
            ),
            '1.2.0'
        );
        try {
            $runner->run();
            $this->fail( 'Expected exception' );
        } catch ( Database_Upgrade_Failed_Exception $e ) {
            $this->assertSame( '1.1.0', $e->failed_version() );
            $this->assertSame( 'boom', $e->getMessage() );
            $this->assertSame( array( '1.0.0' ), $e->applied_versions() );
            $this->assertSame( array( 'starting 1.0.0', 'starting 1.1.0' ), $e->log() );
        }
        $this->assertSame( array( '1.0.0', '1.1.0' ), $this->calls );
    }

    public function test_first_failed_query_is_not_lost_when_later_query_succeeds(): void {
        $db = $this->db();
        $db->method( 'query' )->willReturnCallback(
            static function ( string $sql ) use ( $db ) {
                $db->last_error = 'CREATE' === $sql ? 'SQL broke' : '';
                $db->last_query = $sql;
                return true;
            }
        );
        $checked = new Checked_Database( $db );
        $runner  = new Migration_Runner(
            $this->options( '0.1.0', 0 ),
            $db,
            array(
                $this->migration(
                    '1.0.0',
                    static function () use ( $checked ): void {
                        $checked->query( 'CREATE' );
                        $checked->query( 'SELECT' );
                    }
                ),
                $this->migration( '1.1.0' ),
            ),
            '1.1.0'
        );
        try {
            $runner->run();
            $this->fail( 'Expected exception' );
        } catch ( Database_Upgrade_Failed_Exception $e ) {
            $this->assertSame( '1.0.0', $e->failed_version() );
            $this->assertSame( 'SQL broke [query: CREATE]', $e->getMessage() );
        }
        $this->assertSame( array( '1.0.0' ), $this->calls );
    }

    public function test_database_error_diagnostic_does_not_repeat_query_or_append_empty_query(): void {
        foreach (
            array(
                array( 'SQL broke: SELECT', 'SELECT', 'SQL broke: SELECT' ),
                array( 'SQL broke', '', 'SQL broke' ),
            ) as $diagnostic
        ) {
            list( $error, $last_query, $expected ) = $diagnostic;
            $db = $this->db();
            $db->method( 'query' )->willReturnCallback(
                static function () use ( $db, $error, $last_query ) {
                    $db->last_error = $error;
                    $db->last_query = $last_query;
                    return false;
                }
            );

            try {
                ( new Checked_Database( $db ) )->query( 'SELECT' );
                $this->fail( 'Expected exception' );
            } catch ( RuntimeException $exception ) {
                $this->assertSame( $expected, $exception->getMessage() );
            }
        }
    }

    public function test_stale_error_does_not_fail_first_step(): void {
        $db             = $this->db();
        $db->last_error = 'old error';
        $db->method( 'query' )->willReturnCallback(
            static function () use ( $db ) {
                $db->last_error = '';
                return true;
            }
        );
        $checked = new Checked_Database( $db );
        $runner  = new Migration_Runner(
            $this->options( '0.1.0', 1 ),
            $db,
            array(
                $this->migration(
                    '1.0.0',
                    static function () use ( $checked ): void {
                        $checked->query( 'SELECT' );
                    }
                ),
            ),
            '1.0.0'
        );
        $this->assertSame( array( '1.0.0' ), $runner->run()->applied_versions );
    }

    public function test_equal_version_is_skipped_and_nothing_pending_still_sets_dbversion(): void {
        $saved  = null;
        $runner = new Migration_Runner( $this->options( '1.1.0', 1, $saved ), $this->db(), array( $this->migration( '1.0.0' ), $this->migration( '1.1.0' ) ), '1.1.0' );
        $result = $runner->run();
        $this->assertSame( array(), $this->calls );
        $this->assertSame( array(), $result->applied_versions );
        $this->assertSame( '1.1.0', $saved['dbversion'] );
    }

    public function test_error_display_is_silenced_during_run_and_restored_after_failure(): void {
        $db     = $this->db();
        $seen   = array();
        $runner = new Migration_Runner(
            $this->options( '0.1.0', 0 ),
            $db,
            array(
                $this->migration(
                    '1.0.0',
                    static function () use ( $db, &$seen ): void {
                        $seen = array( $db->show_errors, $db->suppress_errors );
                        throw new RuntimeException( 'x' );
                    }
                ),
            ),
            '1.0.0'
        );
        try {
            $runner->run();
            $this->fail( 'Expected exception' );
        } catch ( Database_Upgrade_Failed_Exception ) {
            $this->assertSame( array( false, false ), $seen );
        }
        $this->assertTrue( $db->show_errors );
        $this->assertFalse( $db->suppress_errors );
    }

    public function test_dbversion_write_exception_is_typed_failure_with_log(): void {
        $o = $this->createMock( Option_Service::class );
        $o->method( 'get_options' )->willReturn( array( 'dbversion' => '1.0.0' ) );
        $o->expects( $this->once() )->method( 'update_plugin_options' )->willThrowException( new RuntimeException( 'write boom' ) );
        $runner = new Migration_Runner( $o, $this->db(), array( $this->migration( '1.1.0' ) ), '1.1.0' );
        try {
            $runner->run();
            $this->fail( 'Expected exception' );
        } catch ( Database_Upgrade_Failed_Exception $e ) {
            $this->assertSame( '1.1.0', $e->failed_version() );
            $this->assertSame( 'write boom', $e->getMessage() );
            $this->assertSame( array( 'starting 1.1.0' ), $e->log() );
        }
    }

    public function test_dbversion_write_database_error_is_typed_failure_and_stale_error_ignored(): void {
        $db             = $this->db();
        $db->last_error = 'stale';
        $o              = $this->createMock( Option_Service::class );
        $o->method( 'get_options' )->willReturn( array( 'dbversion' => '1.0.0' ) );
        $o->expects( $this->once() )->method( 'update_plugin_options' )->willReturnCallback(
            static function () use ( $db ) {
                $db->last_error = 'write failed';
                return false;
            }
        );
        $runner = new Migration_Runner( $o, $db, array( $this->migration( '1.1.0' ) ), '1.1.0' );
        try {
            $runner->run();
            $this->fail( 'Expected exception' );
        } catch ( Database_Upgrade_Failed_Exception $e ) {
            $this->assertSame( 'write failed', $e->getMessage() );
            $this->assertSame( '1.1.0', $e->failed_version() );
        }
        $this->assertTrue( $db->show_errors );
    }

    public function test_stale_error_is_cleared_before_successful_dbversion_write(): void {
        $db             = $this->db();
        $db->last_error = 'stale';
        $o              = $this->createMock( Option_Service::class );
        $o->method( 'get_options' )->willReturn( array( 'dbversion' => '1.0.0' ) );
        $o->expects( $this->once() )->method( 'update_plugin_options' );
        $runner = new Migration_Runner( $o, $db, array( $this->migration( '1.1.0' ) ), '1.1.0' );

        $result = $runner->run();

        $this->assertSame( array( '1.1.0' ), $result->applied_versions );
    }
}
