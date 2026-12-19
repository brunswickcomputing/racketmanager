<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use Racketmanager\Application\Admin\DTO\Admin_Message_Item;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Admin\Controllers\Clubs_Admin_Controller;
use Racketmanager\Admin\View_Models\Clubs_Page_View_Model;
use Racketmanager\Application\Admin\Commands\Club_Handler;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Services\Admin\Club\Club_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Tests\Helpers\Club_Test_Factory;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Clubs_Admin_Controller_Test extends TestCase {

    private Club_Service $club_service;
    private Player_Service $player_service;
    private Action_Guard_Interface $guard;
    private Clubs_Admin_Controller $controller;

    protected function setUp(): void {
        $this->club_service   = $this->createMock( Club_Service::class );
        $this->player_service = $this->createMock( Player_Service::class );
        $this->guard          = $this->createMock( Action_Guard_Interface::class );

        $dispatcher = new Club_Action_Dispatcher(
            $this->guard,
            new Club_Handler( $this->club_service, $this->club_service, $this->player_service )
        );

        $this->controller = new Clubs_Admin_Controller(
            $this->club_service,
            $dispatcher,
            $this->guard
        );
    }

    public function test_capability_check_fails(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_capability' )
            ->with( 'edit_teams' )
            ->willThrowException( new Invalid_Status_Exception( 'Permission denied' ) );

        $this->expectException( Invalid_Status_Exception::class );

        $this->controller->clubs_page( array(), array() );
    }

    public function test_get_clubs_returns_view_model(): void {
        $club = Club_Test_Factory::create( id: 1, name: 'Test Club' );
        $this->club_service->method( 'get_clubs' )->willReturn( array( $club ) );

        $result = $this->controller->clubs_page( array(), array() );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( Clubs_Page_View_Model::class, $result['view_model'] );
        self::assertCount( 1, $result['view_model']->clubs );
        self::assertSame( $club, $result['view_model']->clubs[0] );
    }

    public function test_post_delete_clubs_dispatches_and_redirects(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'clubs-bulk', 'del_teams' );

        $this->club_service->expects( self::once() )
            ->method( 'remove_club' )
            ->with( 1 );

        $result = $this->controller->clubs_page(
            array(),
            array(
                'doClubDel'  => '1',
                'action'     => 'delete',
                'club'       => array( '1' ),
            )
        );

        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( 'page=racketmanager-clubs', $result['redirect'] );
        self::assertEquals( new Admin_Message_List( array( new Admin_Message_Item( Admin_Message::ITEM_DELETED, array( 'name' => 1 ) ) ) ), $result['message'] );
        self::assertFalse( $result['message_type'] );
    }

    public function test_post_schedule_ratings_dispatches_and_redirects(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'clubs-bulk', 'edit_teams' );

        $this->player_service->expects( self::once() )
            ->method( 'schedule_global_player_ratings' )
            ->willReturn( \Racketmanager\Application\Player\Rating_Schedule_Outcome::Scheduled );

        $result = $this->controller->clubs_page(
            array(),
            array(
                'doSchedulePlayerRatings' => '1',
            )
        );

        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( 'page=racketmanager-clubs', $result['redirect'] );
        self::assertSame( 'player_ratings_calculation_scheduled', $result['message'] );
        self::assertFalse( $result['message_type'] );
    }
}
