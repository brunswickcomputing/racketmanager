<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Migration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service;
use wpdb;

final class Serialized_Data_Read_Failure_Test extends TestCase {
    public function test_failed_batch_select_is_recorded_as_error(): void {
        $db             = $this->createStub( wpdb::class );
        $db->last_error = '';
        $db->method( 'prepare' )->willReturnArgument( 0 );
        $db->method( 'get_var' )->willReturnCallback(
            static function ( string $sql ) use ( $db ) {
                $db->last_error = '';
                return str_contains( $sql, 'COUNT' ) ? '5' : 'found';
            }
        );
        $db->method( 'get_results' )->willReturnCallback(
            static function () use ( $db ) {
                $db->last_error = 'batch select failed';
                return array();
            }
        );
        $result = ( new Serialized_Data_Migration_Service( $db ) )->migrate_table( 'wp_t', array( 'c' ) );
        $this->assertCount( 1, $result->errors );
        $this->assertStringContainsString( 'batch select failed', $result->errors[0] );
        $this->assertStringContainsString( 'wp_t', $result->errors[0] );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function probes(): array {
        return array(
            'table exists' => array( 'SHOW TABLES' ),
            'count'        => array( 'COUNT' ),
            'column probe' => array( "LIKE 'c'" ),
            'id probe'     => array( "LIKE 'id'" ),
        );
    }

    #[DataProvider( 'probes' )]
    public function test_failed_probe_is_single_query_error_without_update( string $failing ): void {
        $db             = $this->createMock( wpdb::class );
        $db->last_error = '';
        $db->method( 'prepare' )->willReturnArgument( 0 );
        $db->method( 'get_var' )->willReturnCallback(
            static function ( string $sql ) use ( $db, $failing ) {
                $db->last_error = '';
                if ( str_contains( $sql, $failing ) ) {
                    $db->last_error = 'probe failed';
                    return null;
                }
                return str_contains( $sql, 'COUNT' ) ? '5' : 'found';
            }
        );
        $db->method( 'get_results' )->willReturn( array() );
        $db->expects( $this->never() )->method( 'update' );

        $result = ( new Serialized_Data_Migration_Service( $db ) )->migrate_table( 'wp_t', array( 'c' ) );

        $this->assertCount( 1, $result->errors );
        $this->assertStringContainsString( 'query failed: probe failed', $result->errors[0] );
    }

    public function test_second_batch_failure_keeps_first_batch_progress_and_errors(): void {
        $db             = $this->createMock( wpdb::class );
        $db->last_error = '';
        $db->method( 'prepare' )->willReturnArgument( 0 );
        $db->method( 'get_var' )->willReturnCallback(
            static function ( string $sql ) {
                return str_contains( $sql, 'COUNT' ) ? '4' : 'found';
            }
        );
        $calls = 0;
        $db->method( 'get_results' )->willReturnCallback(
            static function () use ( $db, &$calls ) {
                ++$calls;
                if ( 1 === $calls ) {
                    return array(
                        (object) array( 'id' => 1, 'c' => 's:1:"a";' ),
                        (object) array( 'id' => 2, 'c' => 'a:1:{i:0;s:5:"abc";' ),
                    );
                }
                $db->last_error = 'second failed';
                return array();
            }
        );
        $db->expects( $this->once() )->method( 'update' )->willReturn( 1 );

        $result = ( new Serialized_Data_Migration_Service( $db ) )->migrate_table( 'wp_t', array( 'c' ), 2 );

        $this->assertSame( 2, $result->scanned_rows );
        $this->assertSame( 1, $result->migrated_rows );
        $this->assertSame( 1, $result->migrated_fields );
        $this->assertCount( 2, $result->errors );
        $this->assertStringContainsString( 'Table wp_t row ID 2 column c:', $result->errors[0] );
        $this->assertStringContainsString( 'second failed', $result->errors[1] );
    }

    public function test_progress_callback_exception_is_not_mislabelled(): void {
        $db             = $this->createStub( wpdb::class );
        $db->last_error = '';
        $db->method( 'prepare' )->willReturnArgument( 0 );
        $db->method( 'get_var' )->willReturnCallback( static fn( string $sql ) => str_contains( $sql, 'COUNT' ) ? '1' : 'found' );
        $db->method( 'get_results' )->willReturn( array( (object) array( 'id' => 1, 'c' => '{"a":1}' ) ) );

        $this->expectException( \RuntimeException::class );
        $this->expectExceptionMessage( 'callback boom' );
        ( new Serialized_Data_Migration_Service( $db ) )->migrate_table(
            'wp_t',
            array( 'c' ),
            100,
            false,
            static function (): void {
                throw new \RuntimeException( 'callback boom' );
            }
        );
    }
}
