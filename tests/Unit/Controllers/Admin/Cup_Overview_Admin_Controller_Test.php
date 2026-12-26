<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use Racketmanager\Tests\Helpers\League_Test_Factory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Controllers\Cup_Overview_Admin_Controller;
use Racketmanager\Admin\View_Models\Cup_Overview_Page_View_Model;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Resolves_Cup_Admin_Controllers;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Cup_Overview_Admin_Controller_Test extends TestCase {
    use Resolves_Cup_Admin_Controllers;

    public function test_capability_failure(): void {
        $controller = $this->resolve_controller( Cup_Overview_Admin_Controller::class );
        $this->deny_capability( 'edit_leagues' );

        $this->expectException( Invalid_Status_Exception::class );
        $controller->overview_page( array(), array() );
    }

    public function test_missing_competition_id_throws(): void {
        $controller = $this->resolve_controller( Cup_Overview_Admin_Controller::class );

        $this->expectException( Competition_Not_Found_Exception::class );
        $controller->overview_page( array( 'season' => '2026' ), array() );
    }

    public function test_missing_season_throws(): void {
        $controller = $this->resolve_controller( Cup_Overview_Admin_Controller::class );

        $this->expectException( Season_Not_Found_Exception::class );
        $controller->overview_page( array( 'competition_id' => '1' ), array() );
    }

    public function test_unknown_season_throws(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::once() )
            ->method( 'get_competition_by_season' )
            ->with( 1, 1999 )
            ->willThrowException( new Season_Not_Found_Exception( 'Season not found' ) );

        $controller = $this->resolve_controller( Cup_Overview_Admin_Controller::class, array( 'competition_service' => $competition_service ) );

        $this->expectException( Season_Not_Found_Exception::class );
        $controller->overview_page( array( 'competition_id' => '1', 'season' => '1999' ), array() );
    }

    public function test_get_builds_overview_view_model(): void {
        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Senior Cup',
            type: Competition_Type::CUP,
            seasons: Competition_Test_Factory::season_map( '2026', array( 'date_closing' => '2999-12-31', 'venue' => 130 ) )
        );

        $champ_ref = new \ReflectionClass( Championship::class );
        $champ_obj = $champ_ref->newInstanceWithoutConstructor();
        $prop      = $champ_ref->getProperty( 'num_teams_first_round' );
        $prop->setAccessible( true );
        $prop->setValue( $champ_obj, 8 );

        $league                  = League_Test_Factory::from_object( (object) array( 'id' => 10, 'title' => 'Men Draw' ) );
        $league->set_is_championship( true );
        $league->set_championship( $champ_obj );
        $event                   = Event::from_object( (object) array( 'id' => 20, 'name' => 'Men Singles', 'type' => 'singles' ), $competition );

        $event_query_service = $this->createMock( Event_Query_Service::class );
        $event_query_service->expects( self::once() )
            ->method( 'get_leagues' )
            ->with( $event )
            ->willReturn( array( $league ) );

        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::once() )
            ->method( 'get_competition_by_season' )
            ->with( 1, 2026 )
            ->willReturn( $competition );
        $competition_service->expects( self::once() )
            ->method( 'get_events_for_competition' )
            ->with( 1, 2026 )
            ->willReturn( array( $event ) );
        $competition_service->expects( self::once() )
            ->method( 'get_competition_overview' )
            ->with( 1, 2026 )
            ->willReturn(
                new \Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO(
                    (object) array( 'id' => 1, 'name' => 'Senior Cup', 'settings' => '{}', 'num_events' => 1, 'num_teams' => 8, 'num_clubs' => 4, 'num_players' => 16 )
                )
            );
        $competition_service->expects( self::once() )
            ->method( 'get_clubs_for_competition' )
            ->with( 1, 2026 )
            ->willReturn(
                array( (object) array( 'id' => 5, 'shortcode' => 'WTC' ) )
            );

        $club_service = $this->createMock( Club_Service::class );
        $club_service->expects( self::once() )
            ->method( 'get_club' )
            ->with( 130 )
            ->willReturn( Club::from_object( (object) array( 'id' => 1, 'shortcode' => 'Westcliff' ) ) );

        $controller = $this->resolve_controller(
            Cup_Overview_Admin_Controller::class,
            array(
                'competition_service' => $competition_service,
                'event_query_service' => $event_query_service,
                'club_service'        => $club_service,
                'league_repository'   => $this->league_repository_returning( 20 ),
            )
        );

        $result = $controller->overview_page( array( 'competition_id' => '1', 'season' => '2026' ), array() );

        self::assertInstanceOf( Cup_Overview_Page_View_Model::class, $result['view_model'] );
        self::assertSame( '2026', $result['view_model']->season );
        self::assertSame( 'overview', $result['view_model']->tab );
        self::assertFalse( $result['view_model']->cup_season->is_active );
        self::assertSame( 'Westcliff', $result['view_model']->cup_season->venue_name );
        self::assertCount( 1, $result['view_model']->competition_events );
        self::assertArrayHasKey( '10', $result['view_model']->draw_sizes );
        self::assertSame( '32', $result['view_model']->draw_sizes['10'] );
    }

    public function test_entry_counts_use_requested_season_not_hydrated_current_season(): void {
        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Senior Cup',
            type: Competition_Type::CUP,
            seasons: Competition_Test_Factory::season_map( '2025', array( 'date_closing' => '2999-12-31' ) )
        );

        $league = League_Test_Factory::from_object( (object) array( 'id' => 10, 'title' => 'Men Draw' ) );
        $league->set_num_teams_total( 16 );
        $event = Event::from_object( (object) array( 'id' => 20, 'name' => 'Men Singles', 'type' => 'singles' ), $competition );

        $event_query_service = $this->createMock( Event_Query_Service::class );
        $event_query_service->method( 'get_leagues' )->willReturn( array( $league ) );

        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->method( 'get_competition_by_season' )->willReturn( $competition );
        $competition_service->method( 'get_events_for_competition' )->willReturn( array( $event ) );
        $competition_service->method( 'get_competition_overview' )->willReturn(
            new \Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO(
                (object) array( 'id' => 1, 'name' => 'Senior Cup', 'settings' => '{}', 'num_events' => 1, 'num_teams' => 8, 'num_clubs' => 4, 'num_players' => 16 )
            )
        );
        $competition_service->method( 'get_clubs_for_competition' )->willReturn( array() );

        $league_repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class );
        $league_repository->expects( self::once() )
            ->method( 'query_league_teams' )
            ->with( 10, self::callback( static fn( array $args ): bool => '2025' === $args['season'] && true === $args['count'] ), true )
            ->willReturn( 8 );

        $controller = $this->resolve_controller(
            Cup_Overview_Admin_Controller::class,
            array(
                'competition_service' => $competition_service,
                'event_query_service' => $event_query_service,
                'league_repository'   => $league_repository,
            )
        );

        $result = $controller->overview_page( array( 'competition_id' => '1', 'season' => '2025' ), array() );

        self::assertSame( array( 10 => 8 ), $result['view_model']->entry_counts );
        self::assertSame( 16, $league->num_teams_total );
    }

    private function league_repository_returning( int $teams, int $matches = 0 ): \Racketmanager\Domain\Competition\Ports\League_Repository_Interface {
        $repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class );
        $repository->method( 'query_league_teams' )->willReturn( $teams );
        $repository->method( 'query_matches' )->willReturn( $matches );

        return $repository;
    }

    public function test_championship_draw_size_uses_requested_season_entries(): void {
        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Senior Cup',
            type: Competition_Type::CUP,
            seasons: Competition_Test_Factory::season_map( '2024', array( 'date_closing' => '2999-12-31', 'num_match_days' => 3 ) )
        );
        $champ_obj = ( new \ReflectionClass( Championship::class ) )->newInstanceWithoutConstructor();
        $prop      = new \ReflectionProperty( Championship::class, 'num_teams_first_round' );
        $prop->setValue( $champ_obj, 64 );

        $league = League_Test_Factory::from_object( (object) array( 'id' => 10, 'title' => 'Men Draw' ) );
        $league->set_is_championship( true );
        $league->set_championship( $champ_obj );
        $event = Event::from_object( (object) array( 'id' => 20, 'name' => 'Men Singles', 'type' => 'singles' ), $competition );

        $result = $this->run_overview( $competition, $event, $league, $this->league_repository_returning( 5 ), 2024 );

        self::assertSame( '8', $result['view_model']->draw_sizes['10'] );
        self::assertSame( 64, $prop->getValue( $champ_obj ) );
    }

    public function test_championship_draw_size_uses_requested_season_phase_and_config(): void {
        $seasons     = Competition_Test_Factory::season_map( '2024', array( 'date_open' => '2024-01-01', 'date_closing' => '2024-02-01', 'date_start' => '2024-03-01', 'date_end' => '2024-06-01', 'num_match_days' => 4 ) )
            + Competition_Test_Factory::season_map( '2026', array( 'date_open' => '2026-01-01', 'date_closing' => '2026-08-01', 'date_start' => '2026-09-01', 'date_end' => '2026-12-01', 'num_match_days' => 3 ) )
            + Competition_Test_Factory::season_map( '2025', array( 'date_open' => '2025-09-01', 'date_closing' => '2026-02-01', 'date_start' => '2026-08-01', 'date_end' => '2027-05-01', 'num_match_days' => 3 ) );
        $competition = Competition_Test_Factory::create( id: 1, name: 'Senior Cup', type: Competition_Type::CUP, seasons: $seasons );
        $league      = League_Test_Factory::from_object( (object) array( 'id' => 10, 'title' => 'Men Draw' ) );
        $league->set_is_championship( true );
        $event = Event::from_object( (object) array( 'id' => 20, 'name' => 'Men Singles', 'type' => 'singles' ), $competition );

        $historic = $this->run_overview( $competition, $event, $league, $this->league_repository_returning( 3 ), 2024 );
        self::assertSame( '4', $historic['view_model']->draw_sizes['10'] );

        $upcoming = $this->run_overview( $competition, $event, $league, $this->league_repository_returning( 3 ), 2026 );
        self::assertSame( '8', $upcoming['view_model']->draw_sizes['10'] );

        $closing = $this->run_overview( $competition, $event, $league, $this->league_repository_returning( 3 ), 2025 );
        self::assertSame( '8', $closing['view_model']->draw_sizes['10'] );
    }

    public function test_non_championship_draw_size_uses_requested_season_match_count(): void {
        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Senior Cup',
            type: Competition_Type::CUP,
            seasons: Competition_Test_Factory::season_map( '2024', array( 'date_closing' => '2999-12-31' ) )
        );
        $league = League_Test_Factory::from_object( (object) array( 'id' => 10, 'title' => 'Men Draw' ) );
        $league->set_num_matches_total( 99 );
        $event = Event::from_object( (object) array( 'id' => 20, 'name' => 'Men Singles', 'type' => 'singles' ), $competition );

        $repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class );
        $repository->method( 'query_league_teams' )->willReturn( 4 );
        $repository->expects( self::once() )
            ->method( 'query_matches' )
            ->with( 10, self::callback( static fn( array $args ): bool => '2024' === $args['season'] && true === $args['count'] ), true )
            ->willReturn( 12 );

        $result = $this->run_overview( $competition, $event, $league, $repository, 2024 );

        self::assertSame( '12', $result['view_model']->draw_sizes['10'] );
        self::assertSame( 99, $league->num_matches_total );
    }

    private function run_overview( object $competition, Event $event, object $league, object $league_repository, int $season ): array {
        $event_query_service = $this->createMock( Event_Query_Service::class );
        $event_query_service->method( 'get_leagues' )->willReturn( array( $league ) );

        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->method( 'get_competition_by_season' )->willReturn( $competition );
        $competition_service->method( 'get_events_for_competition' )->willReturn( array( $event ) );
        $competition_service->method( 'get_competition_overview' )->willReturn(
            new \Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO(
                (object) array( 'id' => 1, 'name' => 'Senior Cup', 'settings' => '{}', 'num_events' => 1, 'num_teams' => 8, 'num_clubs' => 4, 'num_players' => 16 )
            )
        );
        $competition_service->method( 'get_clubs_for_competition' )->willReturn( array() );

        $controller = $this->resolve_controller(
            Cup_Overview_Admin_Controller::class,
            array(
                'competition_service' => $competition_service,
                'event_query_service' => $event_query_service,
                'league_repository'   => $league_repository,
            )
        );

        return $controller->overview_page( array( 'competition_id' => '1', 'season' => (string) $season ), array() );
    }

    public function test_get_builds_overview_view_model_when_venue_club_not_found(): void {
        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Senior Cup',
            type: Competition_Type::CUP,
            seasons: Competition_Test_Factory::season_map( '2026', array( 'date_closing' => '2020-01-01', 'venue' => 999 ) )
        );

        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::once() )
            ->method( 'get_competition_by_season' )
            ->with( 1, 2026 )
            ->willReturn( $competition );
        $competition_service->expects( self::once() )
            ->method( 'get_events_for_competition' )
            ->with( 1, 2026 )
            ->willReturn( array() );
        $competition_service->expects( self::once() )
            ->method( 'get_competition_overview' )
            ->with( 1, 2026 )
            ->willReturn(
                new \Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO(
                    (object) array( 'id' => 1, 'name' => 'Senior Cup', 'settings' => '{}', 'num_events' => 0, 'num_teams' => 0, 'num_clubs' => 0, 'num_players' => 0 )
                )
            );
        $competition_service->expects( self::once() )
            ->method( 'get_clubs_for_competition' )
            ->with( 1, 2026 )
            ->willReturn( array() );

        $club_service = $this->createMock( Club_Service::class );
        $club_service->expects( self::once() )
            ->method( 'get_club' )
            ->with( 999 )
            ->willThrowException( new Club_Not_Found_Exception( 'Club not found' ) );

        $controller = $this->resolve_controller(
            Cup_Overview_Admin_Controller::class,
            array(
                'competition_service' => $competition_service,
                'club_service'        => $club_service,
            )
        );

        $result = $controller->overview_page( array( 'competition_id' => '1', 'season' => '2026' ), array() );

        self::assertInstanceOf( Cup_Overview_Page_View_Model::class, $result['view_model'] );
        self::assertTrue( $result['view_model']->cup_season->is_active );
        self::assertNull( $result['view_model']->cup_season->venue_name );
    }

    public function test_get_builds_overview_view_model_when_venue_is_empty(): void {
        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Senior Cup',
            type: Competition_Type::CUP,
            seasons: Competition_Test_Factory::season_map( '2026', array( 'date_closing' => '2020-01-01', 'venue' => 0 ) )
        );

        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::once() )
            ->method( 'get_competition_by_season' )
            ->with( 1, 2026 )
            ->willReturn( $competition );
        $competition_service->expects( self::once() )
            ->method( 'get_events_for_competition' )
            ->with( 1, 2026 )
            ->willReturn( array() );
        $competition_service->expects( self::once() )
            ->method( 'get_competition_overview' )
            ->with( 1, 2026 )
            ->willReturn(
                new \Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO(
                    (object) array( 'id' => 1, 'name' => 'Senior Cup', 'settings' => '{}', 'num_events' => 0, 'num_teams' => 0, 'num_clubs' => 0, 'num_players' => 0 )
                )
            );
        $competition_service->expects( self::once() )
            ->method( 'get_clubs_for_competition' )
            ->with( 1, 2026 )
            ->willReturn( array() );

        $club_service = $this->createMock( Club_Service::class );
        $club_service->expects( self::never() )
            ->method( 'get_club' );

        $controller = $this->resolve_controller(
            Cup_Overview_Admin_Controller::class,
            array(
                'competition_service' => $competition_service,
                'club_service'        => $club_service,
            )
        );

        $result = $controller->overview_page( array( 'competition_id' => '1', 'season' => '2026' ), array() );

        self::assertInstanceOf( Cup_Overview_Page_View_Model::class, $result['view_model'] );
        self::assertTrue( $result['view_model']->cup_season->is_active );
        self::assertNull( $result['view_model']->cup_season->venue_name );
    }
}
