<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use Racketmanager\Application\Competition\Ports\Competition_Event_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Services\Season_Service;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Service_Interface;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Admin_League;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO;
use Racketmanager\RacketManager;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Creates_Admin_Delivery_Container;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

#[\PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations]
final class Admin_League_Delivery_Test extends TestCase {
    use Creates_Admin_Delivery_Container;
    use \Racketmanager\Tests\Helpers\Creates_Event_Query_Service;
    use Manages_Wordpress_Globals;

    private Simple_Container $container;
    private Competition_Service $competition_service;
    private \Racketmanager\Services\Season_Service $season_service;
    private Admin_League $screen;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_stubs_current_user_can'] = true;
        $GLOBALS['wp_stubs_current_user_id']  = 1;

        $this->container           = $this->create_admin_delivery_container(
            renderer: new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            flash_store: new \Racketmanager\Admin\Flash\Admin_Flash_Message_Store()
        );
        $this->competition_service = $this->createStub( Competition_Service::class );
        $this->season_service      = $this->createStub( \Racketmanager\Services\Season_Service::class );
        $this->season_service->method( 'get_all_seasons' )->willReturn( array( '2026' ) );
        $this->container->set( Competition_Service::class, $this->competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class, $this->competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface::class, $this->competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Finder_Interface::class, $this->competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface::class, $this->competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface::class, $this->competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface::class, $this->competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Config_Interface::class, $this->competition_service );
        $this->container->set( Competition_Event_Reader_Interface::class, $this->competition_service );
        $this->container->set( Competition_Event_Removal_Interface::class, $this->competition_service );
        $this->container->set( Season_Service::class, $this->season_service );

        $plugin                   = $this->createStub( RacketManager::class );
        $plugin->container        = $this->container;
        $GLOBALS['racketmanager'] = $plugin;

