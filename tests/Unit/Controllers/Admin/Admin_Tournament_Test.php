<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use LogicException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Admin\Admin_Event;
use Racketmanager\Admin\Admin_Tournament;
use Racketmanager\Admin\Controllers\Contact_Admin_Controller;
use Racketmanager\Admin\Controllers\Teams_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Competition_Config_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Event_Config_Admin_Controller;
use Racketmanager\Admin\Controllers\Tournament_Team_Admin_Controller;
use Racketmanager\Admin\Flash\Admin_Flash_Message_Store;
use Racketmanager\Admin\View_Models\Contact_Page_View_Model;
use Racketmanager\Admin\View_Models\Teams_List_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Competition_Config_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Team_Page_View_Model;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Flash_Error_Mapper;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter;
use Racketmanager\Infrastructure\Wordpress\Admin\Wp_Admin_Redirector;
use Racketmanager\Application\Competition\Ports\Event_Primary_League_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Racketmanager\Services\Admin\Event\Event_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Contact_Action_Dispatcher;
use Racketmanager\Application\League\Ports\League_Team_Admin_Service_Interface;
use Racketmanager\Services\Admin\Tournament\Tournament_Contact_Action_Dispatcher;
use Racketmanager\Services\Club_Service;
use Racketmanager\Application\Competition\Ports\Admin_Notification_Sender_Interface;
use Racketmanager\Services\Competition\Competition_Season_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Application\Admin\Ports\Tournament_Draw_Admin_Controller_Interface;
use ReflectionClass;
use stdClass;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Admin_Tournament_Test extends TestCase {

    private Admin_Tournament $admin_tournament;
    private View_Renderer_Interface $renderer;
    private Admin_Message_Service $message_service;
    private Admin_Action_Adapter $actions;
    private Admin_Screen_Presenter $screens;

    private League_Service_Interface $league_service;
    private League_Team_Admin_Service_Interface $team_admin_service;
    private Tournament_Service $contact_tournament_service;
    private Competition_Service $config_competition_service;
    private Club_Service $config_club_service;
    private Team_Service $team_service;
    private Club_Service $team_club_service;
    private bool $event_screen_called = false;

    protected function setUp(): void {
        parent::setUp();
        $this->renderer        = $this->createMock( View_Renderer_Interface::class );
        $flash_store           = $this->createStub( Admin_Flash_Message_Store::class );
        $this->message_service = new Admin_Message_Service( $flash_store );

        $this->actions = new Admin_Action_Adapter( $this->message_service, new Wp_Admin_Redirector(), new Wp_Http_Request(), new Admin_Flash_Error_Mapper() );
        $this->screens = new Admin_Screen_Presenter( $this->renderer, $this->message_service );

        $guard = $this->createStub( Action_Guard_Interface::class );

        // Teams controller and collaborators.
        $this->league_service     = $this->createMock( League_Service_Interface::class );
        $this->team_admin_service = $this->createMock( League_Team_Admin_Service_Interface::class );
        $teams_controller         = new Teams_Admin_Controller(
            $this->createStub( Tournament_Service::class ),
            $this->league_service,
            $this->team_admin_service,
            $guard,
            new Wp_Http_Request()
        );

        // Contact controller and collaborators.
        $this->contact_tournament_service = $this->createMock( \Racketmanager\Services\Tournament_Service::class );
        $contact_league_service           = $this->createStub( \Racketmanager\Services\League_Service::class );
        $contact_competition_service      = $this->createStub( Competition_Service::class );
        $contact_notification_service     = $this->createStub( Admin_Notification_Sender_Interface::class );

        $tournament_dispatcher = new Tournament_Contact_Action_Dispatcher(
            $this->contact_tournament_service,
            $guard
        );
        $league_dispatcher     = new League_Contact_Action_Dispatcher(
            $contact_league_service,
            $contact_competition_service,
            $guard,
            $contact_notification_service
        );

        $contact_controller = new Contact_Admin_Controller(
            $this->contact_tournament_service,
            $this->contact_tournament_service,
            $contact_league_service,
            $contact_competition_service,
            $contact_competition_service,
            $tournament_dispatcher,
            $league_dispatcher,
            $guard,
            new Wp_Http_Request()
        );

        // Competition config controller and collaborators.
        $this->config_competition_service = $this->createMock( Competition_Service::class );
        $this->config_club_service        = $this->createStub( Club_Service::class );
        $config_controller                = new Tournament_Competition_Config_Admin_Controller(
            $this->createStub( Tournament_Service::class ),
            $this->config_competition_service,
            $this->config_club_service,
            $guard,
            new Wp_Http_Request(),
            new \Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ),
            new \Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() )
        );

        // Team controller and collaborators.
        $this->team_service      = $this->createMock( Team_Service::class );
        $this->team_club_service = $this->createStub( Club_Service::class );
        $team_controller         = new Tournament_Team_Admin_Controller(
            $this->createStub( Tournament_Service::class ),
            $this->createStub( League_Service_Interface::class ),
            $this->team_service,
            $this->team_club_service,
            $guard,
            $this->createStub( League_Query_Service::class )
        );

        // Event screen.
        $event_container         = new Simple_Container();
        $event_action_dispatcher = new Event_Action_Dispatcher(
            $this->createStub( Competition_Service::class ),
            $this->createStub( Competition_Season_Service::class ),
            $guard,
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Services\League_Service::class ),
            $this->createStub( Event_Primary_League_Interface::class )
        );
        $event_config_controller = new Tournament_Event_Config_Admin_Controller(
            $this->createStub( Tournament_Service::class ),
            $this->createStub( Competition_Service::class ),
            $guard,
            $this->createStub( Event_Repository_Interface::class ),
            $event_action_dispatcher,
            new Wp_Http_Request()
        );
        $event_container->set( Tournament_Event_Config_Admin_Controller::class, $event_config_controller );
        $real_event_screen = new Admin_Event( new \Racketmanager\Infrastructure\Wordpress\Admin\Container_Controller_Locator( $event_container ), $this->actions, $this->screens );

        $this->event_screen_called = false;
        $event_screen_closure      = function () use ( $real_event_screen ): Admin_Event {
            $this->event_screen_called = true;
            return $real_event_screen;
        };

        $this->admin_tournament = new Admin_Tournament(
            message_service: $this->message_service,
            actions: $this->actions,
            screens: $this->screens,
            teams_controller: fn() => $teams_controller,
            competition_config_controller: fn() => $config_controller,
            team_controller: fn() => $team_controller,
            contact_controller: fn() => $contact_controller,
            event_screen: $event_screen_closure
        );
    }

    protected function tearDown(): void {
        $_GET  = [];
        $_POST = [];
        unset( $_SERVER['REQUEST_METHOD'] );
        parent::tearDown();
    }

    public function test_constructor_initializes_properties(): void {
        self::assertInstanceOf( Admin_Tournament::class, $this->admin_tournament );
    }

    public function test_display_teams_list_calls_apply_result_message(): void {
        $_GET                      = [ 'league_id' => '1', 'season' => '2024' ];
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $league = $this->createMock( League::class );
        $this->league_service->expects( self::once() )->method( 'get_league' )->with( 1 )->willReturn( $league );
        $this->team_admin_service->method( 'get_addable_teams' )->willReturn( [] );

        $this->message_service->set_message( 'Test message' );

        $this->renderer->expects( self::once() )
            ->method( 'render' )
            ->with( 'admin/includes/teams-list', self::isInstanceOf( Teams_List_Page_View_Model::class ) );

        ob_start();
        $this->admin_tournament->display_teams_list();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString( 'Test message', $output );
    }

    public function test_display_contact_page_routes_correctly_with_context(): void {
        $_GET                      = [ 'tournament' => '15' ];
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $reflection = new ReflectionClass( Tournament::class );
        /** @var Tournament $tournament */
        $tournament = $reflection->newInstanceWithoutConstructor();
        $ref_id     = $reflection->getProperty( 'id' );
        $ref_id->setValue( $tournament, 15 );
        $ref_name   = $reflection->getProperty( 'name' );
        $ref_name->setValue( $tournament, 'Spring Open' );
        $ref_season = $reflection->getProperty( 'season' );
        $ref_season->setValue( $tournament, '2026' );

        $this->contact_tournament_service->expects( self::once() )->method( 'get_tournament' )->with( 15 )->willReturn( $tournament );

        $this->renderer->expects( self::once() )
            ->method( 'render' )
            ->with( 'admin/includes/contact', self::isInstanceOf( Contact_Page_View_Model::class ) );

        $this->admin_tournament->display_contact_page();
    }

    public function test_display_competition_config_page_routes_correctly(): void {
        $_GET = [ 'competition_id' => '12' ];

        $competition = $this->createStub( Competition::class );
        $competition->method( 'get_type' )->willReturn( 'league' );
        $competition->method( 'get_id' )->willReturn( 12 );
        $competition->method( 'get_settings' )->willReturn( [] );

        $this->config_competition_service->expects( self::once() )->method( 'get_by_id' )->with( 12 )->willReturn( $competition );
        $this->config_competition_service->method( 'get_rules_options' )->willReturn( [] );
        $this->config_competition_service->method( 'get_events_for_competition' )->willReturn( [] );
        $this->config_club_service->method( 'get_clubs' )->willReturn( [] );

        $this->renderer->expects( self::once() )
            ->method( 'render' )
            ->with( 'admin/includes/competition-config', self::isInstanceOf( Tournament_Competition_Config_Page_View_Model::class ) );

        $this->admin_tournament->display_competition_config_page();
    }

    public function test_display_event_config_page_routes_correctly(): void {
        $this->admin_tournament->display_event_config_page();
        self::assertTrue( $this->event_screen_called );
    }

    public function test_display_team_page_routes_correctly(): void {
        $_GET = [ 'edit' => '10' ];

        $team = $this->createStub( Team::class );
        $this->team_service->expects( self::once() )->method( 'get_team_by_id' )->with( 10 )->willReturn( $team );
        $this->team_club_service->method( 'get_clubs' )->willReturn( [] );

        $this->renderer->expects( self::once() )
            ->method( 'render' )
            ->with( 'admin/includes/teams/team', self::isInstanceOf( Tournament_Team_Page_View_Model::class ) );

        $this->admin_tournament->display_team_page();
    }

    public function test_resolve_throws_logic_exception_when_dependency_is_missing(): void {
        $screen = new Admin_Tournament(
            message_service: $this->message_service,
            actions: $this->actions,
            screens: $this->screens,
        );

        $this->expectException( LogicException::class );
        $this->expectExceptionMessage( "Service 'Racketmanager\Admin\Controllers\Teams_Admin_Controller' is not available." );

        $screen->display_teams_list();
    }

    public function test_resolve_throws_logic_exception_when_closure_returns_wrong_type(): void {
        $screen = new Admin_Tournament(
            message_service: $this->message_service,
            actions: $this->actions,
            screens: $this->screens,
            teams_controller: fn() => new stdClass(),
        );

        $this->expectException( LogicException::class );
        $this->expectExceptionMessage( "Service 'Racketmanager\Admin\Controllers\Teams_Admin_Controller' is not available." );

        $screen->display_teams_list();
    }

    public function test_handle_display_catches_league_not_found_exception(): void {
        $draw_controller = $this->createMock( Tournament_Draw_Admin_Controller_Interface::class );
        $draw_controller->method( 'draw_page' )
                        ->willThrowException( new League_Not_Found_Exception( 'League not found test' ) );

        $screen = new Admin_Tournament(
            message_service: $this->message_service,
            actions: $this->actions,
            screens: $this->screens,
            draw_controller: $draw_controller,
        );

        ob_start();
        $screen->handle_display( 'draw' );
        $output = (string) ob_get_clean();

        $this->assertStringContainsString( 'League not found test', $output );
    }

    public function test_handle_display_catches_competition_not_found_exception(): void {
        $draw_controller = $this->createMock( Tournament_Draw_Admin_Controller_Interface::class );
        $draw_controller->method( 'draw_page' )
                        ->willThrowException( new Competition_Not_Found_Exception( 'Competition not found test' ) );

        $screen = new Admin_Tournament(
            message_service: $this->message_service,
            actions: $this->actions,
            screens: $this->screens,
            draw_controller: $draw_controller,
        );

        ob_start();
        $screen->handle_display( 'draw' );
        $output = (string) ob_get_clean();

        $this->assertStringContainsString( 'Competition not found test', $output );
    }
}
