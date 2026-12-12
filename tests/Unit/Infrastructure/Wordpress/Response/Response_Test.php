<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Response;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Infrastructure\Wordpress\Response\Response;

/**
 * Tests mapping of an Application Json_Result to WordPress output.
 *
 * The wp_send_json_success/error branch is not covered: the stubs call die().
 */
final class Response_Test extends TestCase {
    protected function setUp(): void {
        unset( $GLOBALS['wp_stubs_last_status_header'] );
    }

    public function test_raw_result_maps_status_and_body(): void {
        $this->expectOutputString( '<p>hi</p>' );
        Response::from_result( new Json_Result( '<p>hi</p>', 201 ) )->send();
        $this->assertSame( 201, $GLOBALS['wp_stubs_last_status_header'] );
    }

    public function test_json_result_maps_status_and_body(): void {
        $this->expectOutputString( '{"a":1}' );
        Response::from_result( new Json_Result( [ 'a' => 1 ], 201 ) )->send();
        $this->assertSame( 201, $GLOBALS['wp_stubs_last_status_header'] );
    }

    public function test_null_status_does_not_set_status_header(): void {
        $this->expectOutputString( 'x' );
        Response::from_result( new Json_Result( 'x' ) )->send();
        $this->assertArrayNotHasKey( 'wp_stubs_last_status_header', $GLOBALS );
    }

    public function test_null_status_json_does_not_set_status_header(): void {
        $this->expectOutputString( '[1]' );
        Response::from_result( new Json_Result( [ 1 ] ) )->send();
        $this->assertArrayNotHasKey( 'wp_stubs_last_status_header', $GLOBALS );
    }
}
