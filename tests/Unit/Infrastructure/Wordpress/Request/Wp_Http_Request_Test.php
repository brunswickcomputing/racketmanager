<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

final class Wp_Http_Request_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Wp_Http_Request $request;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $this->request = new Wp_Http_Request();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_implements_http_request_interface(): void {
        $this->assertInstanceOf( Http_Request_Interface::class, $this->request );
    }

    public function test_query_returns_live_get_array(): void {
        $_GET = [ 'page' => 'competitions' ];
        $this->assertSame( [ 'page' => 'competitions' ], $this->request->query() );

        $_GET['season'] = '2025';
        $this->assertSame( [ 'page' => 'competitions', 'season' => '2025' ], $this->request->query() );
    }

    public function test_post_returns_live_post_array(): void {
        $_POST = [ 'action' => 'save' ];
        $this->assertSame( [ 'action' => 'save' ], $this->request->post() );

        $_POST['id'] = '10';
        $this->assertSame( [ 'action' => 'save', 'id' => '10' ], $this->request->post() );
    }

    public function test_input_merges_get_and_post_with_post_precedence(): void {
        $_GET  = [
            'filter' => 'active',
            'action' => 'view',
        ];
        $_POST = [
            'action' => 'update',
            'nonce'  => 'xyz',
        ];

        $expected = [
            'filter' => 'active',
            'action' => 'update',
            'nonce'  => 'xyz',
        ];

        $this->assertSame( $expected, $this->request->input() );
    }

    public function test_request_returns_live_request_array(): void {
        $_REQUEST = [ 'tab' => 'matches' ];
        $this->assertSame( [ 'tab' => 'matches' ], $this->request->request() );

        $_REQUEST['match_id'] = '42';
        $this->assertSame( [ 'tab' => 'matches', 'match_id' => '42' ], $this->request->request() );
    }

    public function test_files_returns_live_files_array(): void {
        $_FILES = [
            'import_file' => [
                'name'     => 'teams.csv',
                'type'     => 'text/csv',
                'tmp_name' => '/tmp/php123',
                'error'    => 0,
                'size'     => 1024,
            ],
        ];

        $this->assertSame( $_FILES, $this->request->files() );
    }

    public function test_server_returns_live_server_array(): void {
        $_SERVER['HTTP_HOST'] = 'example.com';
        $this->assertArrayHasKey( 'HTTP_HOST', $this->request->server() );
        $this->assertSame( 'example.com', $this->request->server()['HTTP_HOST'] );
    }

    public function test_query_value_returns_value_or_null_when_absent(): void {
        $_GET = [
            'string_key' => 'hello',
            'zero_key'   => 0,
            'empty_key'  => '',
        ];

        $this->assertSame( 'hello', $this->request->query_value( 'string_key' ) );
        $this->assertSame( 0, $this->request->query_value( 'zero_key' ) );
        $this->assertSame( '', $this->request->query_value( 'empty_key' ) );
        $this->assertNull( $this->request->query_value( 'missing_key' ) );
    }

    public function test_server_value_returns_string_or_null_when_absent(): void {
        $_SERVER['HTTP_STRIPE_SIGNATURE'] = 'sig_test_123';
        $_SERVER['SERVER_PORT']           = 8080;

        $this->assertSame( 'sig_test_123', $this->request->server_value( 'HTTP_STRIPE_SIGNATURE' ) );
        $this->assertSame( '8080', $this->request->server_value( 'SERVER_PORT' ) );
        $this->assertNull( $this->request->server_value( 'HTTP_MISSING_HEADER' ) );
    }

    public function test_method_and_is_post_with_post_method(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $this->assertSame( 'POST', $this->request->method() );
        $this->assertTrue( $this->request->is_post() );
    }

    public function test_method_and_is_post_with_lowercase_post(): void {
        $_SERVER['REQUEST_METHOD'] = 'post';

        $this->assertSame( 'POST', $this->request->method() );
        $this->assertTrue( $this->request->is_post() );
    }

    public function test_method_and_is_post_with_get_method(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->assertSame( 'GET', $this->request->method() );
        $this->assertFalse( $this->request->is_post() );
    }

    public function test_method_and_is_post_when_request_method_missing(): void {
        unset( $_SERVER['REQUEST_METHOD'] );

        $this->assertSame( '', $this->request->method() );
        $this->assertFalse( $this->request->is_post() );
    }

    public function test_live_reads_reflect_superglobal_changes_after_instantiation(): void {
        $_GET  = [];
        $_POST = [];
        unset( $_SERVER['REQUEST_METHOD'] );

        $request = new Wp_Http_Request();

        $this->assertSame( [], $request->query() );
        $this->assertSame( [], $request->post() );
        $this->assertSame( [], $request->input() );
        $this->assertSame( '', $request->method() );
        $this->assertFalse( $request->is_post() );

        $_GET['q']                 = 'search_term';
        $_POST['token']            = 'secret';
        $_SERVER['REQUEST_METHOD'] = 'post';

        $this->assertSame( [ 'q' => 'search_term' ], $request->query() );
        $this->assertSame( 'search_term', $request->query_value( 'q' ) );
        $this->assertSame( [ 'token' => 'secret' ], $request->post() );
        $this->assertSame( [ 'q' => 'search_term', 'token' => 'secret' ], $request->input() );
        $this->assertSame( 'POST', $request->method() );
        $this->assertTrue( $request->is_post() );
    }
}
