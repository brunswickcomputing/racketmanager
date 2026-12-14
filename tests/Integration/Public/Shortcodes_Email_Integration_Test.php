<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Integration\Public;

use Racketmanager\Application\Competition\Ports\Competition_Event_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Finder_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Event_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Draw_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Fixture_Query_Interface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Email_Shortcode_Adapter;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Email_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Fixture\Fixture_Link_Service;
use Racketmanager\Services\Fixture\Fixture_Permission_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Tests\Helpers\Club_Test_Factory;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

#[AllowMockObjectsWithoutExpectations]
class Shortcodes_Email_Integration_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Email_Shortcode_Adapter $shortcode;
    private Email_Shortcode_Presenter $presenter;
    private array $rendered = [];
    private MockObject|Fixture_Repository_Interface $fixture_repo;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $container = new Simple_Container();

        $this->fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $league_repo        = $this->createMock( League_Repository_Interface::class );

        $comp_service = $this->createMock( Competition_Service::class );
        $comp_service->method( 'find_league_by_id' )->willReturnCallback( fn( int $id ) => $league_repo->find_by_id( $id ) );

        $team_service       = $this->createMock( Team_Service::class );
        $tournament_service = $this->createMock( Tournament_Service::class );

        $container->set( Fixture_Repository_Interface::class, $this->fixture_repo );
        $container->set( Competition_Repository_Interface::class, $this->createMock( Competition_Service::class ) );
        $container->set( Competition_Service::class, $comp_service );
        $container->set( Competition_Event_Reader_Interface::class, $comp_service );
        $container->set( Competition_Event_Removal_Interface::class, $comp_service );
        $container->set( Team_Service_Interface::class, $team_service );
        $container->set( Tournament_Lookup_Interface::class, $tournament_service );
        $container->set( Tournament_Finder_Interface::class, $tournament_service );
        $container->set( Tournament_Overview_Query_Interface::class, $tournament_service );
        $container->set( Tournament_Event_Query_Interface::class, $tournament_service );
        $container->set( Tournament_Draw_Query_Interface::class, $tournament_service );
        $container->set( Tournament_Player_Query_Interface::class, $tournament_service );
        $container->set( Tournament_Fixture_Query_Interface::class, $tournament_service );

        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'        => 555,
                'league_id' => 10,
                'home_team' => '1',
                'away_team' => '2',
                'date'      => '2026-06-01 00:00:00',
                'season'    => '2026',
                'host'      => 'home',
                'match_day' => 1,
            ]
        );
        $timed_fixture = Fixture_Factory::from_object(
            (object) [
                'id'            => 557,
                'league_id'     => 10,
                'home_team'     => '1',
                'away_team'     => '2',
                'date'          => '2026-06-08 19:30:00',
                'date_original' => '2026-06-01 19:30:00',
                'season'        => '2026',
                'host'          => 'home',
                'match_day'     => 1,
            ]
        );
        $this->fixture_repo->method( 'find_by_id' )->willReturnCallback(
            function ( int $id ) use ( $fixture, $timed_fixture ) {
                return match ( $id ) {
                      555     => $fixture,
                      557     => $timed_fixture,
                      default => null,
                };
            }
        );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 10 );
        $league->method( 'get_event_id' )->willReturn( 20 );
        $league->method( 'get_name' )->willReturn( 'Division 1' );
        League_Test_Factory::set_property( $league, 'current_season', [ 'name' => '2026' ] );
        $league_repo->method( 'find_by_id' )->willReturn( $league );

        $event = $this->createMock( Event::class );
        $event->method( 'get_id' )->willReturn( 20 );
        $event->method( 'get_competition_id' )->willReturn( 30 );
        $event->method( 'get_name' )->willReturn( 'Summer League' );
        $event->method( 'get_type' )->willReturn( 'league' );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event );

        $competition = Competition_Test_Factory::create(
            id: 30,
            name: 'Summer Competition',
            type: Competition_Type::LEAGUE
        );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $home_team_dto = $this->create_team_details_dto( 'Home Team', 'HTC', 'Captain Home', 'home@example.com', '111111' );
        $away_team_dto = $this->create_team_details_dto( 'Away Team', 'ATC', 'Captain Away', 'away@example.com', '222222' );

        $team_service->method( 'get_team_details' )->willReturnMap(
            [
                [ 1, $home_team_dto ],
                [ 2, $away_team_dto ],
            ]
        );

        $link_service = $this->createStub( Fixture_Link_Service::class );
        $perm_service = $this->createStub( Fixture_Permission_Service::class );
        $this->row_handler_instance = new \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler( $comp_service, $team_service, $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class ), $link_service, $perm_service, new \Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query( $this->createStub( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class ) ) );

        $this->presenter = new Email_Shortcode_Presenter(
            'https://example.com',
            'Test Tennis League',
            option_gateway: new Wp_Option_Gateway()
        );

        $renderer = $this->createStub( View_Renderer_Interface::class );
        $renderer->method( 'render_to_string' )->willReturnCallback(
            function ( string $path, $vm, array $vars ): string {
                $this->rendered = [ 'path' => $path, 'vars' => $vars ];

                return 'rendered_html_' . $path;
            }
        );

        $template_renderer = new Shortcode_Template_Renderer( $renderer, new Club_Presenter(), new Player_Presenter() );

        $this->shortcode = new Email_Shortcode_Adapter(
            $this->fixture_repo,
            $this->presenter,
            $template_renderer,
            $this->createStub( Event_Query_Service::class ),
            $this->createStub( League_Query_Service::class ),
            $this->createStub( Team_Repository_Interface::class ),
            $this->createStub( League_Repository_Interface::class ),
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( Competition_Repository_Interface::class ),
            $this->row_handler(),
            $this->createStub( \Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface::class )
        );
        $container->set( Email_Shortcode_Adapter::class, fn() => $this->shortcode );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_team_details_dto( string $name, string $shortcode, string $captain, string $email, string $contact_no ): Team_Details_DTO {
        $team = $this->createMock( Team::class );
        $team->method( 'get_name' )->willReturn( $name );
        $club = Club_Test_Factory::create( shortcode: $shortcode );
        $dto = new Team_Details_DTO( $team, $club, null );
        $dto->captain      = $captain;
        $dto->contactemail = $email;
        $dto->contactno    = $contact_no;

        return $dto;
    }

    public function test_show_match_notification_renders_template_with_adapted_data(): void {
        $output = $this->shortcode->show_match_notification(
            [
                'match'            => 555,
                'competition_type' => 'league',
            ]
        );

        $this->assertSame( 'rendered_html_email/match-notification', $output );
        $this->assertSame( 'email/match-notification', $this->rendered['path'] );
        $this->assertSame( 'Division 1', $this->rendered['vars']['match']->league->title );
        $this->assertSame( 'Home Team', $this->rendered['vars']['match']->teams['home']->title );
        $this->assertSame( 'Away Team', $this->rendered['vars']['match']->teams['away']->title );
    }

    public function test_show_match_notification_cup_renders_cup_template(): void {
        $output = $this->shortcode->show_match_notification(
            [
                'match'            => 555,
                'competition_type' => 'cup',
            ]
        );

        $this->assertSame( 'rendered_html_email/match-notification-cup', $output );
        $this->assertSame( 'email/match-notification-cup', $this->rendered['path'] );
    }

    public function test_show_result_notification_renders_template_with_admin_url(): void {
        $output = $this->shortcode->show_result_notification(
            [
                'match'            => 555,
                'league'           => '10',
                'match_day'        => '3',
                'round'            => 'Quarter-Final',
                'competition_type' => 'league',
            ]
        );

        $this->assertSame( 'rendered_html_email/result-notification', $output );
        $this->assertSame( 'email/result-notification', $this->rendered['path'] );
        $this->assertStringContainsString( 'view=results', $this->rendered['vars']['action_url'] );
        $this->assertStringContainsString( '&subpage=show-league&league_id=10', $this->rendered['vars']['action_url'] );
        $this->assertStringContainsString( '&match_day=3', $this->rendered['vars']['action_url'] );
        $this->assertStringContainsString( '&final=Quarter-Final&tab=matches', $this->rendered['vars']['action_url'] );
    }

    public function test_show_captain_result_notification(): void {
        $output1 = $this->shortcode->show_captain_result_notification( [ 'match' => 555 ] );
        $this->assertSame( 'rendered_html_email/result-notification', $output1 );
    }

    public function test_show_result_outstanding_notification_league(): void {
        $output = $this->shortcode->show_result_outstanding_notification( [ 'match' => 555 ] );
        $this->assertSame( 'rendered_html_email/match-result-pending', $output );
        $this->assertStringContainsString( '/match/division-1/2026/day1/home-team-vs-away-team', $this->rendered['vars']['action_url'] );
    }

    public function test_show_match_date_change_notification(): void {
        $GLOBALS['wp_stubs_options']['date_format'] = 'd/m/Y';

        $output = $this->shortcode->show_match_date_change_notification(
            [
                'match'         => 555,
                'original_date' => '2026-06-01',
                'new_date'      => '2026-06-08',
                'delay'         => true,
            ]
        );

        $this->assertSame( 'rendered_html_email/match-date-change-notification', $output );
        $this->assertTrue( $this->rendered['vars']['delay'] );
        // Raw shortcode dates are formatted by the presenter (fixture has no start time => site date format).
        $this->assertSame( '08/06/2026', $this->rendered['vars']['new_date'] );
        $this->assertSame( '08/06/2026', $this->rendered['vars']['match_date'] );
        $this->assertSame( '01/06/2026', $this->rendered['vars']['original_date'] );
    }

    public function test_show_match_date_change_notification_timed_fixture(): void {
        $GLOBALS['wp_stubs_options']['date_format'] = 'd/m/Y';

        $output = $this->shortcode->show_match_date_change_notification(
            [
                'match'         => 557,
                'original_date' => '2026-06-01 19:30:00',
                'new_date'      => '2026-06-08 19:30:00',
                'delay'         => false,
            ]
        );

        $this->assertSame( 'rendered_html_email/match-date-change-notification', $output );
        $this->assertFalse( $this->rendered['vars']['delay'] );
        $this->assertSame( '8 June 2026 19:30', $this->rendered['vars']['new_date'] );
        $this->assertSame( '8 June 2026 19:30', $this->rendered['vars']['match_date'] );
        $this->assertSame( '1 June 2026 19:30', $this->rendered['vars']['original_date'] );
    }

    public function test_match_date_change_shortcode_with_raw_mysql_dates_renders_formatted_dates_in_real_template(): void {
        $GLOBALS['wp_stubs_options']['date_format'] = 'd/m/Y';

        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'            => 556,
                'league_id'     => 10,
                'home_team'     => '1',
                'away_team'     => '2',
                'date'          => '2026-10-02 19:30:00',
                'date_original' => '2026-09-25 19:30:00',
                'start_time'    => '19:30',
                'season'        => '2026',
                'host'          => 'home',
                'match_day'     => 1,
            ]
        );
        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $fixture );

        $adapter = new Email_Shortcode_Adapter(
            $fixture_repo,
            $this->presenter,
            new Shortcode_Template_Renderer( new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ), new Club_Presenter(), new Player_Presenter() ),
            $this->createStub( Event_Query_Service::class ),
            $this->createStub( League_Query_Service::class ),
            $this->createStub( Team_Repository_Interface::class ),
            $this->createStub( League_Repository_Interface::class ),
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( Competition_Repository_Interface::class ),
            $this->row_handler(),
            $this->createStub( \Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface::class )
        );

        $warnings = [];
        set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
            static function ( int $errno, string $errstr ) use ( &$warnings ): bool {
                $warnings[] = $errstr;

                return true;
            }
        );
        try {
            // Mirrors the legacy match_date_change_notification() template tag, which passes raw MySQL datetimes.
            $html = $adapter->show_match_date_change_notification(
                [
                    'match'         => 556,
                    'new_date'      => '2026-10-02 19:30:00',
                    'original_date' => '2026-09-25 19:30:00',
                    'delay'         => true,
                ]
            );
        } finally {
            restore_error_handler();
        }

        $this->assertSame( [], $warnings );
        $this->assertStringContainsString( 'The new date is 2 October 2026 19:30.', $html );
        $this->assertStringContainsString( 'This is now after the round end date (25 September 2026 19:30).', $html );
        $this->assertStringNotContainsString( '2026-10-02 19:30:00', $html );
        $this->assertStringContainsString( 'href="https://example.com"', $html );
        $this->assertStringContainsString( 'Test Tennis League', $html );
    }

    public function test_match_date_change_shortcode_without_start_time_uses_site_date_format_in_real_template(): void {
        $GLOBALS['wp_stubs_options']['date_format'] = 'j M Y';

        $adapter = new Email_Shortcode_Adapter(
            $this->fixture_repo,
            $this->presenter,
            new Shortcode_Template_Renderer( new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ), new Club_Presenter(), new Player_Presenter() ),
            $this->createStub( Event_Query_Service::class ),
            $this->createStub( League_Query_Service::class ),
            $this->createStub( Team_Repository_Interface::class ),
            $this->createStub( League_Repository_Interface::class ),
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( Competition_Repository_Interface::class ),
            $this->row_handler(),
            $this->createStub( \Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface::class )
        );

        $html = $adapter->show_match_date_change_notification(
            [
                'match'    => 555,
                'new_date' => '2026-10-02 00:00:00',
            ]
        );

        $this->assertStringContainsString( 'The new date is 2 Oct 2026.', $html );
        $this->assertStringNotContainsString( 'after the round end date', $html );
    }

    public function test_real_php_template_renderer_renders_email_templates_without_errors(): void {
        $php_renderer = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );

        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'            => 555,
                'league_id'     => 10,
                'home_team'     => '1',
                'away_team'     => '2',
                'date'          => '2026-06-08 19:00:00',
                'date_original' => '2026-06-01 19:00:00',
                'season'        => '2026',
                'host'          => 'home',
                'match_day'     => 1,
            ]
        );

        // 1. Result notification
        $vars_result = $this->presenter->present_result_notification(
            $this->row_handler()->handle( $fixture ),
            [
                'league'    => '10',
                'match_day' => '1',
            ]
        );
        $html_result = $php_renderer->render_to_string( 'email/result-notification', (object) $vars_result, $vars_result );
        $this->assertStringContainsString( 'Test Tennis League', $html_result );
        $this->assertStringContainsString( 'Division 1', $html_result );

        // 2. Pending match result
        $vars_pending = $this->presenter->present_result_outstanding_notification( $this->row_handler()->handle( $fixture ), [] );
        $html_pending = $php_renderer->render_to_string( 'email/match-result-pending', (object) $vars_pending, $vars_pending );
        $this->assertStringContainsString( 'Test Tennis League', $html_pending );
        $this->assertStringContainsString( 'Home Team', $html_pending );
        $this->assertStringContainsString( 'Away Team', $html_pending );

        // 3. Match date change notification
        $vars_date = $this->presenter->present_match_date_change_notification(
            $this->row_handler()->handle( $fixture ),
            [
                'original_date' => '2026-06-01',
                'new_date'      => '2026-06-08',
            ]
        );
        $html_date = $php_renderer->render_to_string( 'email/match-date-change-notification', (object) $vars_date, $vars_date );
        $this->assertStringContainsString( 'Test Tennis League', $html_date );

        // 4. Team withdrawn
        $team = (object) [ 'title' => 'Withdrawn Team' ];
        $league = (object) [ 'title' => 'Division 1' ];
        $vars_withdr = $this->presenter->present_team_withdrawn_email(
            $team,
            $league,
            '2026',
            [
                'subject' => 'Team Withdrawal Notice',
            ]
        );
        $html_withdr = $php_renderer->render_to_string( 'email/team-withdrawn', (object) $vars_withdr, $vars_withdr );
        $this->assertStringContainsString( 'Withdrawn Team', $html_withdr );

        // 5. Match team withdrawn
        $vars_match_withdr = $this->presenter->present_withdrawn_team_match(
            [
                'event'   => 'Men Singles',
                'round'   => 'Quarter-Final',
                'subject' => 'Opponent Withdrawn',
            ]
        );
        $html_match_withdr = $php_renderer->render_to_string( 'email/match-team-withdrawn', (object) $vars_match_withdr, $vars_match_withdr );
        $this->assertStringContainsString( 'Men Singles', $html_match_withdr );

        // 6. Event constitution
        $event = (object) [ 'name' => 'Annual Tournament' ];
        $vars_const = $this->presenter->present_event_constitution( $event );
        $html_const = $php_renderer->render_to_string( 'event/constitution', (object) $vars_const, $vars_const );
        $this->assertStringContainsString( 'Annual Tournament', $html_const );
    }

    private \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler $row_handler_instance;

    private function row_handler(): \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler {
        return $this->row_handler_instance;
    }
}
