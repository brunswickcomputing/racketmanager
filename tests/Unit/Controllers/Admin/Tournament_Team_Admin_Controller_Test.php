<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Admin\Controllers\Tournament_Team_Admin_Controller;
use Racketmanager\Admin\View_Models\Tournament_Team_Page_View_Model;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Domain\Team\Team_Factory;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use stdClass;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Team_Admin_Controller_Test extends TestCase {

    private $tournament_service;
    private $league_service;
    private $team_service;
    private $club_service;
    private $guard;
    private $league_query_service;
    private $controller;

    protected function setUp(): void {
        $this->tournament_service = $this->createMock( Tournament_Service::class );
        $this->league_service     = $this->createStub( League_Service::class );
        $this->team_service       = $this->createMock( Team_Service::class );
        $this->club_service       = $this->createStub( Club_Service::class );
        $this->guard              = $this->createStub( Action_Guard_Interface::class );
        $this->league_query_service = $this->createMock( \Racketmanager\Services\Competition\League_Query_Service::class );

        $this->controller = new Tournament_Team_Admin_Controller(
            $this->tournament_service,
            $this->league_service,
            $this->team_service,
            $this->club_service,
            $this->guard,
            $this->league_query_service
        );
    }

    public function test_handle_returns_error_if_no_capability(): void {
        $this->guard->method( 'assert_capability' )->willThrowException( new \Exception( 'No cap' ) );

        $result = $this->controller->handle( [] );

        self::assertEquals( 'No cap', $result['message'] );
    }

    public function test_handle_returns_view_model_for_display(): void {
        $query = [
            'edit'       => '123',
            'tournament' => '456',
        ];

        $tournament = new Tournament();
        $this->tournament_service->expects( self::once() )->method( 'get_tournament' )->with( 456 )->willReturn( $tournament );

        $team_obj = new stdClass();
        $team_obj->id = 123;
        $team_obj->title = 'Test Team';
        $team_obj->team_type = 'C';
        $team = Team_Factory::from_object( $team_obj );

        $this->team_service->expects( self::once() )->method( 'get_team_by_id' )->with( 123 )->willReturn( $team );
        $this->club_service->method( 'get_clubs' )->willReturn( [] );

        $result = $this->controller->handle( $query );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( Tournament_Team_Page_View_Model::class, $result['view_model'] );
    }

    public function test_handle_uses_injected_league_query_service_when_league_given(): void {
        $competition                  = new stdClass();
        $competition->is_player_entry = false;
        $event                        = new \Racketmanager\Domain\Competition\Event();
        $event->set_competition( $competition );
        $league                       = $this->createStub( \Racketmanager\Domain\Competition\League::class );
        League_Test_Factory::set_property( $league, 'event', $event );

        $this->league_service->method( 'get_league' )->willReturn( $league );

        $team_obj            = new stdClass();
        $team_obj->id        = 123;
        $team_obj->title     = 'Test Team';
        $team_obj->team_type = 'C';
        $team                = Team_Factory::from_object( $team_obj );

        $this->league_query_service->expects( self::once() )->method( 'get_team_dtls' )->with( $league, 123 )->willReturn( $team );
        $this->team_service->expects( self::never() )->method( 'get_team_by_id' );
        $this->club_service->method( 'get_clubs' )->willReturn( [] );

        $result = $this->controller->handle( [ 'edit' => '123', 'league_id' => '7', 'season' => '2026' ] );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertSame( $team, $result['view_model']->team );
    }

    public function test_handle_stdclass_passes_through_untouched(): void {
        $competition                  = new stdClass();
        $competition->is_player_entry = false;
        $event                        = new \Racketmanager\Domain\Competition\Event();
        $event->set_competition( $competition );
        $league                       = $this->createStub( \Racketmanager\Domain\Competition\League::class );
        League_Test_Factory::set_property( $league, 'event', $event );

        $this->league_service->method( 'get_league' )->willReturn( $league );

        $team            = new stdClass();
        $team->id        = 123;
        $team->title     = 'Legacy League Team';
        $team->team_type = 'C';

        $this->league_query_service->expects( self::once() )->method( 'get_team_dtls' )->with( $league, 123 )->willReturn( $team );
        $this->club_service->method( 'get_clubs' )->willReturn( [] );

        $result = $this->controller->handle( [ 'edit' => '123', 'league_id' => '7' ] );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertSame( $team, $result['view_model']->team );
        self::assertFalse( property_exists( $result['view_model']->team, 'roster' ) );
    }

    public function test_handle_domain_team_passes_through_untouched(): void {
        $team = Team_Factory::from_array( [ 'id' => 123, 'title' => 'Domain Team' ] );

        $this->team_service->expects( self::once() )->method( 'get_team_by_id' )->with( 123 )->willReturn( $team );
        $this->club_service->method( 'get_clubs' )->willReturn( [] );

        $result = $this->controller->handle( [ 'edit' => '123' ] );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertSame( $team, $result['view_model']->team );
        self::assertFalse( property_exists( $result['view_model']->team, 'roster' ) );
    }

    public function test_handle_returns_error_if_team_not_specified(): void {
        $this->team_service->expects( self::never() )->method( 'get_team_by_id' );

        $result = $this->controller->handle( [] );

        self::assertSame( [ 'message' => 'Team not specified', 'message_type' => true ], $result );
    }

    public function test_handle_returns_error_if_team_not_found(): void {
        $competition                  = new stdClass();
        $competition->is_player_entry = false;
        $event                        = new \Racketmanager\Domain\Competition\Event();
        $event->set_competition( $competition );
        $league                       = $this->createStub( \Racketmanager\Domain\Competition\League::class );
        League_Test_Factory::set_property( $league, 'event', $event );

        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->league_query_service->expects( self::once() )->method( 'get_team_dtls' )->with( $league, 123 )->willReturn( false );

        $result = $this->controller->handle( [ 'edit' => '123', 'league_id' => '7' ] );

        self::assertSame( [ 'message' => 'Team not found', 'message_type' => true ], $result );
    }

    public function test_handle_returns_error_if_tournament_not_found(): void {
        $this->tournament_service->method( 'get_tournament' )->willThrowException( new \Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception( 'Tournament not found' ) );
        $this->team_service->expects( self::never() )->method( 'get_team_by_id' );

        $result = $this->controller->handle( [ 'edit' => '123', 'tournament' => '999' ] );

        self::assertSame( [ 'message' => 'Tournament not found', 'message_type' => true ], $result );
    }

    public function test_handle_uses_player_team_file_for_player_entry(): void {
        $competition                  = new stdClass();
        $competition->is_player_entry = true;
        $event                        = new \Racketmanager\Domain\Competition\Event();
        $event->set_competition( $competition );
        $league                       = $this->createStub( \Racketmanager\Domain\Competition\League::class );
        League_Test_Factory::set_property( $league, 'event', $event );

        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->league_query_service->method( 'get_team_dtls' )->willReturn( new stdClass() );
        $this->club_service->method( 'get_clubs' )->willReturn( [] );

        $result = $this->controller->handle( [ 'edit' => '123', 'league_id' => '7', 'season' => '2026' ] );

        self::assertSame( 'player-team.php', $result['view_model']->file );
        self::assertSame( '2026', $result['view_model']->season );
        self::assertSame( $league, $result['view_model']->league );
    }

    public function test_handle_returns_error_if_team_service_throws_not_found(): void {
        $this->team_service->method( 'get_team_by_id' )->willThrowException( new \Racketmanager\Domain\Team\Exceptions\Team_Not_Found_Exception( 'Team 123 not found' ) );

        $result = $this->controller->handle( [ 'edit' => '123' ] );

        self::assertSame( [ 'message' => 'Team 123 not found', 'message_type' => true ], $result );
    }

    public function test_handle_uses_default_context_without_league(): void {
        $this->team_service->method( 'get_team_by_id' )->willReturn( Team_Factory::from_array( [ 'id' => 123, 'title' => 'Domain Team' ] ) );
        $this->club_service->method( 'get_clubs' )->willReturn( [] );

        $result = $this->controller->handle( [ 'edit' => '123' ] );

        $view_model = $result['view_model'];
        self::assertSame( 'team.php', $view_model->file );
        self::assertSame( '', $view_model->season );
        self::assertSame( [], $view_model->match_days );
        self::assertNull( $view_model->league );
        self::assertNull( $view_model->tournament );
    }
}
