<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Admin\Overview;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Overview_Action_Handler_Interface;
use Racketmanager\Services\Admin\Overview\Tournament_Overview_Action_Dispatcher;

final class Tournament_Overview_Action_Dispatcher_Test extends TestCase {
    public function test_rejects_non_overview_request_dto(): void {
        $handler = $this->createMock( Tournament_Overview_Action_Handler_Interface::class );
        $handler->expects( self::never() )->method( 'contact_teams' );
        $guard = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::never() )->method( 'assert_allowed' );

        $dispatcher = new Tournament_Overview_Action_Dispatcher( $handler, $guard );

        $this->expectException( \InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Expected Tournament_Overview_Action_Request_DTO.' );
        $dispatcher->handle( new \stdClass() );
    }
}
