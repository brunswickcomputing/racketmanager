<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Request_Context;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

#[AllowMockObjectsWithoutExpectations]
final class Request_Context_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET = [];
        Request_Context::set_query_vars( null );
    }

    protected function tearDown(): void {
        $_POST = [];
        $_REQUEST = [];
        Request_Context::set_query_vars( null );
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_player_id_returns_explicit_id(): void {
        $this->assertSame( '123', Request_Context::player_id( 123 ) );
        $this->assertSame( 'roger-federer', Request_Context::player_id( 'roger-federer' ) );
    }

    public function test_player_id_reads_from_get_parameter(): void {
        $_GET['player'] = 'rafael-nadal';

        $query_vars = $this->createMock( Query_Vars_Interface::class );
        $query_vars->expects( $this->never() )->method( 'get' );

        $result = Request_Context::player_id( null, $query_vars );
        $this->assertSame( 'rafael nadal', $result );
    }

    public function test_player_id_reads_from_passed_query_vars(): void {
        $query_vars = $this->createMock( Query_Vars_Interface::class );
        $query_vars->expects( $this->once() )
            ->method( 'has' )
            ->with( 'player' )
            ->willReturn( true );
        $query_vars->expects( $this->once() )
            ->method( 'get' )
            ->with( 'player' )
            ->willReturn( 'novak-djokovic' );

        $result = Request_Context::player_id( null, $query_vars );
        $this->assertSame( 'novak djokovic', $result );
    }

    public function test_player_id_reads_from_static_query_vars(): void {
        $query_vars = $this->createMock( Query_Vars_Interface::class );
        $query_vars->expects( $this->once() )
            ->method( 'has' )
            ->with( 'player' )
            ->willReturn( true );
        $query_vars->expects( $this->once() )
            ->method( 'get' )
            ->with( 'player' )
            ->willReturn( 'carlos-alcaraz' );

        Request_Context::set_query_vars( $query_vars );

        $result = Request_Context::player_id();
        $this->assertSame( 'carlos alcaraz', $result );
    }

    public function test_player_id_returns_null_when_not_found(): void {
        $query_vars = $this->createMock( Query_Vars_Interface::class );
        $query_vars->method( 'has' )->willReturn( false );

        $this->assertNull( Request_Context::player_id( null, $query_vars ) );
        $this->assertNull( Request_Context::player_id() );
    }

    public function test_tab_reads_from_get_parameter(): void {
        $_GET['tab'] = 'matches';

        $query_vars = $this->createMock( Query_Vars_Interface::class );
        $query_vars->expects( $this->never() )->method( 'get' );

        $result = Request_Context::tab( $query_vars );
        $this->assertSame( 'matches', $result );
    }

    public function test_tab_reads_from_passed_query_vars(): void {
        $query_vars = $this->createMock( Query_Vars_Interface::class );
        $query_vars->expects( $this->once() )
            ->method( 'has' )
            ->with( 'tab' )
            ->willReturn( true );
        $query_vars->expects( $this->once() )
            ->method( 'get' )
            ->with( 'tab' )
            ->willReturn( 'draws' );

        $result = Request_Context::tab( $query_vars );
        $this->assertSame( 'draws', $result );
    }

    public function test_tab_reads_from_static_query_vars(): void {
        $query_vars = $this->createMock( Query_Vars_Interface::class );
        $query_vars->expects( $this->once() )
            ->method( 'has' )
            ->with( 'tab' )
            ->willReturn( true );
        $query_vars->expects( $this->once() )
            ->method( 'get' )
            ->with( 'tab' )
            ->willReturn( 'overview' );

        Request_Context::set_query_vars( $query_vars );

        $result = Request_Context::tab();
        $this->assertSame( 'overview', $result );
    }

    public function test_tab_returns_null_when_not_found(): void {
        $this->assertNull( Request_Context::tab() );
    }

    public function test_post_and_request_helpers_return_superglobals(): void {
        $_POST = [ 'test_field' => 'value1' ];
        $_REQUEST = [ 'nonce_field' => 'value2' ];

        $this->assertSame( [ 'test_field' => 'value1' ], Request_Context::post() );
        $this->assertSame( [ 'nonce_field' => 'value2' ], Request_Context::request() );

        $_POST = [];
        $_REQUEST = [];
    }
}
