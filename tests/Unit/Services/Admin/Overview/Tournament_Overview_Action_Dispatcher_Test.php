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

    public function test_contact_team_pending_passes_guard_and_reaches_handler(): void {
        $dto    = new \Racketmanager\Application\Admin\DTO\Overview\Tournament_Overview_Action_Request_DTO( 9, array( 'contactTeamPending' => '1' ) );
        $result = new \Racketmanager\Application\Admin\DTO\Action_Result_DTO();

        $handler = $this->createMock( Tournament_Overview_Action_Handler_Interface::class );
        $handler->expects( self::once() )->method( 'contact_teams' )->with( $dto )->willReturn( $result );
        $guard = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_contact-teams-preview', 'edit_teams' );

        $dispatcher = new Tournament_Overview_Action_Dispatcher( $handler, $guard );

        self::assertSame( $result, $dispatcher->handle( $dto ) );
    }
}
