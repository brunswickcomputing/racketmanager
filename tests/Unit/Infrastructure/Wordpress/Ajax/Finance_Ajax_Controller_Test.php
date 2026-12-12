<?php

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Ajax;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Shortcode_View_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Controller;
use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\RacketManager;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

class Finance_Ajax_Controller_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET  = array();
        $_POST = array();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_get_request_merges_get_and_post_with_post_precedence(): void {
        $_GET  = array( 'shared' => 'from_get', 'only_get' => 'get_val' );
        $_POST = array( 'shared' => 'from_post', 'only_post' => 'post_val' );

        $controller = new Finance_Ajax_Controller( $this->createStub( RacketManager::class ), new Wp_Http_Request() );
        $request    = $controller->get_request();

        $this->assertSame( 'from_post', $request['shared'] );
        $this->assertSame( 'get_val', $request['only_get'] );
        $this->assertSame( 'post_val', $request['only_post'] );
    }

    public function test_show_purchase_order_modal_passes_request_to_adapter(): void {
        $_POST = array( 'security' => 'test_nonce', 'invoiceId' => 42, 'modal' => 'poModal' );

        $adapter = $this->createMock( Finance_Ajax_Adapter::class );
        $adapter->expects( $this->once() )
            ->method( 'show_purchase_order_modal' )
            ->with(
                $this->callback(
                    function ( array $req ) {
                        return ( $req['invoiceId'] ?? 0 ) === 42 && ( $req['modal'] ?? '' ) === 'poModal';
                    }
                )
            )
            ->willReturn( new Json_Result( '<div>po</div>', 200 ) );

        $controller = new Finance_Ajax_Controller( $this->createStub( RacketManager::class ), new Wp_Http_Request(), $adapter );
        $this->expectOutputString( '<div>po</div>' );
        $controller->show_purchase_order_modal();
    }

    public function test_get_adapter_returns_typed_adapter_registered_in_container(): void {
        $adapter   = $this->createStub( Finance_Ajax_Adapter::class );
        $container = new Simple_Container();
        $container->set( Finance_Ajax_Adapter::class, fn() => $adapter );

        $racketmanager            = $this->createStub( RacketManager::class );
        $racketmanager->container = $container;

        $this->assertSame( $adapter, $this->get_adapter( new Finance_Ajax_Controller( $racketmanager, new Wp_Http_Request() ) ) );
    }

    public function test_get_adapter_builds_fallback_from_typed_collaborators_without_autowiring_racketmanager(): void {
        $container = new Simple_Container();
        $container->set( Finance_Service::class, fn() => $this->createStub( Finance_Service::class ) );
        $container->set( Shortcode_View_Presenter_Interface::class, fn() => $this->createStub( Shortcode_View_Presenter_Interface::class ) );

        $racketmanager            = $this->createStub( RacketManager::class );
        $racketmanager->container = $container;

        $adapter = $this->get_adapter( new Finance_Ajax_Controller( $racketmanager, new Wp_Http_Request() ) );

        $this->assertInstanceOf( Finance_Ajax_Adapter::class, $adapter );
    }

    private function get_adapter( Finance_Ajax_Controller $controller ): Finance_Ajax_Adapter {
        return ( new \ReflectionMethod( Finance_Ajax_Controller::class, 'get_adapter' ) )->invoke( $controller );
    }

    public function test_set_purchase_order_passes_request_to_adapter(): void {
        $_POST = array( 'racketmanager_nonce' => 'test_nonce', 'invoiceId' => 42, 'purchaseOrder' => 'PO-123' );

        $adapter = $this->createMock( Finance_Ajax_Adapter::class );
        $adapter->expects( $this->once() )
            ->method( 'set_purchase_order' )
            ->with(
                $this->callback(
                    function ( array $req ) {
                        return ( $req['invoiceId'] ?? 0 ) === 42 && ( $req['purchaseOrder'] ?? '' ) === 'PO-123';
                    }
                )
            )
            ->willReturn( new Json_Result( array( 'msg' => 'ok' ), 200 ) );

        $controller = new Finance_Ajax_Controller( $this->createStub( RacketManager::class ), new Wp_Http_Request(), $adapter );
        $this->expectOutputString( '{"msg":"ok"}' );
        $controller->set_purchase_order();
    }
}
