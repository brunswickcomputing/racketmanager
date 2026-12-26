<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use Racketmanager\Admin\Controllers\League_Event_Admin_Controller;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Controllers\Admin_Redirect_Url_Builder;
use Racketmanager\Admin\View_Models\League_Event_Page_View_Model;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper;
use Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver;
use Racketmanager\Services\League_Service;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Resolves_League_Admin_Controllers;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class League_Event_Admin_Controller_Test extends TestCase {
    use Resolves_League_Admin_Controllers;

    protected function tearDown(): void {
        Admin_Redirect_Url_Builder::set_resolver( null );
        parent::tearDown();
    }

    private function repository_with_event( array $seasons = array( '2026' => array( 'name' => '2026' ) ) ): Event_Repository_Interface {
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE );
        $event       = Event::from_object( (object) array( 'id' => 10, 'name' => 'Mixed Doubles', 'type' => 'doubles', 'seasons' => $seasons ), $competition );
        $repository  = $this->createMock( Event_Repository_Interface::class );
        $repository->method( 'find_by_id' )->willReturnCallback( static fn( $id ) => 10 === (int) $id ? $event : null );

        return $repository;
    }

    public function test_capability_failure(): void {
        $controller = $this->resolve_controller( League_Event_Admin_Controller::class );
        $this->deny_capability( 'edit_leagues' );

        $this->expectException( Invalid_Status_Exception::class );
        $controller->event_page( array(), array() );
    }

    public function test_unknown_event_throws(): void {
        $controller = $this->resolve_controller( League_Event_Admin_Controller::class, array( 'event_repository' => $this->repository_with_event() ) );

        $this->expectException( Event_Not_Found_Exception::class );
        $controller->event_page( array( 'event_id' => '99' ), array() );
    }

    public function test_get_returns_event_view_model(): void {
        $controller = $this->resolve_controller( League_Event_Admin_Controller::class, array( 'event_repository' => $this->repository_with_event() ) );

        $result = $controller->event_page( array( 'event_id' => '10', 'season' => '2026' ), array() );

        self::assertInstanceOf( League_Event_Page_View_Model::class, $result['view_model'] );
        self::assertSame( '2026', $result['view_model']->season );
        self::assertSame( 'leagues', $result['view_model']->tab );
        self::assertSame( array(), $result['view_model']->league_matches_map );
    }

    public function test_entry_counts_use_requested_season_not_hydrated_total(): void {
        $league = \Racketmanager\Tests\Helpers\League_Test_Factory::from_object( (object) array( 'id' => 5, 'title' => 'Division 1' ) );
        $league->set_num_teams_total( 16 );

        $reader = $this->createMock( \Racketmanager\Application\Competition\Ports\Event_League_Reader_Interface::class );
        $reader->method( 'get_leagues' )->willReturn( array( $league ) );

        $league_repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class );
        $league_repository->expects( self::once() )
            ->method( 'query_league_teams' )
            ->with( 5, self::callback( static fn( array $args ): bool => '2024' === $args['season'] ), true )
            ->willReturn( 6 );

        $controller = $this->resolve_controller(
            League_Event_Admin_Controller::class,
            array(
                'event_repository'  => $this->repository_with_event( array( '2024' => array( 'name' => '2024' ) ) ),
                'event_query_service' => $reader,
                'league_repository' => $league_repository,
            )
        );

        $result = $controller->event_page( array( 'event_id' => '10', 'season' => '2024' ), array() );

        self::assertSame( array( 5 => 6 ), $result['view_model']->entry_counts );
        self::assertSame( 16, $league->num_teams_total );
    }

    public function test_post_add_league_redirects_back_to_the_league_screen(): void {
        $controller = $this->resolve_controller( League_Event_Admin_Controller::class );

        $result = $controller->event_page( array( 'page' => 'racketmanager-leagues', 'view' => 'event', 'event_id' => '10' ), array( 'addLeague' => '1' ) );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertStringContainsString( 'page=racketmanager-leagues', $result['redirect'] );
    }

    public function test_post_add_league_without_view_in_query_retains_event_view_and_params(): void {
        $controller = $this->resolve_controller( League_Event_Admin_Controller::class );

        $query = array(
            'competition_id' => '1',
            'event_id'       => '10',
            'season'         => '2026',
        );
        $post  = array(
            'addLeague' => '1',
        );

        $result = $controller->event_page( $query, $post );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertStringContainsString( 'view=event', $result['redirect'] );
        self::assertStringContainsString( 'competition_id=1', $result['redirect'] );
        self::assertStringContainsString( 'event_id=10', $result['redirect'] );
        self::assertStringContainsString( 'season=2026', $result['redirect'] );
    }

    public function test_post_delete_league_without_view_in_query_retains_event_view_and_params(): void {
        $league_service = $this->createMock( League_Service::class );
        $league         = League::from_object(
            (object) array(
                'id'    => 5,
                'title' => 'Division 1',
            )
        );
        $league_service->expects( self::once() )
            ->method( 'get_league' )
            ->with( 5 )
            ->willReturn( $league );

        $controller = $this->resolve_controller(
            League_Event_Admin_Controller::class,
            array( 'league_service' => $league_service )
        );

        $query = array(
            'competition_id' => '1',
            'event_id'       => '10',
            'season'         => '2026',
        );
        $post  = array(
            'doActionLeague' => '1',
            'action'         => 'delete',
            'league'         => array( 5 ),
        );

        $result = $controller->event_page( $query, $post );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertStringContainsString( 'view=event', $result['redirect'] );
        self::assertStringContainsString( 'competition_id=1', $result['redirect'] );
        self::assertStringContainsString( 'event_id=10', $result['redirect'] );
        self::assertStringContainsString( 'season=2026', $result['redirect'] );
    }

    public function test_post_add_league_redirects_to_portal_event_path_in_portal_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: true );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $controller = $this->resolve_controller( League_Event_Admin_Controller::class );

        $query = array(
            'competition_id' => '1',
            'event_id'       => '10',
            'season'         => '2026',
        );
        $post  = array(
            'addLeague' => '1',
        );

        $result = $controller->event_page( $query, $post );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertStringContainsString( '/manage/leagues/event', $result['redirect'] );
        self::assertStringContainsString( 'competition_id=1', $result['redirect'] );
        self::assertStringContainsString( 'event_id=10', $result['redirect'] );
        self::assertStringContainsString( 'season=2026', $result['redirect'] );
    }

    public function test_post_delete_league_redirects_to_portal_event_path_in_portal_context(): void {
        $resolver = new Manage_Url_Resolver( new Manage_Route_Mapper(), force_portal_context: true );
        Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $league_service = $this->createMock( League_Service::class );
        $league         = League::from_object(
            (object) array(
                'id'    => 5,
                'title' => 'Division 1',
            )
        );
        $league_service->expects( self::once() )
            ->method( 'get_league' )
            ->with( 5 )
            ->willReturn( $league );

        $controller = $this->resolve_controller(
            League_Event_Admin_Controller::class,
            array( 'league_service' => $league_service )
        );

        $query = array(
            'competition_id' => '1',
            'event_id'       => '10',
            'season'         => '2026',
        );
        $post  = array(
            'doActionLeague' => '1',
            'action'         => 'delete',
            'league'         => array( 5 ),
        );

        $result = $controller->event_page( $query, $post );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertStringContainsString( '/manage/leagues/event', $result['redirect'] );
        self::assertStringContainsString( 'competition_id=1', $result['redirect'] );
        self::assertStringContainsString( 'event_id=10', $result['redirect'] );
        self::assertStringContainsString( 'season=2026', $result['redirect'] );
    }
}
