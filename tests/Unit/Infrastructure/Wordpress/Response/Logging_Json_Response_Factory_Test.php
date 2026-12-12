<?php

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Response;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Infrastructure\Wordpress\Response\Logging_Json_Response_Factory;
use Racketmanager\Application\Ports\Json_Result;

class Logging_Json_Response_Factory_Test extends TestCase {
    private MockObject|Json_Response_Factory_Interface $factory;
    private Logging_Json_Response_Factory $logging_factory;

    protected function setUp(): void {
        $this->factory = $this->createMock( Json_Response_Factory_Interface::class );
        $this->logging_factory = new Logging_Json_Response_Factory( $this->factory );
    }

    public function test_create_success_response_delegates(): void {
        $data = [ 'test' => 'data' ];
        $response = new Json_Result( $data );
        $this->factory->expects( $this->once() )
            ->method( 'create_success_response' )
            ->with( $data, 200 )
            ->willReturn( $response );

        $result = $this->logging_factory->create_success_response( $data );
        $this->assertSame( $response, $result );
    }

    public function test_create_error_response_delegates_and_logs(): void {
        $data = [ 'error' => 'msg' ];
        $response = new Json_Result( $data );

        $this->factory->expects( $this->once() )
            ->method( 'create_error_response' )
            ->with( $data, 400 )
            ->willReturn( $response );

        $result = $this->logging_factory->create_error_response( $data, 400 );
        $this->assertSame( $response, $result );
    }

    public function test_create_raw_response_delegates(): void {
        $content = '<html lang="">test</html>';
        $response = new Json_Result( $content );
        $this->factory->expects( $this->once() )
            ->method( 'create_raw_response' )
            ->with( $content, 200 )
            ->willReturn( $response );

        $result = $this->logging_factory->create_raw_response( $content );
        $this->assertSame( $response, $result );
    }
}
