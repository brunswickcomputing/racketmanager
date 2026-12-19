<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use Racketmanager\Presentation\Presenters\Admin_Message_Presenter;

use Racketmanager\Application\Admin\DTO\Admin_Message_Item;
use Racketmanager\Application\Admin\DTO\Admin_Message_List;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Admin\Controllers\League_Standings_Admin_Controller;
use Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter;
use Racketmanager\Admin\View_Models\League_Standings_Page_View_Model;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Services\Admin\League\League_Contact_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Match_Action_Dispatcher;
use Racketmanager\Services\Admin\League\League_Team_Action_Dispatcher;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Standings\Standings_Service;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Helpers\Resolves_League_Admin_Controllers;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class League_Standings_Admin_Controller_Test extends TestCase {
    use Resolves_League_Admin_Controllers;
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_stubs_current_user_can'] = true;
        $GLOBALS['wp_stubs_leagues']          = array();
        $_SERVER['REQUEST_METHOD']            = 'GET';
        $_GET                                 = array();
        $_POST                                = array();
    }

    protected function tearDown(): void {
        unset( $_SERVER['REQUEST_METHOD'] );
        \Racketmanager\Admin\Controllers\Admin_Redirect_Url_Builder::set_resolver( null );
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_league( int $id = 42, bool $is_championship = false, array $seasons = array( '2026' => array( 'name' => '2026' ) ) ): League {
        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Premier League',
            type: $is_championship ? Competition_Type::CUP : Competition_Type::LEAGUE
        );
        if ( $is_championship ) {
            $competition->settings['mode'] = 'championship';
        }

        $event = Event::from_object(
            (object) array(
                'id'             => 93,
                'name'           => 'Mixed Doubles',
                'type'           => 'doubles',
                'seasons'        => $seasons,
                'current_season' => empty( $seasons ) ? null : array( 'name' => '2026' ),
            ),
            $competition
        );

        $league = League::from_object(
            (object) array(
                'id'             => $id,
                'title'          => 'Division 1',
                'current_season' => empty( $seasons ) ? null : array( 'name' => '2026' ),
            ),
            $event
        );

        if ( ! empty( $seasons ) ) {
            $league->set_season( '2026' );
        }
        $league->set_num_teams_count( 2 );
        $league->set_num_teams_total( 2 );

        if ( $is_championship ) {
            $league->set_mode( 'championship' );
            $league->set_is_championship( true );
            $championship            = $this->createStub( Championship::class );
            $championship->method( 'get_finals' )->willReturn(
                array(
                    array(
                        'key'         => 'semi',
                        'name'        => 'Semi-Final',
                        'num_matches' => 2,
                        'round'       => 2,
                    ),
                )
            );
            $championship->method( 'get_current_final_key' )->willReturn( 'semi' );
            $league->set_championship( $championship );
        }

        $GLOBALS['wp_stubs_leagues'][ $id ] = $league;

        return $league;
    }

    public function test_capability_failure(): void {
        $controller = $this->resolve_controller( League_Standings_Admin_Controller::class );
        $this->deny_capability( 'view_leagues' );

        $this->expectException( Invalid_Status_Exception::class );
        $controller->league_page( array(), array() );
    }

    public function test_missing_league_id_throws(): void {
        $controller = $this->resolve_controller( League_Standings_Admin_Controller::class );

        $this->expectException( League_Not_Found_Exception::class );
        $this->expectExceptionMessage( 'League id not found' );
        $controller->league_page( array(), array() );
    }

    public function test_unknown_league_throws(): void {
        $controller = $this->resolve_controller( League_Standings_Admin_Controller::class );

        $this->expectException( League_Not_Found_Exception::class );
        $this->expectExceptionMessage( 'League not found' );
        $controller->league_page( array( 'league_id' => '999' ), array() );
    }

    public function test_get_regular_league_returns_view_model_with_crosstable_and_matches(): void {
        $league = $this->create_league( 42, false );

        $team1 = League_Team::from_object( (object) array( 'id' => 11, 'title' => 'Westcliff 1', 'rank' => 1 ) );
        $team2 = League_Team::from_object( (object) array( 'id' => 22, 'title' => 'Leigh 2', 'rank' => 2 ) );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->method( 'get_league_teams' )->willReturn( array( $team1, $team2 ) );
        $league_query_service->method( 'get_matches' )->willReturn( array() );
        $league_query_service->method( 'set_num_matches' )->willReturn( new \Racketmanager\Application\League\DTOs\League_View_State() );
        $league_query_service->expects( self::exactly( 4 ) )
            ->method( 'get_crosstable_field' )
            ->with( $league, self::anything(), self::anything() )
            ->willReturnCallback( static fn( $l, int $team_id, int $opponent_id ): string => $team_id === $opponent_id ? '&nbsp;' : "{$team_id}v{$opponent_id}" );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->league_page( array( 'league_id' => '42', 'season' => '2026' ), array() );

        self::assertArrayHasKey( 'view_model', $result );
        $vm = $result['view_model'];
        self::assertInstanceOf( League_Standings_Page_View_Model::class, $vm );
        self::assertFalse( $vm->cup );
        self::assertSame( array(), $vm->finals );
        self::assertSame( 'standings', $vm->tab );
        self::assertCount( 2, $vm->crosstable_teams );
        self::assertSame( '&nbsp;', $vm->crosstable_cells[11][11] );
        self::assertSame( '11v22', $vm->crosstable_cells[11][22] );
        self::assertSame( '22v11', $vm->crosstable_cells[22][11] );
        self::assertSame( '&nbsp;', $vm->crosstable_cells[22][22] );
    }

    public function test_get_championship_league_uses_finals_presenter_and_empty_matches(): void {
        $league = $this->create_league( 42, true );

        $raw = new Fixture();
        $raw->set_id( 77 );
        $raw->set_league_id( 42 );
        $raw->set_final( 'semi' );
        $raw->set_season( '2026' );
        $raw->set_date( '2026-05-09 11:00:00' );
        $raw->set_location( 'Club Court' );

        $home = $this->createStub( Team::class );
        $home->method( 'get_name' )->willReturn( 'Cup Home' );
        $away = $this->createStub( Team::class );
        $away->method( 'get_name' )->willReturn( 'Cup Away' );

        $details = new Fixture_Details_DTO(
            $raw,
            $league,
            $league->event,
            $league->event->competition,
            new Team_Details_DTO( $home ),
            new Team_Details_DTO( $away ),
        );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->method( 'get_matches' )->willReturn( array( $raw ) );

        $fixture_detail_service = $this->createMock( \Racketmanager\Services\Fixture\Fixture_Detail_Service::class );
        $fixture_detail_service->expects( self::once() )
            ->method( 'get_fixture_with_details' )
            ->with( $raw )
            ->willReturn( $details );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_query_service'   => $league_query_service,
                'fixture_detail_service' => $fixture_detail_service,
            )
        );

        $result = $controller->league_page( array( 'league_id' => '42', 'season' => '2026' ), array() );

        self::assertArrayHasKey( 'view_model', $result );
        $vm = $result['view_model'];
        self::assertInstanceOf( League_Standings_Page_View_Model::class, $vm );
        self::assertTrue( $vm->cup );
        self::assertNotEmpty( $vm->finals );
        self::assertSame( array(), $vm->matches );
        self::assertSame( array(), $vm->crosstable_cells );
        self::assertSame( array(), $vm->crosstable_teams );
    }

    public function test_get_with_match_day_calls_set_match_day_and_sets_tab_to_matches(): void {
        $league = $this->create_league( 42, false );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'set_match_day' )
            ->with( $league, -1 );
        $league_query_service->method( 'get_league_teams' )->willReturn( array() );
        $league_query_service->method( 'get_matches' )->willReturn( array() );
        $league_query_service->method( 'set_num_matches' )->willReturn( new \Racketmanager\Application\League\DTOs\League_View_State() );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->league_page( array( 'league_id' => '42', 'match_day' => '-1' ), array() );

        self::assertArrayHasKey( 'view_model', $result );
        $vm = $result['view_model'];
        self::assertSame( 'matches', $vm->tab );
        self::assertSame( -1, $vm->match_day );
    }

    public function test_get_without_match_display_setting_defaults_to_current_match_day(): void {
        $league = $this->create_league( 42, false );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'set_match_day' )
            ->with( $league, 'current' );
        $league_query_service->method( 'get_league_teams' )->willReturn( array() );
        $league_query_service->method( 'get_matches' )->willReturn( array() );
        $league_query_service->method( 'set_num_matches' )->willReturn( new \Racketmanager\Application\League\DTOs\League_View_State() );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_query_service' => $league_query_service,
            )
        );

        $controller->league_page( array( 'league_id' => '42', 'season' => '2026' ), array() );
    }

    public function test_get_with_standingstable_calls_standings_service(): void {
        $league = $this->create_league( 42, false );

        $standings_service = $this->createMock( Standings_Service::class );
        $standings_service->expects( self::once() )
            ->method( 'get_standings' )
            ->with( $league, self::callback( 'is_array' ), 3, 'all' )
            ->willReturn( array() );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'standings_service' => $standings_service,
            )
        );

        $result = $controller->league_page( array( 'league_id' => '42', 'standingstable' => 'match_day-3' ), array() );
        self::assertInstanceOf( League_Standings_Page_View_Model::class, $result['view_model'] );
    }

    public function test_get_with_standingstable_home_mode_calls_standings_service(): void {
        $league = $this->create_league( 42, false );

        $standings_service = $this->createMock( Standings_Service::class );
        $standings_service->expects( self::once() )
            ->method( 'get_standings' )
            ->with( $league, self::callback( 'is_array' ), 0, 'home' )
            ->willReturn( array() );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'standings_service' => $standings_service,
            )
        );

        $result = $controller->league_page( array( 'league_id' => '42', 'standingstable' => 'home' ), array() );
        self::assertInstanceOf( League_Standings_Page_View_Model::class, $result['view_model'] );
    }

    public function test_get_without_event_seasons_returns_notice_message_and_view_model(): void {
        $league = $this->create_league( 42, false, seasons: array() );

        $controller = $this->resolve_controller( League_Standings_Admin_Controller::class );
        $result     = $controller->league_page( array( 'league_id' => '42' ), array() );

        self::assertArrayHasKey( 'message', $result );
        self::assertStringContainsString( 'You need to add at least one season', $result['message'] );
        self::assertTrue( $result['message_type'] );
        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( League_Standings_Page_View_Model::class, $result['view_model'] );
    }

    public function test_post_update_league_team_on_championship_sets_preliminary_tab_and_returns_view_model(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $league                    = $this->create_league( 42, true );

        $controller = $this->resolve_controller( League_Standings_Admin_Controller::class );
        $result     = $controller->league_page(
            array( 'league_id' => '42', 'season' => '2026' ),
            array( 'updateLeague' => 'team' )
        );

        self::assertArrayNotHasKey( 'redirect', $result );
        self::assertArrayHasKey( 'view_model', $result );
        self::assertSame( 'preliminary', $result['view_model']->tab );
    }

    public function test_post_contact_team_delegates_to_dispatcher_and_redirects(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $league                    = $this->create_league( 42, false );

        $notification = $this->createMock( \Racketmanager\Application\Competition\Ports\Admin_Notification_Sender_Interface::class );
        $notification->expects( self::once() )
            ->method( 'contact_league_teams' )
            ->with( $league, '2026', 'Hello captains' )
            ->willReturn( true );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'competition_notification_service' => $notification,
            )
        );

        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues', 'season' => '2026' ),
            array(
                'contactTeam'  => '1',
                'league_id'    => '42',
                'season'       => '2026',
                'emailMessage' => 'Hello captains',
            )
        );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( 'page=racketmanager-leagues', $result['redirect'] );
        self::assertStringNotContainsString( 'view=', $result['redirect'] );
        self::assertStringNotContainsString( 'tab=', $result['redirect'] );
        self::assertArrayNotHasKey( 'flash_data', $result );
        self::assertSame( 'Email sent to captains', $result['message'] );
        self::assertFalse( $result['message_type'] );
    }

    public function test_post_team_actions_delegates_to_dispatcher_and_redirects_with_tab_and_flash(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $league                    = $this->create_league( 42, false );

        $league_service = $this->createMock( \Racketmanager\Services\League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );
        $league_service->expects( self::once() )
            ->method( 'rank_teams' )
            ->willReturn( true );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_service' => $league_service,
            )
        );

        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues', 'league_id' => '42' ),
            array(
                'saveRanking' => '1',
                'table_id'    => array( 11, 22 ),
            )
        );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( 'view=league', $result['redirect'] );
        self::assertArrayHasKey( 'flash_data', $result );
        self::assertSame( array(), $result['flash_data'] );
        self::assertSame( 'team_ranking_saved', $result['message'] );
        self::assertFalse( $result['message_type'] );
    }

    public function test_post_team_actions_redirects_to_portal_league_path_in_portal_context(): void {
        $resolver = new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver(
            new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper(),
            force_portal_context: true
        );
        \Racketmanager\Admin\Controllers\Admin_Redirect_Url_Builder::set_resolver( $resolver );

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $league                    = $this->create_league( 15, false );

        $league_service = $this->createMock( \Racketmanager\Services\League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );
        $league_service->expects( self::once() )
            ->method( 'rank_teams' )
            ->willReturn( true );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_service' => $league_service,
            )
        );

        $result = $controller->league_page(
            array( 'league_id' => '15', 'season' => '2026' ),
            array(
                'saveRanking' => '1',
                'table_id'    => array( 11, 22 ),
            )
        );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( '/manage/leagues/league?', $result['redirect'] );
        self::assertStringContainsString( 'league_id=15', $result['redirect'] );
        self::assertStringContainsString( 'season=2026', $result['redirect'] );
        self::assertSame( 'team_ranking_saved', $result['message'] );
        self::assertFalse( $result['message_type'] );
    }

    public function test_post_add_teams_on_championship_redirects_with_preliminary_tab(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $league                    = $this->create_league( 42, true );

        $league_service = $this->createMock( \Racketmanager\Services\League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );
        $league_service->expects( self::once() )
            ->method( 'add_team_to_league' )
            ->with( 11, 42, 2026 );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_service' => $league_service,
            )
        );

        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues', 'league_id' => '42', 'season' => '2026' ),
            array(
                'action'   => 'addTeamsToLeague',
                'team'     => array( 11 ),
                'season'   => '2026',
                'event_id' => '93',
            )
        );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( 'tab=preliminary', $result['redirect'] );
        self::assertSame( 'Team added', Admin_Message_Presenter::render( $result['message'] ) );
        self::assertFalse( $result['message_type'] );
    }

    public function test_post_match_actions_delegates_to_dispatcher_and_redirects_with_tab_and_flash(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $league                    = $this->create_league( 42, false );

        $fixture_maintenance = $this->createMock( \Racketmanager\Services\Fixture\Fixture_Maintenance_Service::class );
        $fixture_maintenance->expects( self::once() )
            ->method( 'delete_fixture' )
            ->with( 101 );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'fixture_maintenance_service' => $fixture_maintenance,
            )
        );

        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues' ),
            array(
                'league_id'  => '42',
                'delMatches' => '1',
                'match'      => array( 101 ),
            )
        );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( 'tab=matches', $result['redirect'] );
        self::assertStringNotContainsString( 'view=league', $result['redirect'] );
        self::assertArrayHasKey( 'flash_data', $result );
        self::assertSame( array(), $result['flash_data'] );
        self::assertSame( 'Match id 101 deleted', Admin_Message_Presenter::render( $result['message'] ) );
        self::assertFalse( $result['message_type'] );
    }

    public function test_post_match_results_action_redirects_and_maps_flash_data(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $league                    = $this->create_league( 42, false );

        $fixture_result_manager = $this->createMock( \Racketmanager\Services\Fixture\Fixture_Result_Manager::class );
        $fixture_result_manager->expects( self::once() )
            ->method( 'update_match_results' )
            ->with( $league, array( 202 ), array( 202 => 4 ), array( 202 => 2 ), array(), '2026', false )
            ->willReturn( 1 );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'fixture_result_manager' => $fixture_result_manager,
            )
        );

        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues' ),
            array(
                'league_id'    => '42',
                'updateLeague' => 'results',
                'season'       => '2026',
                'matches'      => array( 202 ),
                'home_points'  => array( 202 => 4 ),
                'away_points'  => array( 202 => 2 ),
            )
        );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( 'tab=matches', $result['redirect'] );
        self::assertStringNotContainsString( 'view=league', $result['redirect'] );
        self::assertArrayHasKey( 'flash_data', $result );
        self::assertSame( array(), $result['flash_data'] );
        self::assertEquals( new Admin_Message_Item( Admin_Message::MATCH_RESULTS_UPDATED, array( 'count' => 1 ) ), $result['message'] );
        self::assertFalse( $result['message_type'] );
    }

    public function test_post_routing_precedence_prioritizes_contact_over_team_and_match(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $league                    = $this->create_league( 42, false );

        $notification = $this->createMock( \Racketmanager\Application\Competition\Ports\Admin_Notification_Sender_Interface::class );
        $notification->expects( self::once() )
            ->method( 'contact_league_teams' )
            ->with( $league, '2026', 'Hello captains' )
            ->willReturn( true );

        $league_service = $this->createMock( \Racketmanager\Services\League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );
        $league_service->expects( self::never() )
            ->method( 'rank_teams' );

        $fixture_maintenance = $this->createMock( \Racketmanager\Services\Fixture\Fixture_Maintenance_Service::class );
        $fixture_maintenance->expects( self::never() )
            ->method( 'delete_fixture' );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'competition_notification_service' => $notification,
                'league_service'                   => $league_service,
                'fixture_maintenance_service'      => $fixture_maintenance,
            )
        );

        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues', 'season' => '2026' ),
            array(
                'league_id'    => '42',
                'season'       => '2026',
                'contactTeam'  => '1',
                'emailMessage' => 'Hello captains',
                'saveRanking'  => '1',
                'table_id'     => array( 11, 22 ),
                'delMatches'   => '1',
                'match'        => array( 101 ),
            )
        );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringNotContainsString( 'view=', $result['redirect'] );
        self::assertStringNotContainsString( 'tab=', $result['redirect'] );
        self::assertArrayNotHasKey( 'flash_data', $result );
        self::assertSame( 'Email sent to captains', $result['message'] );
    }

    public function test_post_routing_precedence_prioritizes_team_over_match(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $league                    = $this->create_league( 42, false );

        $league_service = $this->createMock( \Racketmanager\Services\League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );
        $league_service->expects( self::once() )
            ->method( 'rank_teams' )
            ->willReturn( true );

        $fixture_maintenance = $this->createMock( \Racketmanager\Services\Fixture\Fixture_Maintenance_Service::class );
        $fixture_maintenance->expects( self::never() )
            ->method( 'delete_fixture' );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_service'              => $league_service,
                'fixture_maintenance_service' => $fixture_maintenance,
            )
        );

        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues' ),
            array(
                'league_id'   => '42',
                'saveRanking' => '1',
                'table_id'    => array( 11, 22 ),
                'delMatches'  => '1',
                'match'       => array( 101 ),
            )
        );

        self::assertArrayNotHasKey( 'view_model', $result );
        self::assertArrayHasKey( 'redirect', $result );
        self::assertStringContainsString( 'view=league', $result['redirect'] );
        self::assertStringNotContainsString( 'tab=matches', $result['redirect'] );
        self::assertArrayHasKey( 'flash_data', $result );
        self::assertSame( 'team_ranking_saved', $result['message'] );
    }

    public function test_post_without_handled_action_falls_through_to_get_view_model(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $this->create_league( 42, false );

        $controller = $this->resolve_controller( League_Standings_Admin_Controller::class );

        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues', 'league_id' => '42', 'season' => '2026' ),
            array( 'unhandledAction' => '1' )
        );

        self::assertArrayNotHasKey( 'redirect', $result );
        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( League_Standings_Page_View_Model::class, $result['view_model'] );
    }

    public function test_get_empty_seasons_returns_warning_message(): void {
        $this->create_league( 42, false, array() );

        $controller = $this->resolve_controller( League_Standings_Admin_Controller::class );

        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues', 'league_id' => '42' ),
            array()
        );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertArrayHasKey( 'message', $result );
        self::assertTrue( $result['message_type'] );
        self::assertSame( 'You need to add at least one season for the competition', $result['message'] );
    }

    public function test_resolve_active_tab_overrides(): void {
        $championship_league = $this->create_league( 42, true );

        $controller = $this->resolve_controller( League_Standings_Admin_Controller::class );

        // 1. Post updateLeague=team on championship overrides tab to preliminary
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues', 'league_id' => '42', 'tab' => 'matches' ),
            array( 'updateLeague' => 'team' )
        );
        self::assertSame( 'preliminary', $result['view_model']->tab );

        // 2. Query match_day overrides tab to matches even on championship
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues', 'league_id' => '42', 'tab' => 'standings', 'match_day' => '3' ),
            array()
        );
        self::assertSame( 'matches', $result['view_model']->tab );

        // 3. Query match_paged overrides tab to matches
        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues', 'league_id' => '42', 'tab' => 'standings', 'match_paged' => '2' ),
            array()
        );
        self::assertSame( 'matches', $result['view_model']->tab );

        // 4. Invalid tab falls back to standings
        $result = $controller->league_page(
            array( 'page' => 'racketmanager-leagues', 'league_id' => '42', 'tab' => 'invalid_tab' ),
            array()
        );
        self::assertSame( 'standings', $result['view_model']->tab );
    }

    public function test_resolve_match_display_settings_and_query_args(): void {
        $league = $this->create_league( 42, false );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'set_match_day' )
            ->with( $league, 4 );

        $league_query_service->expects( self::once() )
            ->method( 'get_matches' )
            ->with(
                $league,
                self::callback(
                    function ( array $args ): bool {
                        return isset( $args['group'] ) && 'Group A' === $args['group']
                            && isset( $args['team_id'] ) && 11 === $args['team_id']
                            && isset( $args['season'] ) && '2026' === $args['season']
                            && isset( $args['limit'] ) && 30 === $args['limit']
                            && isset( $args['final'] ) && '' === $args['final']
                            && false === $args['cache']
                            && true === $args['reset_query_args'];
                    }
                )
            )
            ->willReturn( array() );
        $league_query_service->method( 'set_num_matches' )->willReturn( new \Racketmanager\Application\League\DTOs\League_View_State() );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->league_page(
            array(
                'league_id' => '42',
                'season'    => '2026',
                'group'     => 'Group A',
                'team_id'   => '11',
                'match_day' => '4',
            ),
            array()
        );

        self::assertSame( 4, $result['view_model']->match_day );
        self::assertSame( 'Group A', $result['view_model']->group );
        self::assertSame( 11, $result['view_model']->team_id );
    }

    public function test_resolve_match_display_settings_current_and_execution_order(): void {
        $league = $this->create_league( 42, false );
        $league->set_settings( array( 'match_display' => 'current_match_day' ) );

        $call_sequence        = array();
        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'set_season' )
            ->with( $league )
            ->willReturnCallback(
                function () use ( &$call_sequence ): void {
                    $call_sequence[] = 'set_season';
                }
            );

        $league_query_service->expects( self::once() )
            ->method( 'set_match_day' )
            ->with( $league, 'current' )
            ->willReturnCallback(
                function () use ( &$call_sequence ): void {
                    $call_sequence[] = 'set_match_day';
                }
            );

        $league_query_service->expects( self::once() )
            ->method( 'get_matches' )
            ->willReturnCallback(
                function () use ( &$call_sequence ): array {
                    $call_sequence[] = 'get_matches';
                    return array();
                }
            );

        $league_query_service->method( 'set_num_matches' )->willReturn( new \Racketmanager\Application\League\DTOs\League_View_State() );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->league_page(
            array(
                'league_id' => '42',
                'season'    => '2026',
            ),
            array()
        );

        self::assertFalse( $result['view_model']->match_day );
        self::assertSame( array( 'set_season', 'set_match_day', 'get_matches' ), $call_sequence );
    }

    public function test_resolve_match_display_settings_all(): void {
        $league = $this->create_league( 42, false );
        $league->set_settings( array( 'match_display' => 'all' ) );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'set_match_day' )
            ->with( $league, -1 );
        $league_query_service->method( 'get_matches' )->willReturn( array() );
        $league_query_service->method( 'set_num_matches' )->willReturn( new \Racketmanager\Application\League\DTOs\League_View_State() );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->league_page(
            array(
                'league_id' => '42',
                'season'    => '2026',
            ),
            array()
        );

        self::assertFalse( $result['view_model']->match_day );
    }

    public function test_resolve_standings_teams_filter(): void {
        $league = $this->create_league( 42, false );

        $team1 = League_Team::from_object( (object) array( 'id' => 11, 'title' => 'Westcliff 1', 'rank' => 1 ) );
        $team2 = League_Team::from_object( (object) array( 'id' => 22, 'title' => 'Leigh 2', 'rank' => 2 ) );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->method( 'get_league_teams' )->willReturn( array( $team1, $team2 ) );
        $league_query_service->method( 'get_matches' )->willReturn( array() );
        $league_query_service->method( 'set_num_matches' )->willReturn( new \Racketmanager\Application\League\DTOs\League_View_State() );

        $standings_service = $this->createMock( Standings_Service::class );
        $standings_service->expects( self::exactly( 2 ) )
            ->method( 'get_standings' )
            ->willReturnCallback(
                function ( $l, array $teams, int $match_day, string $mode ) use ( $league, $team1, $team2 ): array {
                    self::assertSame( $league, $l );
                    if ( 2 === $match_day && 'all' === $mode ) {
                        return array( $team2, $team1 );
                    }
                    if ( 0 === $match_day && 'home' === $mode ) {
                        return array( $team1 );
                    }
                    return array();
                }
            );

        $controller = $this->resolve_controller(
            League_Standings_Admin_Controller::class,
            array(
                'league_query_service' => $league_query_service,
                'standings_service'    => $standings_service,
            )
        );

        // 1. match_day filter
        $result = $controller->league_page(
            array(
                'league_id'      => '42',
                'season'         => '2026',
                'standingstable' => 'match_day-2',
            ),
            array()
        );
        self::assertSame( array( $team2, $team1 ), $result['view_model']->teams );

        // 2. mode filter ('home' or 'away')
        $result_home = $controller->league_page(
            array(
                'league_id'      => '42',
                'season'         => '2026',
                'standingstable' => 'home',
            ),
            array()
        );
        self::assertSame( array( $team1 ), $result_home['view_model']->teams );
    }
}
