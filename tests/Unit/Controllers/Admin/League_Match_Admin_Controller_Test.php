<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use Exception;
use Racketmanager\Admin\Controllers\League_Match_Admin_Controller;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\View_Models\Tournament_Fixtures_Page_View_Model;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Team_Service;
use stdClass;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Helpers\Resolves_League_Admin_Controllers;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class League_Match_Admin_Controller_Test extends TestCase {
    use Resolves_League_Admin_Controllers;
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_SERVER['REQUEST_METHOD'] = 'GET';
    }

    protected function tearDown(): void {
        unset( $_SERVER['REQUEST_METHOD'] );
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_league( int $id = 42, bool $is_cup = false, ?array $final_teams = array(), ?string $groups = null, ?array $current_season_override = null, ?array $settings = null, ?array $finals = null ): League {
        $competition = Competition_Test_Factory::create( id: 1, type: $is_cup ? Competition_Type::CUP : Competition_Type::LEAGUE, settings: $settings );
        if ( $is_cup ) {
            $competition->set_is_championship( true );
        }
        $season_info = $current_season_override ?? array( 'name' => '2026' );
        $event       = \Racketmanager\Domain\Competition\Event::from_object(
            (object) array(
                'id'             => 93,
                'name'           => 'Event',
                'type'           => 'singles',
                'seasons'        => array( '2026' => $season_info ),
                'current_season' => $season_info,
            ),
            $competition
        );

        $league_data = array(
            'id'             => $id,
            'title'          => 'Division 1',
            'current_season' => $season_info,
        );
        if ( null !== $groups ) {
            $league_data['groups'] = $groups;
        }

        $league = League::from_object(
            (object) $league_data,
            $event
        );
        if ( null !== $groups ) {
            $league->set_groups( $groups );
        }
        $league->set_season( '2026' );
        if ( null !== $current_season_override ) {
            $league->set_current_season( $current_season_override );
        }
        $league->set_num_teams_total( 8 );
        if ( $is_cup ) {
            $league->set_mode( 'championship' );
            $league->set_is_championship( true );
            $championship            = $this->createStub( Championship::class );
            $championship->method( 'get_finals' )->willReturn(
                $finals ?? array(
                    'key'         => 'semi',
                    'name'        => 'Semi-Final',
                    'num_matches' => 2,
                    'round'       => 2,
                )
            );
            $championship->method( 'get_current_final_key' )->willReturn( $finals['key'] ?? 'semi' );
            $championship->method( 'get_final_teams' )->willReturn( $final_teams );
            $championship->method( 'get_final_keys' )->willReturn( 'semi' );
            $championship->method( '__get' )->willReturnCallback( static fn( string $name ): ?int => 'num_teams_first_round' === $name ? 8 : null );
            $league->set_championship( $championship );
        }

        return $league;
    }

    public function test_capability_failure(): void {
        $controller = $this->resolve_controller( League_Match_Admin_Controller::class );
        $this->deny_capability( 'edit_matches' );

        $this->expectException( Invalid_Status_Exception::class );
        $controller->match_page( array(), array() );
    }

    public function test_missing_league_throws(): void {
        $controller = $this->resolve_controller( League_Match_Admin_Controller::class );

        $this->expectException( League_Not_Found_Exception::class );
        $controller->match_page( array( 'league_id' => '999' ), array() );
    }

    public function test_unknown_edit_fixture_throws(): void {
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( self::once() )->method( 'find_by_id' )->with( 123 )->willReturn( null );

        $controller = $this->resolve_controller( League_Match_Admin_Controller::class, array( 'fixture_repository' => $fixture_repo ) );

        $this->expectException( Fixture_Not_Found_Exception::class );
        $controller->match_page( array( 'edit' => '123' ), array() );
    }

    public function test_get_edit_single_fixture_returns_view_model(): void {
        $league = $this->create_league( 42 );

        $fixture = new Fixture();
        $fixture->set_id( 123 );
        $fixture->set_league_id( 42 );
        $fixture->set_match_day( 3 );

        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'fixture_repository' => $fixture_repo,
                'league_service'     => $league_service,
            )
        );

        $result = $controller->match_page( array( 'edit' => '123' ), array() );

        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $result['view_model'] );
        self::assertTrue( $result['view_model']->edit );
        self::assertSame( 1, $result['view_model']->max_fixtures );
        self::assertSame( $fixture, $result['view_model']->fixtures[0] );
    }

    public function test_get_final_without_mode_treats_as_edit_mode_and_queries_matches(): void {
        $league = $this->create_league( 42, true );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'get_matches' )
            ->with( $league, self::callback( static fn( array $args ): bool => 'semi' === $args['final'] && array( 'id' => 'ASC' ) === $args['orderby'] ) )
            ->willReturn( array( (object) array( 'id' => 777 ) ) );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page( array( 'league_id' => '42', 'final' => 'semi' ), array() );

        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $result['view_model'] );
        self::assertStringContainsString( 'Edit Matches', $result['view_model']->form_title );
        self::assertCount( 1, $result['view_model']->fixtures );
        self::assertSame( 777, $result['view_model']->fixtures[0]->id );
    }

    public function test_get_final_with_add_mode_prepares_blank_fixtures(): void {
        $league = $this->create_league( 42, true );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service' => $league_service,
            )
        );

        $result = $controller->match_page( array( 'league_id' => '42', 'final' => 'final', 'mode' => 'add' ), array() );

        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $result['view_model'] );
        self::assertStringContainsString( 'Add Matches', $result['view_model']->form_title );
        self::assertSame( 'final', $result['view_model']->final_key );
    }

    public function test_final_without_championship_throws(): void {
        $league = $this->create_league( 42, false );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service' => $league_service,
            )
        );

        $this->expectException( Invalid_Status_Exception::class );
        $controller->match_page( array( 'league_id' => '42', 'final' => 'semi' ), array() );
    }

    public function test_get_add_matches_returns_view_model(): void {
        $league = $this->create_league( 42 );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );
        $league_query_service->method( 'set_season' )->willReturnCallback(
            static function ( League $league ): void {
                $league->set_num_teams_total( 8 );
            }
        );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page( array( 'league_id' => '42' ), array() );

        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $result['view_model'] );
        self::assertFalse( $result['view_model']->edit );
        self::assertSame( 8, $result['view_model']->max_fixtures );
    }

    /**
     * Runs add mode for a non-cup league with the given total team count.
     *
     * @param int                  $num_teams_total Total teams.
     * @param array<string, mixed> $extra_query Additional query args.
     *
     * @return Tournament_Fixtures_Page_View_Model
     */
    private function run_add_mode_with_team_total( int $num_teams_total, array $extra_query = array() ): Tournament_Fixtures_Page_View_Model {
        $league = $this->create_league( 42, false );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );
        $league_query_service->method( 'set_season' )->willReturnCallback(
            static function ( League $league ) use ( $num_teams_total ): void {
                $league->set_num_teams_total( $num_teams_total );
            }
        );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        return $controller->match_page( array_merge( array( 'league_id' => '42' ), $extra_query ), array() )['view_model'];
    }

    public function test_add_mode_zero_count_with_numeric_season_returns_year_placeholder(): void {
        $vm = $this->run_add_mode_with_team_total( 0, array( 'season' => '2025' ) );

        self::assertSame( 0, $vm->max_fixtures );
        self::assertCount( 1, $vm->fixtures );
        self::assertSame( 2025, $vm->fixtures[0]->year );
        self::assertFalse( property_exists( $vm->fixtures[0], 'hour' ) );
        self::assertFalse( property_exists( $vm->fixtures[0], 'minutes' ) );
    }

    public function test_add_mode_zero_count_without_season_uses_current_year(): void {
        $vm = $this->run_add_mode_with_team_total( 0 );

        self::assertCount( 1, $vm->fixtures );
        self::assertSame( gmdate( 'Y' ), $vm->fixtures[0]->year );
    }

    public function test_add_mode_positive_count_fixtures_have_no_year(): void {
        $vm = $this->run_add_mode_with_team_total( 3, array( 'season' => '2025' ) );

        self::assertCount( 3, $vm->fixtures );
        foreach ( $vm->fixtures as $fixture ) {
            self::assertFalse( property_exists( $fixture, 'year' ) );
            self::assertTrue( property_exists( $fixture, 'hour' ) );
            self::assertTrue( property_exists( $fixture, 'minutes' ) );
        }
    }

    public function test_single_cup_edit_with_null_final_teams_resolves_without_error(): void {
        $league = $this->create_league( 42, true, null );
        self::assertNull( $league->championship->get_final_teams( 'semi' ) );

        $fixture = new Fixture();
        $fixture->set_id( 123 );
        $fixture->set_league_id( 42 );
        $fixture->set_match_day( 3 );
        $fixture->set_final_round( 'semi' );
        $fixture->set_home_team( 10 );
        $fixture->set_away_team( 20 );

        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'fixture_repository'   => $fixture_repo,
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page( array( 'edit' => '123' ), array() );

        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $result['view_model'] );
        self::assertTrue( $result['view_model']->single_cup_game );
        self::assertSame( '', $result['view_model']->home_title );
        self::assertSame( '', $result['view_model']->away_title );
    }

    public function test_finals_add_mode_with_null_final_teams_resolves_without_error(): void {
        $league = $this->create_league( 42, true, null );
        self::assertNull( $league->championship->get_final_teams( 'semi' ) );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page( array( 'league_id' => '42', 'final' => 'semi', 'mode' => 'add' ), array() );

        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $result['view_model'] );
        self::assertSame( 2, $result['view_model']->max_fixtures );
        self::assertCount( 2, $result['view_model']->fixtures );
        self::assertSame( array(), $result['view_model']->teams );
        foreach ( $result['view_model']->fixtures as $fixture ) {
            self::assertNull( $fixture->home_team );
            self::assertNull( $fixture->away_team );
        }
    }

    public function test_match_day_mode_for_league_queries_matches_and_builds_view_model(): void {
        $league = $this->create_league( 42, false );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $match1     = (object) array( 'id' => 101, 'match_day' => 2 );
        $match2     = (object) array( 'id' => 102, 'match_day' => 2 );
        $team_alpha = (object) array( 'id' => 1, 'title' => 'Alpha' );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'get_matches' )
            ->with(
                $league,
                array(
                    'match_day' => 2,
                    'season'    => '2026',
                )
            )
            ->willReturn( array( $match1, $match2 ) );

        $league_query_service->expects( self::once() )
            ->method( 'get_league_teams' )
            ->with(
                $league,
                array(
                    'season'  => '2026',
                    'orderby' => array( 'title' => 'ASC' ),
                )
            )
            ->willReturn( array( $team_alpha ) );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'match_day' => '2',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertTrue( $vm->edit );
        self::assertTrue( $vm->bulk );
        self::assertFalse( $vm->is_finals );
        self::assertFalse( $vm->single_cup_game );
        self::assertSame( 2, $vm->match_day );
        self::assertSame( 2, $vm->max_fixtures );
        self::assertSame( '2026', $vm->season );
        self::assertSame( 'Edit Matches - Match Day 2', $vm->form_title );
        self::assertSame( 'Edit Matches', $vm->submit_title );
        self::assertSame( array( $match1, $match2 ), $vm->fixtures );
        self::assertSame( array( $team_alpha ), $vm->teams );
    }

    public function test_match_day_mode_for_cup_respects_group_and_season_override(): void {
        $league = $this->create_league( 42, true, array(), 'Group A;Group B' );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $match_found = (object) array( 'id' => 555, 'match_day' => 4, 'group' => 'Group B' );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'get_matches' )
            ->with(
                $league,
                array(
                    'match_day' => 4,
                    'season'    => '2027',
                    'group'     => 'Group B',
                )
            )
            ->willReturn( array( $match_found ) );

        $league_query_service->expects( self::once() )
            ->method( 'get_league_teams' )
            ->with(
                $league,
                array(
                    'season'  => '2027',
                    'orderby' => array( 'title' => 'ASC' ),
                )
            )
            ->willReturn( array() );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'match_day' => '4',
                'group'     => 'Group B',
                'season'    => '2027',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertTrue( $vm->edit );
        self::assertTrue( $vm->bulk );
        self::assertSame( 4, $vm->match_day );
        self::assertSame( '2027', $vm->season );
        self::assertSame( array( $match_found ), $vm->fixtures );
    }

    public function test_match_day_mode_for_cup_falls_back_to_default_group_when_omitted(): void {
        $league = $this->create_league( 42, true, array(), 'Group Alpha;Group Beta' );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'get_matches' )
            ->with(
                $league,
                array(
                    'match_day' => 1,
                    'season'    => '2026',
                    'group'     => 'Group Alpha',
                )
            )
            ->willReturn( array() );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'match_day' => '1',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertTrue( $vm->bulk );
        self::assertSame( 1, $vm->match_day );
        self::assertSame( 'Edit Matches - Match Day 1', $vm->form_title );
    }

    public function test_cup_add_matches_calculates_max_fixtures_and_uses_default_group(): void {
        $league = $this->create_league(
            id: 42,
            is_cup: true,
            final_teams: array(),
            groups: 'Group East;Group West',
            current_season_override: array(
                'name'            => '2026',
                'num_match_days'  => 3,
            )
        );
        $league->set_num_teams( 6 );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );
        $league_query_service->method( 'get_league_teams' )->willReturn( array() );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'season'    => '2026',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertFalse( $vm->edit );
        self::assertTrue( $vm->bulk );
        self::assertSame( 'Add Matches - Group Group East', $vm->form_title );
        self::assertSame( 'Add Matches', $vm->submit_title );
        // Match count calculated as ceil((6 teams / 2) * 3 match days) = 9.
        self::assertSame( 9, $vm->max_fixtures );
        self::assertCount( 9, $vm->fixtures );
        self::assertSame( 18, $vm->fixtures[0]->hour );
        self::assertSame( 0, $vm->fixtures[0]->minutes );
    }

    public function test_single_cup_edit_resolves_numeric_team_titles_and_catches_exception(): void {
        $league = $this->create_league( 42, true, array() );

        $fixture = new Fixture();
        $fixture->set_id( 301 );
        $fixture->set_league_id( 42 );
        $fixture->set_match_day( 1 );
        $fixture->set_final_round( 'semi' );
        $fixture->set_home_team( 100 );
        $fixture->set_away_team( 200 );

        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $team_service = $this->createMock( Team_Service::class );
        $home_team    = new Team();
        $home_team->set_title( 'Home Titans' );
        $team_service->expects( self::exactly( 2 ) )
            ->method( 'get_team_by_id' )
            ->willReturnCallback(
                static function ( int $id ) use ( $home_team ): Team {
                    if ( 100 === $id ) {
                        return $home_team;
                    }
                    throw new Exception( 'Team lookup failed' );
                }
            );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'fixture_repository'   => $fixture_repo,
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
                'team_service'         => $team_service,
            )
        );

        $result = $controller->match_page( array( 'edit' => '301' ), array() );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertTrue( $vm->single_cup_game );
        self::assertSame( 'Home Titans', $vm->home_title );
        self::assertSame( '', $vm->away_title );
    }

    public function test_single_cup_edit_resolves_placeholder_team_titles_from_final_teams(): void {
        $final_teams = array(
            '1_quarter_1' => (object) array( 'title' => 'Winner QF 1' ),
            '1_quarter_2' => (object) array( 'title' => 'Winner QF 2' ),
        );
        $league      = $this->create_league( 42, true, $final_teams );

        $fixture = new Fixture();
        $fixture->set_id( 302 );
        $fixture->set_league_id( 42 );
        $fixture->set_final_round( 'semi' );
        $fixture->set_home_team( '1_quarter_1' );
        $fixture->set_away_team( '1_quarter_2' );

        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );
        $team_service         = $this->createMock( Team_Service::class );
        $team_service->expects( self::never() )->method( 'get_team_by_id' );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'fixture_repository'   => $fixture_repo,
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
                'team_service'         => $team_service,
            )
        );

        $result = $controller->match_page( array( 'edit' => '302' ), array() );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertTrue( $vm->single_cup_game );
        self::assertSame( 'Winner QF 1', $vm->home_title );
        self::assertSame( 'Winner QF 2', $vm->away_title );
    }

    public function test_finals_add_mode_first_round_seeds_bracket_pairings(): void {
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::CUP );
        $event       = \Racketmanager\Domain\Competition\Event::from_object(
            (object) array(
                'id'             => 93,
                'name'           => 'Event',
                'type'           => 'singles',
                'seasons'        => array( '2026' => array( 'name' => '2026' ) ),
                'current_season' => array( 'name' => '2026' ),
            ),
            $competition
        );

        $league = League::from_object(
            (object) array(
                'id'             => 42,
                'title'          => 'Cup Division',
                'current_season' => array( 'name' => '2026' ),
            ),
            $event
        );
        $league->set_season( '2026' );
        $league->set_mode( 'championship' );
        $league->set_is_championship( true );

        $final_teams = array(
            '1_' => (object) array( 'id' => 10, 'title' => 'Seed 1' ),
            '8_' => (object) array( 'id' => 18, 'title' => 'Seed 8' ),
            '5_' => (object) array( 'id' => 15, 'title' => 'Seed 5' ),
            '4_' => (object) array( 'id' => 14, 'title' => 'Seed 4' ),
            '3_' => (object) array( 'id' => 13, 'title' => 'Seed 3' ),
            '6_' => (object) array( 'id' => 16, 'title' => 'Seed 6' ),
            '7_' => (object) array( 'id' => 17, 'title' => 'Seed 7' ),
            '2_' => (object) array( 'id' => 12, 'title' => 'Seed 2' ),
        );

        $championship = $this->createStub( Championship::class );
        $championship->method( 'get_finals' )->willReturn(
            array(
                'key'         => 'quarter',
                'name'        => 'Quarter-Final',
                'num_matches' => 4,
                'round'       => 1,
            )
        );
        $championship->method( 'get_current_final_key' )->willReturn( 'quarter' );
        $championship->method( 'get_final_teams' )->willReturn( $final_teams );
        $championship->method( '__get' )->willReturnCallback( static fn( string $name ): ?int => 'num_teams_first_round' === $name ? 8 : null );
        $league->set_championship( $championship );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'final'     => 'quarter',
                'mode'      => 'add',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertSame( 4, $vm->max_fixtures );
        self::assertCount( 4, $vm->fixtures );

        // Seed array for max_matches=4: [1, 5, 3, 7]
        // Match 0: home = 1, away = (8+1)-1 = 8 -> home_team = 10, away_team = 18; host = 'home' (round 1 is odd)
        self::assertSame( 10, $vm->fixtures[0]->home_team );
        self::assertSame( 18, $vm->fixtures[0]->away_team );
        self::assertSame( 'home', $vm->fixtures[0]->host );

        // Match 1: home = 5, away = (8+1)-5 = 4 -> home_team = 15, away_team = 14
        self::assertSame( 15, $vm->fixtures[1]->home_team );
        self::assertSame( 14, $vm->fixtures[1]->away_team );

        // Match 2: home = 3, away = (8+1)-3 = 6 -> home_team = 13, away_team = 16
        self::assertSame( 13, $vm->fixtures[2]->home_team );
        self::assertSame( 16, $vm->fixtures[2]->away_team );

        // Match 3: home = 7, away = (8+1)-7 = 2 -> home_team = 17, away_team = 12
        self::assertSame( 17, $vm->fixtures[3]->home_team );
        self::assertSame( 12, $vm->fixtures[3]->away_team );
    }

    public function test_finals_add_mode_subsequent_round_references_previous_round(): void {
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::CUP );
        $event       = \Racketmanager\Domain\Competition\Event::from_object(
            (object) array(
                'id'             => 93,
                'name'           => 'Event',
                'type'           => 'singles',
                'seasons'        => array( '2026' => array( 'name' => '2026' ) ),
                'current_season' => array( 'name' => '2026' ),
            ),
            $competition
        );

        $league = League::from_object(
            (object) array(
                'id'             => 42,
                'title'          => 'Cup Division',
                'current_season' => array( 'name' => '2026' ),
            ),
            $event
        );
        $league->set_season( '2026' );
        $league->set_mode( 'championship' );
        $league->set_is_championship( true );

        $final_teams = array(
            '1_quarter_1' => (object) array( 'id' => 201, 'title' => 'Winner QF 1' ),
            '1_quarter_2' => (object) array( 'id' => 202, 'title' => 'Winner QF 2' ),
            '1_quarter_3' => (object) array( 'id' => 203, 'title' => 'Winner QF 3' ),
            '1_quarter_4' => (object) array( 'id' => 204, 'title' => 'Winner QF 4' ),
        );

        $championship = $this->createStub( Championship::class );
        $championship->method( 'get_finals' )->willReturn(
            array(
                'key'         => 'semi',
                'name'        => 'Semi-Final',
                'num_matches' => 2,
                'round'       => 2,
            )
        );
        $championship->method( 'get_current_final_key' )->willReturn( 'semi' );
        $championship->method( 'get_final_keys' )->willReturnCallback(
            static function ( ?int $round = null ): string {
                return ( 1 === $round ) ? 'quarter' : 'semi';
            }
        );
        $championship->method( 'get_final_teams' )->willReturn( $final_teams );
        $championship->method( '__get' )->willReturnCallback( static fn( string $name ): ?int => 'num_teams_first_round' === $name ? 8 : null );
        $league->set_championship( $championship );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'final'     => 'semi',
                'mode'      => 'add',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertSame( 2, $vm->max_fixtures );
        self::assertCount( 2, $vm->fixtures );

        // Round 2 (even round) -> host is 'away'
        self::assertSame( 'away', $vm->fixtures[0]->host );
        // Match 0: 1_quarter_1 vs 1_quarter_2
        self::assertSame( 201, $vm->fixtures[0]->home_team );
        self::assertSame( 202, $vm->fixtures[0]->away_team );

        // Match 1: 1_quarter_3 vs 1_quarter_4
        self::assertSame( 'away', $vm->fixtures[1]->host );
        self::assertSame( 203, $vm->fixtures[1]->home_team );
        self::assertSame( 204, $vm->fixtures[1]->away_team );
    }

    public function test_finals_add_mode_odd_subsequent_round_hosts_at_home(): void {
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::CUP );
        $competition->set_is_championship( true );
        $event = \Racketmanager\Domain\Competition\Event::from_object(
            (object) array(
                'id'             => 93,
                'name'           => 'Event',
                'type'           => 'singles',
                'seasons'        => array( '2026' => array( 'name' => '2026' ) ),
                'current_season' => array( 'name' => '2026' ),
            ),
            $competition
        );

        $league = League::from_object(
            (object) array(
                'id'             => 42,
                'title'          => 'Cup Division',
                'current_season' => array( 'name' => '2026' ),
            ),
            $event
        );
        $league->set_season( '2026' );
        $league->set_mode( 'championship' );
        $league->set_is_championship( true );

        $final_teams = array(
            '1_semi_1' => (object) array( 'id' => 301, 'title' => 'Winner SF 1' ),
            '1_semi_2' => (object) array( 'id' => 302, 'title' => 'Winner SF 2' ),
        );

        $championship = $this->createStub( Championship::class );
        $championship->method( 'get_finals' )->willReturn(
            array(
                'key'         => 'round3',
                'name'        => 'Round 3',
                'num_matches' => 1,
                'round'       => 3,
            )
        );
        $championship->method( 'get_current_final_key' )->willReturn( 'round3' );
        $championship->method( 'get_final_keys' )->willReturnCallback(
            static function ( ?int $round = null ): string {
                return ( 2 === $round ) ? 'semi' : 'round3';
            }
        );
        $championship->method( 'get_final_teams' )->willReturn( $final_teams );
        $championship->method( '__get' )->willReturnCallback( static fn( string $name ): ?int => 'num_teams_first_round' === $name ? 8 : null );
        $league->set_championship( $championship );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'final'     => 'round3',
                'mode'      => 'add',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertSame( 1, $vm->max_fixtures );
        self::assertCount( 1, $vm->fixtures );

        // Round 3 is odd (3 & 1 === 1) -> host is 'home'
        self::assertSame( 'home', $vm->fixtures[0]->host );
        self::assertSame( 301, $vm->fixtures[0]->home_team );
        self::assertSame( 302, $vm->fixtures[0]->away_team );
    }

    public function test_finals_add_mode_final_key_omits_host(): void {
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::CUP );
        $competition->set_is_championship( true );
        $event = \Racketmanager\Domain\Competition\Event::from_object(
            (object) array(
                'id'             => 93,
                'name'           => 'Event',
                'type'           => 'singles',
                'seasons'        => array( '2026' => array( 'name' => '2026' ) ),
                'current_season' => array( 'name' => '2026' ),
            ),
            $competition
        );

        $league = League::from_object(
            (object) array(
                'id'             => 42,
                'title'          => 'Cup Division',
                'current_season' => array( 'name' => '2026' ),
            ),
            $event
        );
        $league->set_season( '2026' );
        $league->set_mode( 'championship' );
        $league->set_is_championship( true );

        $championship = $this->createStub( Championship::class );
        $championship->method( 'get_finals' )->willReturn(
            array(
                'key'         => 'final',
                'name'        => 'Final',
                'num_matches' => 1,
                'round'       => 2,
            )
        );
        $championship->method( 'get_current_final_key' )->willReturn( 'final' );
        $championship->method( 'get_final_teams' )->willReturn( array() );
        $championship->method( '__get' )->willReturnCallback( static fn( string $name ): ?int => 'num_teams_first_round' === $name ? 8 : null );
        $league->set_championship( $championship );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'final'     => 'final',
                'mode'      => 'add',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertCount( 1, $vm->fixtures );
        // For final_key === 'final', host property is not assigned
        self::assertFalse( property_exists( $vm->fixtures[0], 'host' ) );
    }

    public function test_finals_edit_mode_with_home_away_applies_leg_filter(): void {
        $league = $this->create_league(
            id: 42,
            is_cup: true,
            final_teams: array(),
            current_season_override: array(
                'name'      => '2026',
                'home_away' => 'true',
            )
        );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $leg1_match           = (object) array( 'id' => 888, 'leg' => 1 );
        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'get_matches' )
            ->with(
                $league,
                array(
                    'final'   => 'semi',
                    'orderby' => array( 'id' => 'ASC' ),
                    'leg'     => 1,
                )
            )
            ->willReturn( array( $leg1_match ) );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'final'     => 'semi',
                'mode'      => 'edit',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertTrue( $vm->edit );
        self::assertTrue( $vm->is_finals );
        self::assertSame( array( $leg1_match ), $vm->fixtures );
    }

    public function test_post_league_id_is_used_when_query_has_no_league_id(): void {
        $league = $this->create_league( 42 );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )
            ->method( 'get_league' )
            ->with( 42 )
            ->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page( array(), array( 'league_id' => '42' ) );

        $vm = $result['view_model'];
        self::assertInstanceOf( Tournament_Fixtures_Page_View_Model::class, $vm );
        self::assertFalse( $vm->edit );
        self::assertSame( 8, $vm->max_fixtures );
        self::assertCount( 8, $vm->fixtures );
    }

    public function test_finals_edit_with_empty_final_key_uses_current_final_key(): void {
        $league = $this->create_league( 42, true );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'get_matches' )
            ->with(
                $league,
                array(
                    'final'   => 'semi',
                    'orderby' => array( 'id' => 'ASC' ),
                )
            )
            ->willReturn( array() );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'final'     => '',
                'mode'      => 'edit',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertTrue( $vm->is_finals );
        self::assertTrue( $vm->edit );
        self::assertSame( 'semi', $vm->final_key );
    }

    public function test_finals_edit_for_final_key_does_not_apply_leg_filter_when_home_away(): void {
        $league = $this->create_league(
            id: 42,
            is_cup: true,
            current_season_override: array(
                'name'      => '2026',
                'home_away' => 'true',
            )
        );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $final_match          = (object) array( 'id' => 889 );
        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'get_matches' )
            ->with(
                $league,
                array(
                    'final'   => 'final',
                    'orderby' => array( 'id' => 'ASC' ),
                )
            )
            ->willReturn( array( $final_match ) );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'final'     => 'final',
                'mode'      => 'edit',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertSame( 'final', $vm->final_key );
        self::assertSame( array( $final_match ), $vm->fixtures );
    }

    public function test_finals_add_with_unsupported_first_round_count_falls_back_to_first_seed(): void {
        $league = $this->create_league(
            id: 42,
            is_cup: true,
            final_teams: array(
                '1_' => (object) array( 'id' => 10, 'title' => 'Seed 1' ),
                '8_' => (object) array( 'id' => 18, 'title' => 'Seed 8' ),
            ),
            finals: array(
                'key'         => 'quarter',
                'name'        => 'Quarter-Final',
                'num_matches' => 3,
                'round'       => 1,
            )
        );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'final'     => 'quarter',
                'mode'      => 'add',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertSame( 3, $vm->max_fixtures );
        self::assertCount( 3, $vm->fixtures );
        // Unsupported match count has no seed table, so every match falls back to seed 1 versus seed 8.
        foreach ( $vm->fixtures as $fixture ) {
            self::assertSame( 10, $fixture->home_team );
            self::assertSame( 18, $fixture->away_team );
        }
    }

    public function test_finals_add_uses_custom_default_match_start_time(): void {
        $league = $this->create_league(
            id: 42,
            is_cup: true,
            settings: array( 'default_match_start_time' => array( 'hour' => 20, 'minutes' => 30 ) )
        );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'final'     => 'semi',
                'mode'      => 'add',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertCount( 2, $vm->fixtures );
        foreach ( $vm->fixtures as $fixture ) {
            self::assertSame( 20, $fixture->hour );
            self::assertSame( 30, $fixture->minutes );
        }
    }

    public function test_non_cup_add_matches_sets_flags_count_and_default_times(): void {
        $league = $this->create_league( 42 );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page(
            array(
                'league_id' => '42',
                'season'    => '2026',
            ),
            array()
        );

        $vm = $result['view_model'];
        self::assertFalse( $vm->edit );
        self::assertFalse( $vm->bulk );
        self::assertFalse( $vm->is_finals );
        self::assertSame( 'add', $vm->mode );
        self::assertSame( 'Add Matches', $vm->form_title );
        self::assertSame( 'Add Matches', $vm->submit_title );
        self::assertSame( 1, $vm->match_day );
        self::assertSame( 8, $vm->max_fixtures );
        self::assertCount( 8, $vm->fixtures );
        foreach ( $vm->fixtures as $fixture ) {
            self::assertSame( 18, $fixture->hour );
            self::assertSame( 0, $fixture->minutes );
        }
        // Pre-existing behaviour, documented and not intended: the year set on $matches[0] is overwritten by the
        // generation loop, so it never reaches the view model. This assertion locks in current behaviour only.
        self::assertFalse( property_exists( $vm->fixtures[0], 'year' ) );
    }

    public function test_default_add_matches_uses_custom_default_match_start_time(): void {
        $league = $this->create_league(
            id: 42,
            settings: array( 'default_match_start_time' => array( 'hour' => 21, 'minutes' => 15 ) )
        );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $league_query_service = $this->createStub( League_Query_Service::class );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page( array( 'league_id' => '42' ), array() );

        $vm = $result['view_model'];
        self::assertCount( 8, $vm->fixtures );
        foreach ( $vm->fixtures as $fixture ) {
            self::assertSame( 21, $fixture->hour );
            self::assertSame( 15, $fixture->minutes );
        }
    }

    public function test_single_edit_without_final_round_uses_league_teams_for_league(): void {
        $league = $this->create_league( 42 );

        $fixture = new Fixture();
        $fixture->set_id( 401 );
        $fixture->set_league_id( 42 );
        $fixture->set_match_day( 2 );

        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $team                 = (object) array( 'id' => 5, 'title' => 'Beta' );
        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( self::once() )
            ->method( 'get_league_teams' )
            ->with(
                $league,
                array(
                    'season'  => '2026',
                    'orderby' => array( 'title' => 'ASC' ),
                )
            )
            ->willReturn( array( $team ) );

        $controller = $this->resolve_controller(
            League_Match_Admin_Controller::class,
            array(
                'fixture_repository'   => $fixture_repo,
                'league_service'       => $league_service,
                'league_query_service' => $league_query_service,
            )
        );

        $result = $controller->match_page( array( 'edit' => '401' ), array() );

        $vm = $result['view_model'];
        self::assertTrue( $vm->edit );
        self::assertFalse( $vm->single_cup_game );
        self::assertSame( '', $vm->home_title );
        self::assertSame( '', $vm->away_title );
        self::assertSame( array( $team ), $vm->teams );
        self::assertSame( 1, $vm->max_fixtures );
    }
}
