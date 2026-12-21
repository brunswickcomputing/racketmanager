<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Admin;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Admin\DTO\Overview\Tournament_Overview_Action_Request_DTO;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Admin\Championship_Admin_Service;
use Racketmanager\Services\Championship_Manager;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Tournament_Service;

require_once __DIR__ . '/../../../wp-stubs.php';

final class Championship_Admin_Service_Contact_Test extends TestCase {
    private function service( Tournament_Service $tournament_service ): Championship_Admin_Service {
        return new Championship_Admin_Service(
            $this->createStub( League_Service::class ),
            $this->createStub( Fixture_Service::class ),
            $tournament_service,
            $this->createStub( League_Team_Repository_Interface::class ),
            $this->createStub( Team_Repository_Interface::class ),
            $this->createStub( Fixture_Repository_Interface::class ),
            new Championship_Manager(
                $this->createStub( \Racketmanager\Services\Result_Service::class ),
                $this->createStub( Fixture_Repository_Interface::class ),
                $this->createStub( League_Service::class ),
                $this->createStub( Event_Repository_Interface::class ),
                $this->createStub( League_Query_Service::class ),
                $this->createStub( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class ),
                $this->createStub( \Racketmanager\Domain\Ports\Clock_Interface::class )
            ),
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( League_Query_Service::class )
        );
    }

    public function test_contact_teams_forwards_pending_flag(): void {
        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->expects( self::once() )
            ->method( 'contact_teams' )
            ->with( 9, 'Hi', false, true )
            ->willReturn( true );

        $result = $this->service( $tournament_service )->contact_teams(
            new Tournament_Overview_Action_Request_DTO( 9, array( 'contactTeamPending' => '1', 'emailMessage' => 'Hi' ) )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
    }

    public function test_contact_teams_without_pending_key_forwards_false(): void {
        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->expects( self::once() )
            ->method( 'contact_teams' )
            ->with( 9, 'Hi', true, false )
            ->willReturn( false );

        $result = $this->service( $tournament_service )->contact_teams(
            new Tournament_Overview_Action_Request_DTO( 9, array( 'contactTeamActive' => '1', 'emailMessage' => 'Hi' ) )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }
}
