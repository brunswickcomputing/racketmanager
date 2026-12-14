<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use Racketmanager\Admin\Controllers\League_Constitution_Admin_Controller;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\View_Models\League_Constitution_Page_View_Model;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Resolves_League_Admin_Controllers;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class League_Constitution_Admin_Controller_Test extends TestCase {
    use Resolves_League_Admin_Controllers;

    private function repository_with_event( array $seasons = array( '2026' => array( 'name' => '2026' ) ) ): Event_Repository_Interface {
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::LEAGUE );
        $event       = Event::from_object( (object) array( 'id' => 10, 'name' => 'Mixed Doubles', 'type' => 'doubles', 'seasons' => $seasons ), $competition );
        $repository  = $this->createMock( Event_Repository_Interface::class );
        $repository->method( 'find_by_id' )->willReturnCallback( static fn( $id ) => 10 === (int) $id ? $event : null );

        return $repository;
    }

    public function test_capability_failure(): void {
        $controller = $this->resolve_controller( League_Constitution_Admin_Controller::class );
        $this->deny_capability( 'edit_leagues' );

        $this->expectException( Invalid_Status_Exception::class );
        $controller->constitution_page( array(), array() );
    }

    public function test_unknown_event_throws(): void {
        $controller = $this->resolve_controller( League_Constitution_Admin_Controller::class, array( 'event_repository' => $this->repository_with_event() ) );

        $this->expectException( Event_Not_Found_Exception::class );
        $controller->constitution_page( array( 'event_id' => '99' ), array() );
    }

    public function test_get_without_leagues_returns_an_empty_constitution_view_model(): void {
        $controller = $this->resolve_controller( League_Constitution_Admin_Controller::class, array( 'event_repository' => $this->repository_with_event() ) );

        $result = $controller->constitution_page( array( 'event_id' => '10', 'season' => '2026' ), array() );

        self::assertInstanceOf( League_Constitution_Page_View_Model::class, $result['view_model'] );
        self::assertSame( '2026', $result['view_model']->season );
        self::assertSame( 10, $result['view_model']->event_id );
        self::assertFalse( $result['view_model']->has_content );
        self::assertSame( array(), $result['view_model']->teams );
    }

    public function test_post_save_constitution_redirects_back_to_the_league_screen(): void {
        $controller = $this->resolve_controller( League_Constitution_Admin_Controller::class, array( 'event_repository' => $this->repository_with_event() ) );

        $result = $controller->constitution_page(
            array( 'page' => 'racketmanager-leagues', 'view' => 'constitution', 'event_id' => '10', 'season' => '2026' ),
            array( 'saveConstitution' => '1' )
        );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertStringContainsString( 'page=racketmanager-leagues', $result['redirect'] );
    }

    public function test_multi_season_resolves_latest_season_and_preceding_event_season(): void {
        $seasons = array(
            '2024' => array( 'name' => '2024' ),
            '2025' => array( 'name' => '2025' ),
            '2026' => array( 'name' => '2026' ),
        );

        $season_service      = $this->createMock( \Racketmanager\Services\Season_Service::class );
        $season_service->method( 'get_all_seasons' )->willReturn( array( (object) array( 'name' => '2026' ) ) );

        $event_query_service = $this->createMock( \Racketmanager\Services\Competition\Event_Query_Service::class );
        $event_query_service->method( 'get_leagues' )->willReturn( array( (object) array( 'id' => 1 ) ) );
        $event_query_service->method( 'get_teams' )->willReturn( 4 );
        $event_query_service->method( 'get_constitution' )->willReturn( array( (object) array( 'id' => 100 ) ) );

        $league_query_service = $this->createMock( \Racketmanager\Services\Competition\League_Query_Service::class );
        $league_query_service->method( 'get_num_teams' )->willReturn( 4 );

        $controller = $this->resolve_controller(
            League_Constitution_Admin_Controller::class,
            array(
                'event_repository'     => $this->repository_with_event( $seasons ),
                'season_service'       => $season_service,
                'event_query_service'  => $event_query_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->constitution_page( array( 'event_id' => '10', 'season' => '2026' ), array() );

        self::assertInstanceOf( League_Constitution_Page_View_Model::class, $result['view_model'] );
        self::assertTrue( $result['view_model']->has_content );
        self::assertSame( '2026', $result['view_model']->latest_season );
        self::assertSame( '2025', $result['view_model']->latest_event_season );
    }

    public function test_intermediate_season_resolves_previous_event_season(): void {
        $seasons = array(
            '2024' => array( 'name' => '2024' ),
            '2025' => array( 'name' => '2025' ),
            '2026' => array( 'name' => '2026' ),
        );

        $season_service      = $this->createMock( \Racketmanager\Services\Season_Service::class );
        $season_service->method( 'get_all_seasons' )->willReturn( array( (object) array( 'name' => '2025' ) ) );

        $event_query_service = $this->createMock( \Racketmanager\Services\Competition\Event_Query_Service::class );
        $event_query_service->method( 'get_leagues' )->willReturn( array( (object) array( 'id' => 1 ) ) );
        $event_query_service->method( 'get_teams' )->willReturn( 4 );
        $event_query_service->method( 'get_constitution' )->willReturn( array( (object) array( 'id' => 100 ) ) );

        $league_query_service = $this->createMock( \Racketmanager\Services\Competition\League_Query_Service::class );
        $league_query_service->method( 'get_num_teams' )->willReturn( 4 );

        $controller = $this->resolve_controller(
            League_Constitution_Admin_Controller::class,
            array(
                'event_repository'     => $this->repository_with_event( $seasons ),
                'season_service'       => $season_service,
                'event_query_service'  => $event_query_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->constitution_page( array( 'event_id' => '10', 'season' => '2025' ), array() );

        self::assertInstanceOf( League_Constitution_Page_View_Model::class, $result['view_model'] );
        self::assertTrue( $result['view_model']->has_content );
        self::assertSame( '2025', $result['view_model']->latest_season );
        self::assertSame( '2024', $result['view_model']->latest_event_season );
    }

    public function test_first_season_has_empty_latest_event_season(): void {
        $seasons = array(
            '2024' => array( 'name' => '2024' ),
            '2025' => array( 'name' => '2025' ),
        );

        $season_service      = $this->createMock( \Racketmanager\Services\Season_Service::class );
        $season_service->method( 'get_all_seasons' )->willReturn( array( (object) array( 'name' => '2024' ) ) );

        $event_query_service = $this->createMock( \Racketmanager\Services\Competition\Event_Query_Service::class );
        $event_query_service->method( 'get_leagues' )->willReturn( array( (object) array( 'id' => 1 ) ) );
        $event_query_service->method( 'get_teams' )->willReturn( 4 );
        $event_query_service->method( 'get_constitution' )->willReturn( array( (object) array( 'id' => 100 ) ) );

        $league_query_service = $this->createMock( \Racketmanager\Services\Competition\League_Query_Service::class );
        $league_query_service->method( 'get_num_teams' )->willReturn( 4 );

        $controller = $this->resolve_controller(
            League_Constitution_Admin_Controller::class,
            array(
                'event_repository'     => $this->repository_with_event( $seasons ),
                'season_service'       => $season_service,
                'event_query_service'  => $event_query_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->constitution_page( array( 'event_id' => '10', 'season' => '2024' ), array() );

        self::assertInstanceOf( League_Constitution_Page_View_Model::class, $result['view_model'] );
        self::assertTrue( $result['view_model']->has_content );
        self::assertSame( '2024', $result['view_model']->latest_season );
        self::assertSame( '', $result['view_model']->latest_event_season );
    }
}