        $this->screen = $this->container->get( Admin_League::class );
    }

    private function rebuild_screen(): void {
        $this->screen = $this->container->get( Admin_League::class );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
    public function test_match_edit_page_uses_requested_final_round(): void {
        $_GET = array( 'league_id' => '42', 'season' => '2026', 'final' => 'semi', 'mode' => 'edit' );
        $_POST = array();
        $competition = Competition_Test_Factory::create( id: 1, type: Competition_Type::CUP );
        $event = \Racketmanager\Domain\Competition\Event::from_object(
            (object) array(
                'id' => 93,
                'name' => 'Event',
                'type' => 'singles',
                'seasons' => array( '2026' => array( 'name' => '2026' ) ),
            ),
            $competition
        );
        $league = \Racketmanager\Domain\Competition\League::from_object( (object) array( 'id' => 42, 'title' => 'Finals' ), $event );
        $league->set_mode( 'championship' );
        $league->set_num_teams_total( 8 );
        $league->set_season( '2026' );
        $GLOBALS['wp_stubs_leagues'][42] = $league;
        $repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class );
        $repository->method( 'query_league_teams' )->willReturn( 8 );
        $repository->expects( self::once() )->method( 'query_matches' )
            ->with( 42, self::callback( static fn( array $args ): bool => 'semi' === $args['final'] ), false )
            ->willReturn( array() );
        $this->container->set(
            League_Query_Service_Interface::class,
            new \Racketmanager\Services\Competition\League_Query_Service(
                $repository,
                $this->createStub( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class ),
                $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class )
            )
        );
        $this->rebuild_screen();
        ob_start();
        try {
            $this->screen->display_match_page();
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
        self::assertSame( 'semi', $league->championship->get_current_final_key() );
        self::assertStringContainsString( 'Edit Matches - Semi', $html );
    }

    public function test_display_overview_page_renders_entries_with_entry_urls(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET                      = array( 'page' => 'racketmanager-leagues', 'view' => 'overview', 'competition_id' => '1', 'season' => '2026' );

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Mixed League',
            type: Competition_Type::LEAGUE,
            seasons: Competition_Test_Factory::season_map(
                '2026',
                array(
                    'date_closing' => '2026-12-31',
                    'entries'      => array(),
                )
            )
        );
        $overview = new Competition_Overview_DTO(
            (object) array(
                'id'          => 1,
                'name'        => 'Mixed League',
                'settings'    => wp_json_encode( array( 'competition_code' => 'ML' ) ),
                'num_events'  => 0,
                'num_teams'   => 0,
                'num_clubs'   => 1,
                'num_players' => 0,
            )
        );
        $entries = array(
            (object) array(
                'id'         => 1,
                'shortcode'  => 'WTC',
                'team_count' => 2,
            ),
        );

        $competition_service = $this->createMock( Competition_Service::class );
        $this->container->set( Competition_Service::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Finder_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Config_Interface::class, $competition_service );
        $this->container->set( Competition_Event_Reader_Interface::class, $competition_service );
        $this->container->set( Competition_Event_Removal_Interface::class, $competition_service );
        $screen = $this->container->get( Admin_League::class );

        $competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willReturn( $competition );
        $competition_service->expects( self::once() )
            ->method( 'get_events_with_details_for_competition' )
            ->with( 1, 2026 )
            ->willReturn( array() );
        $competition_service->expects( self::once() )
            ->method( 'get_competition_overview' )
            ->with( 1, 2026 )
            ->willReturn( $overview );
        $competition_service->expects( self::once() )
            ->method( 'get_clubs_for_competition' )
            ->with( 1, '2026' )
            ->willReturn( $entries );

        $warnings = array();
        set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
            static function ( int $severity, string $message ) use ( &$warnings ): bool {
                $warnings[] = $message;
                return true;
            }
        );
        ob_start();
        try {
            $screen->display_overview_page();
        } finally {
            $output = (string) ob_get_clean();
            restore_error_handler();
        }

        $this->assertSame( array(), $warnings );
        $this->assertStringContainsString( 'WTC', $output );
        $this->assertStringContainsString( '/entry-form/mixed-league/2026/wtc/', $output );
        $this->assertStringContainsString( '2', $output );
    }

    public function test_display_event_page_renders_leagues_table_with_precomputed_matches(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET                      = array( 'page' => 'racketmanager-leagues', 'view' => 'event', 'event_id' => '10', 'season' => '2026' );

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Mixed League',
            type: Competition_Type::LEAGUE,
        );

        $champ_ref = new \ReflectionClass( \Racketmanager\Domain\Tournament\Championship::class );
        $champ_obj = $champ_ref->newInstanceWithoutConstructor();
        $prop      = $champ_ref->getProperty( 'num_teams_first_round' );
        $prop->setAccessible( true );
        $prop->setValue( $champ_obj, 16 );

        $league_champ = League_Test_Factory::from_object( (object) array( 'id' => 101, 'title' => 'Division Cup' ) );
        $league_champ->set_is_championship( true );
        $league_champ->set_num_teams_total( 8 );
        $league_champ->set_championship( $champ_obj );

        $league_std = League_Test_Factory::from_object( (object) array( 'id' => 102, 'title' => 'Division 1' ) );
        $league_std->set_is_championship( false );
        $league_std->set_num_teams_total( 6 );

        $league_repository = $this->createStub( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class );
        $league_repository->method( 'query_matches' )->willReturn( 30 );
        $this->container->set( League_Repository_Interface::class, fn() => $league_repository );
        $this->container->set(
            League_Query_Service_Interface::class,
            new \Racketmanager\Services\Competition\League_Query_Service(
                $league_repository,
                $this->createStub( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class ),
                $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class )
            )
        );

        $event                  = new \Racketmanager\Domain\Competition\Event();
        $event->set_id( 10 );
        $event->set_name( 'Mixed Doubles' );
        $event->set_competition( $competition );
        $event->set_is_championship( false );
        $event->set_current_season( array( 'name' => '2026' ) );
        $this->container->set(
            Event_Query_Service::class,
            $this->event_query_service( $this->event_repository_with_results( array( 'query_leagues' => array( $league_champ, $league_std ) ) ) )
        );

        $GLOBALS['wp_stubs_events'][10] = $event;
        $this->rebuild_screen();

        $warnings = array();
        set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
            static function ( int $severity, string $message ) use ( &$warnings ): bool {
                $warnings[] = $message;
                return true;
            }
        );
        ob_start();
        try {
            $this->screen->display_event_page();
        } finally {
            $output = (string) ob_get_clean();
            restore_error_handler();
        }

        $this->assertSame( array(), $warnings );
        $this->assertStringContainsString( 'Division Cup', $output );
        $this->assertStringContainsString( 'Division 1', $output );
        $this->assertMatchesRegularExpression( '#<td[^>]*>\s*16\s*</td>#', $output );
        $this->assertMatchesRegularExpression( '#<td[^>]*>\s*30\s*</td>#', $output );
    }

    public function test_display_constitution_page_renders_constitution_table_and_team_counts(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET                      = array( 'page' => 'racketmanager-leagues', 'view' => 'constitution', 'event_id' => '10', 'season' => '2026' );

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Mixed League',
            type: Competition_Type::LEAGUE,
            seasons: Competition_Test_Factory::season_map(
                '2026',
                array(
                    'date_start' => '2026-10-01',
                    'date_end'   => '2027-03-31',
                )
            )
        );

        $league1 = $this->createStub( \Racketmanager\Domain\Competition\League::class );
        League_Test_Factory::set_property( $league1, 'id', 101 );
        League_Test_Factory::set_property( $league1, 'title', 'Division 1' );

        $team1                   = (object) array(
            'table_id'         => 1,
            'old_league_title' => 'Division 1',
            'old_league_id'    => 101,
            'league_id'        => 101,
            'title'            => 'Leigh 1',
            'team_id'          => 501,
            'status'           => 'champion',
            'old_rank'         => 1,
            'rank'             => 1,
            'points_plus'      => 20,
            'add_points'       => 0,
            'rating'           => '10.5',
            'profile'          => '1',
        );

        $event                  = $this->getMockBuilder( \Racketmanager\Domain\Competition\Event::class )->disableOriginalConstructor()->onlyMethods( [ 'get_seasons' ] )->getMock();
        $event->set_id( 10 );
        $event->set_name( 'Mixed Doubles' );
        $event->set_competition( $competition );
        $event->set_is_box( false );
        $event->set_leagues( array( $league1 ) );
        $event->set_current_season( array( 'name' => '2026' ) );
        $event->expects( self::once() )->method( 'get_seasons' )->willReturn( array( array( 'name' => '2026' ) ) );

        $event_repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\Event_Repository_Interface::class );
        $event_repository->expects( self::once() )->method( 'query_leagues' )->willReturn( array( $league1 ) );
        $event_repository->expects( self::once() )->method( 'query_teams' )
            ->with( 10, self::callback( static fn( array $args ): bool => true === $args['count'] && '2026' === $args['season'] ) )
            ->willReturn( 6 );
        $event_repository->expects( self::once() )->method( 'query_constitution' )->willReturn( array( $team1 ) );
        $league_repository = $this->createStub( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class );
        $league_repository->method( 'find_by_id' )->willReturn( $league1 );
        $league_repository->method( 'query_league_teams' )->willReturn( 6 );
        $this->container->set( League_Repository_Interface::class, fn() => $league_repository );
        $this->container->set(
            League_Query_Service_Interface::class,
            new \Racketmanager\Services\Competition\League_Query_Service(
                $league_repository,
                $this->createStub( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class ),
                $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class )
            )
        );
        $this->container->set(
            Event_Query_Service::class,
            $this->event_query_service( $event_repository, null, null, $league_repository )
        );

        $GLOBALS['wp_stubs_events'][10] = $event;
        $this->rebuild_screen();

        $warnings = array();
        set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
            static function ( int $severity, string $message ) use ( &$warnings ): bool {
                $warnings[] = $message;
                return true;
            }
        );
        ob_start();
        try {
            $this->screen->display_constitution_page();
        } finally {
            $output = (string) ob_get_clean();
            restore_error_handler();
        }

        $this->assertSame( array(), $warnings );
        $this->assertStringContainsString( 'Constitution - Mixed Doubles 2026', $output );
        $this->assertStringContainsString( 'Division 1', $output );
        $this->assertStringContainsString( 'Leigh 1', $output );
        $this->assertMatchesRegularExpression( '#<div[^>]*class="[^"]*col-4[^"]*text-end[^"]*"[^>]*>\s*6\s*</div>#', $output );
    }

    public function test_display_schedule_page_passes_popped_flash_data_to_controller(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET                      = array( 'page' => 'racketmanager-leagues', 'view' => 'plan', 'competition_id' => '1', 'season' => '2026' );

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Mixed League',
            type: Competition_Type::LEAGUE,
            seasons: Competition_Test_Factory::season_map( '2026' ),
            current_season: array( 'name' => '2026' )
        );

        $competition_service = $this->createMock( \Racketmanager\Services\Competition_Service::class );
        $competition_service->method( 'get_competition' )->willReturn( $competition );
        $competition_service->method( 'get_events_for_competition' )->willReturn( array() );

        $report_data = array(
            'retry'             => 1,
            'scheduled'         => 12,
            'conflicts'         => array(
                array(
                    'week'     => 'Week 1',
                    'division' => 'Division 1',
                    'home'     => 'Team A',
                    'with'     => 'Team B',
                    'court'    => 'Court 1',
                ),
            ),
            'alerts'            => array(),
            'resource_pairings' => array(),
        );

        $flash_store = $this->createMock( \Racketmanager\Admin\Flash\Admin_Flash_Message_Store::class );
        $flash_store->expects( self::once() )
            ->method( 'pop' )
            ->willReturn(
                array(
                    'message'      => 'Schedule generated',
                    'message_type' => false,
                    'flash_data'   => array( 'schedule_report' => $report_data ),
                )
            );

        $container = $this->create_admin_delivery_container(
            services: array(
                'competition_service' => $competition_service,
                'season_service'      => $this->season_service,
            ),
            renderer: new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            flash_store: $flash_store
        );

        $screen = $container->get( Admin_League::class );

        ob_start();
        $screen->display_schedule_page();
        $output = (string) ob_get_clean();

        $this->assertStringContainsString( 'Schedule generated', $output );
        $this->assertStringContainsString( 'Scheduling report - 1 attempts, 12 fixtures created', $output );
        $this->assertStringContainsString( 'Court conflicts', $output );
        $this->assertStringContainsString( 'Court 1', $output );
    }

    public function test_handle_display_routes_teams_page(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET                      = array( 'page' => 'racketmanager-leagues', 'view' => 'teams', 'league_id' => '42', 'season' => '2026' );

        $competition = Competition_Test_Factory::create( id: 1, name: 'Mixed League', type: Competition_Type::LEAGUE );
        $event       = \Racketmanager\Domain\Competition\Event::from_object(
            (object) array( 'id' => 10, 'name' => 'Mixed Doubles', 'type' => 'doubles', 'seasons' => array( '2026' => array( 'name' => '2026' ) ) ),
            $competition
        );
        $league      = \Racketmanager\Domain\Competition\League::from_object(
            (object) array( 'id' => 42, 'title' => 'Division 1' ),
            $event
        );
        $GLOBALS['wp_stubs_leagues'][42] = $league;

        $team_service = $this->createMock( \Racketmanager\Services\Team_Service::class );
        $team_service->method( 'get_club_teams' )->willReturn( array() );
        $this->container->set( Team_Service_Interface::class, $team_service );

        $this->rebuild_screen();

        ob_start();
        $this->screen->handle_display( 'teams' );
        $output = (string) ob_get_clean();

        $this->assertStringContainsString( 'Add Teams', $output );
    }

    public function test_handle_display_routes_contact_page(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET                      = array( 'page' => 'racketmanager-leagues', 'view' => 'contact', 'league_id' => '42', 'season' => '2026' );

        $competition = Competition_Test_Factory::create( id: 1, name: 'Mixed League', type: Competition_Type::LEAGUE );
        $event       = \Racketmanager\Domain\Competition\Event::from_object(
            (object) array( 'id' => 10, 'name' => 'Mixed Doubles', 'type' => 'doubles', 'seasons' => array( '2026' => array( 'name' => '2026' ) ) ),
            $competition
        );
        $league      = \Racketmanager\Domain\Competition\League::from_object(
            (object) array( 'id' => 42, 'title' => 'Division 1' ),
            $event
        );
        $GLOBALS['wp_stubs_leagues'][42] = $league;

        $this->rebuild_screen();

        ob_start();
        $this->screen->handle_display( 'contact' );
        $output = (string) ob_get_clean();

        $this->assertStringContainsString( '<form class="g-3 mt-3 form-control"', $output );
        $this->assertStringContainsString( 'name="contactTeamPreview"', $output );
    }

    public function test_handle_display_routes_seasons_page(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET                      = array( 'page' => 'racketmanager-leagues', 'view' => 'seasons', 'competition_id' => '1' );

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Mixed League',
            type: Competition_Type::LEAGUE,
            seasons: Competition_Test_Factory::season_map( '2026' )
        );

        $competition_service = $this->createStub( Competition_Service::class );
        $competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->container->set( Competition_Service::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Finder_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Config_Interface::class, $competition_service );
        $this->container->set( Competition_Event_Reader_Interface::class, $competition_service );
        $this->container->set( Competition_Event_Removal_Interface::class, $competition_service );

        $this->rebuild_screen();

        ob_start();
        $this->screen->handle_display( 'seasons' );
        $output = (string) ob_get_clean();

        $this->assertStringContainsString( 'Seasons', $output );
    }

    public function test_handle_display_delegates_modify_and_config_to_competition_screen(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET                      = array( 'competition_id' => '1', 'season' => '2026' );

        $competition = Competition_Test_Factory::create(
            id: 1,
            name: 'Mixed League',
            type: Competition_Type::LEAGUE,
            seasons: Competition_Test_Factory::season_map( '2026' )
        );

        $competition_service = $this->createStub( Competition_Service::class );
        $competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->container->set( Competition_Service::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Finder_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Config_Interface::class, $competition_service );
        $this->container->set( Competition_Event_Reader_Interface::class, $competition_service );
        $this->container->set( Competition_Event_Removal_Interface::class, $competition_service );

        $this->rebuild_screen();

        ob_start();
        $this->screen->handle_display( 'modify' );
        $modify_output = (string) ob_get_clean();

        $this->assertStringContainsString( 'Modify season', $modify_output );

        ob_start();
        $this->screen->handle_display( 'config' );
        $config_output = (string) ob_get_clean();

        $this->assertStringContainsString( 'Mixed League', $config_output );
        $this->assertStringContainsString( 'data-action="racketmanager_manage-competition-config"', $config_output );
    }

    public function test_handle_display_delegates_team_to_club_screen(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET                      = array( 'edit' => '10' );

        $team = $this->createStub( \Racketmanager\Domain\Team\Team::class );
        $team_service = $this->createStub( \Racketmanager\Services\Team_Service::class );
        $team_service->method( 'get_team_by_id' )->willReturn( $team );
        $this->container->set( Team_Service_Interface::class, $team_service );

        $club_service = $this->createStub( \Racketmanager\Services\Club_Service::class );
        $club_service->method( 'get_clubs' )->willReturn( array() );
        $this->container->set( Club_Service_Interface::class, $club_service );

        $this->rebuild_screen();

        ob_start();
        $this->screen->handle_display( 'team' );
        $output = (string) ob_get_clean();

        $this->assertStringContainsString( 'name="team_edit"', $output );
        $this->assertStringContainsString( 'name="updateLeague" value="team"', $output );
    }

    public function test_handle_display_delegates_event_config_to_event_screen(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_GET                      = array( 'competition_id' => '1', 'event_id' => '93' );

        $competition = Competition_Test_Factory::create( id: 1, name: 'Mixed League', type: Competition_Type::LEAGUE );
        $event       = \Racketmanager\Domain\Competition\Event::from_object(
            (object) array( 'id' => 93, 'name' => 'Mixed Doubles', 'type' => 'doubles', 'settings' => array() ),
            $competition
        );

        $competition_service = $this->createStub( Competition_Service::class );
        $competition_service->method( 'get_by_id' )->willReturn( $competition );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $this->container->set( Competition_Service::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Finder_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface::class, $competition_service );
        $this->container->set( \Racketmanager\Application\Competition\Ports\Competition_Config_Interface::class, $competition_service );
        $this->container->set( Competition_Event_Reader_Interface::class, $competition_service );
        $this->container->set( Competition_Event_Removal_Interface::class, $competition_service );

        $this->rebuild_screen();

        ob_start();
        $this->screen->handle_display( 'event-config' );
        $output = (string) ob_get_clean();

        $this->assertStringContainsString( 'Mixed Doubles - config', $output );
    }

    public function test_resolve_throws_logic_exception_when_dependency_is_missing(): void {
        $message_service = new \Racketmanager\Services\Admin\Admin_Message_Service( new \Racketmanager\Admin\Flash\Admin_Flash_Message_Store() );
        $actions         = new \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter(
            $message_service,
            new \Racketmanager\Infrastructure\Wordpress\Admin\Wp_Admin_Redirector(),
            new \Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request()
        );
        $screens         = new \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter(
            new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            $message_service
        );

        $screen = new Admin_League(
            message_service: $message_service,
            actions: $actions,
            screens: $screens,
        );

        $this->expectException( \LogicException::class );
        $this->expectExceptionMessage( "Service 'Racketmanager\Admin\Controllers\League_Competitions_Admin_Controller' is not available." );

        $screen->display_leagues_page();
    }

    public function test_resolve_throws_logic_exception_when_closure_returns_wrong_type(): void {
        $message_service = new \Racketmanager\Services\Admin\Admin_Message_Service( new \Racketmanager\Admin\Flash\Admin_Flash_Message_Store() );
        $actions         = new \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter(
            $message_service,
            new \Racketmanager\Infrastructure\Wordpress\Admin\Wp_Admin_Redirector(),
            new \Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request()
        );
        $screens         = new \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter(
            new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            $message_service
        );

        $screen = new Admin_League(
            message_service: $message_service,
            actions: $actions,
            screens: $screens,
            competitions_controller: fn() => new \stdClass(),
        );

        $this->expectException( \LogicException::class );
        $this->expectExceptionMessage( "Service 'Racketmanager\Admin\Controllers\League_Competitions_Admin_Controller' is not available." );

        $screen->display_leagues_page();
    }
}
