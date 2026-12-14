<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\League\DTOs\League_View_State;
use Racketmanager\Application\League\Queries\Get_League_Archive_Handler;
use Racketmanager\Application\League\Queries\Get_League_Archive_Query;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\League_Shortcode_Adapter;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\League_Archive_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Tests\Helpers\Creates_Event_Query_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

class League_Archive_Template_Test extends TestCase {
    use \Racketmanager\Tests\Helpers\Creates_Event_Row_Collaborators;
    use Creates_Event_Query_Service;
    use Manages_Wordpress_Globals;

    private Shortcode_Template_Renderer $template_renderer;
    private Shortcode_View_Presenter $view_presenter;

    private function league_query_service(): League_Query_Service {
        $service = $this->createStub( League_Query_Service::class );
        $service->method( 'set_tab' )->willReturn( new League_View_State() );

        return $service;
    }

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $templates_dir           = ( defined( 'RACKETMANAGER_PATH' ) ? RACKETMANAGER_PATH : dirname( __DIR__, 3 ) . '/' ) . 'templates/';
        $view_renderer           = new Php_View_Renderer( $templates_dir );
        $this->template_renderer = new Shortcode_Template_Renderer(
            $view_renderer,
            new Club_Presenter(),
            new Player_Presenter()
        );
        $this->view_presenter    = new Shortcode_View_Presenter( $this->template_renderer );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function render_and_capture_warnings( callable $render_callback, array &$warnings ): string {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Intentional: the test asserts that rendering emits no PHP warnings.
        set_error_handler(
            function ( $errno, $errstr, $errfile, $errline ) use ( &$warnings ) {
                $warnings[] = "$errstr on $errfile:$errline";
                return true;
            }
        );

        try {
            return (string) $render_callback();
        } finally {
            restore_error_handler();
        }
    }

    private function create_option_gateway(): Option_Gateway_Interface {
        $option_gateway = $this->createStub( Option_Gateway_Interface::class );
        $option_gateway->method( 'get_option' )->willReturnCallback(
            function ( string $option, mixed $fallback = false ) {
                return 'date_format' === $option ? 'j M Y' : $fallback;
            }
        );

        return $option_gateway;
    }

    /**
     * Light League double: real setters, no persistence constructor.
     */
    private function create_league( Event $event, array $props ): League {
        $league = new League();
        $league->set_id( $props['id'] ?? 100 );
        $league->set_name( $props['title'] ?? 'Division 1' );
        $league->set_event_id( $props['event_id'] ?? $event->id );
        $league->set_season_name( $props['season'] ?? '2026' );
        $current_season = $props['current_season'] ?? [
            'name'           => '2026',
            'home_away'      => 'true',
            'num_match_days' => 14,
            'match_dates'    => [],
        ];
        $league->set_current_season( $current_season );
        $league->set_event( $event );

        return $league;
    }

    private function create_event( Competition $competition, array $props = [] ): Event {
        $seasons = $props['seasons'] ?? [ [ 'name' => '2025' ], [ 'name' => '2026' ] ];

        return new class( $competition, $seasons, $props ) extends Event {
            public function __construct(
                Competition $competition,
                private readonly array $event_seasons,
                array $props
            ) {
                $this->set_id( $props['id'] ?? 20 );
                $this->set_name( $props['name'] ?? 'Men\'s Doubles' );
                $this->set_is_box( $props['is_box'] ?? false );
                $this->set_competition( $competition );
                $this->set_leagues( $props['leagues'] ?? [] );
            }

            public function get_seasons(): array {
                return $this->event_seasons;
            }
        };
    }

    private function create_league_adapter( ...$args ): League_Shortcode_Adapter {
        $option_gateway = new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway();
        return new League_Shortcode_Adapter(
            current_user: $this->create_current_user(),
            fixture_row_handler: $this->default_row_handler(),
            archive_presenter: $args['archive_presenter'] ?? new League_Archive_Presenter( $option_gateway ),
            tournament_presenter: $args['tournament_presenter'] ?? new \Racketmanager\Presentation\Presenters\Tournament_Presenter( 'd/m/Y' ),
            team_details_presenter: $args['team_details_presenter'] ?? new \Racketmanager\Presentation\Presenters\Team_Details_Presenter( $option_gateway, new \Racketmanager\Services\Settings_Service() ),
            player_presenter: $args['player_presenter'] ?? new \Racketmanager\Presentation\Presenters\Player_Presenter(),
            fixture_presenter: $args['fixture_presenter'] ?? new \Racketmanager\Presentation\Presenters\Fixture_Presenter(
                new \Racketmanager\Services\Fixture\Fixture_Link_Service(),
                $option_gateway,
                new Php_View_Renderer( ( defined( 'RACKETMANAGER_PATH' ) ? RACKETMANAGER_PATH : dirname( __DIR__, 3 ) . '/' ) . 'templates/' )
            ),
            request: $args['request'] ?? new Wp_Http_Request(),
            template_renderer: $args['template_renderer'] ?? null
        );
    }

    public function test_archive_template_renders_via_handler_with_zero_warnings_and_expected_markup(): void {
        $presenter = new League_Archive_Presenter( $this->create_option_gateway() );

        $competition = new Competition(
            name: 'Summer League 2026',
            type: Competition_Type::LEAGUE,
            age_group: 'Open',
            id: 10
        );
        $competition->set_is_team_entry( true );
        $competition->set_is_championship( false );
        $competition->set_seasons(
            [
                '2026' => [
                    'name'       => '2026',
                    'date_start' => '2026-09-21',
                    'date_end'   => '2027-03-21',
                ],
            ]
        );

        $event  = $this->create_event( $competition );
        $league = $this->create_league(
            $event,
            [
                'id'       => 100,
                'title'    => 'Division 1',
                'event_id' => 20,
            ]
        );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event );

        $handler = new Get_League_Archive_Handler(
            league_service: $league_service,
            competition_service: $comp_service,
            event_query_service: $this->event_query_service(),
            league_query_service: $this->league_query_service()
        );

        $query = new Get_League_Archive_Query(
            league_name: 'Division 1',
            tab: 'standings',
            post_id: 123
        );

        $vm = ( $this->create_league_adapter( archive_presenter: $presenter ) )->present_archive( $handler->handle( $query ) );

        $this->assertFalse( $vm->is_error() );
        $this->assertSame( 'archive', $vm->template );
        $this->assertSame( 'last5', $vm->vars['view_state']->get_template( 'standings' ) );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->view_presenter->render( $vm ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering archive template must produce zero PHP warnings' );
        $this->assertStringContainsString( 'archive-100', $output );
        $this->assertStringContainsString( 'Division 1', $output );
        $this->assertStringContainsString( 'Men\'s Doubles', $output );
        $this->assertStringContainsString( 'Summer League 2026', $output );
        $this->assertStringContainsString( '21 Sep 2026 to 21 Mar 2027', $output );
        $this->assertStringContainsString( 'calendar-range-fill', $output );
        $this->assertStringContainsString( 'value="2026" selected="selected"', $output );
        $this->assertStringContainsString( 'name="season"', $output );
        $this->assertStringContainsString( 'id="pageContentTab"', $output );
        $this->assertStringContainsString( "season='2026'", $output );
        $this->assertStringContainsString( "template='last5'", $output );
        $this->assertStringContainsString( "league_id='100'", $output );
        $this->assertStringContainsString( '[standings', $output );
    }

    public function test_archive_template_renders_matches_tab_when_specified_in_query_vars(): void {
        $presenter = new League_Archive_Presenter( $this->create_option_gateway() );

        $competition = new Competition(
            name: 'Summer League 2026',
            type: Competition_Type::LEAGUE,
            age_group: 'Open',
            id: 10
        );
        $competition->set_is_team_entry( true );
        $competition->set_is_championship( false );
        $competition->set_seasons(
            [
                '2026' => [
                    'name'       => '2026',
                    'date_start' => '2026-09-21',
                    'date_end'   => '2027-03-21',
                ],
            ]
        );

        $event  = $this->create_event( $competition, [ 'seasons' => [ [ 'name' => '2026' ] ] ] );
        $league = $this->create_league(
            $event,
            [
                'id'       => 100,
                'title'    => 'Division 1',
                'event_id' => 20,
            ]
        );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event );

        $handler = new Get_League_Archive_Handler(
            league_service: $league_service,
            competition_service: $comp_service,
            event_query_service: $this->event_query_service(),
            league_query_service: $this->league_query_service()
        );

        $query = new Get_League_Archive_Query(
            league_name: 'Division 1',
            matches: 'results',
            tab: 'matches',
            post_id: 74
        );

        $vm = ( $this->create_league_adapter( archive_presenter: $presenter ) )->present_archive( $handler->handle( $query ) );

        $this->assertSame( 'results', $vm->vars['view_state']->get_template( 'matches' ) );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->view_presenter->render( $vm ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering matches tab archive template must produce zero PHP warnings' );
        $this->assertStringContainsString( 'id="matches-tab"', $output );
        $this->assertStringContainsString( 'nav-link tabData active', $output );
        $this->assertStringContainsString( '[matches', $output );
        $this->assertStringContainsString( "season='2026'", $output );
        $this->assertStringContainsString( "template='results'", $output );
        $this->assertStringContainsString( "league_id='100'", $output );
        $this->assertStringContainsString( "post_id='74'", $output );
        $this->assertStringContainsString( 'action="https://example.test/page/74"', $output );
    }

    public function test_archive_template_renders_box_league_with_zero_warnings(): void {
        $presenter = new League_Archive_Presenter();

        $competition = new Competition(
            name: 'Singles Box League',
            type: Competition_Type::LEAGUE,
            age_group: 'Open',
            id: 11
        );
        $competition->set_is_team_entry( false );
        $competition->set_is_championship( false );

        $event = $this->create_event(
            $competition,
            [
                'id'      => 21,
                'name'    => 'Men\'s Box',
                'is_box'  => true,
                'seasons' => [ [ 'name' => 'Round 1' ] ],
            ]
        );

        $league = $this->create_league(
            $event,
            [
                'id'             => 105,
                'title'          => 'Box 1',
                'event_id'       => 21,
                'current_season' => [
                    'name'           => 'Round 1',
                    'home_away'      => 'false',
                    'num_match_days' => 5,
                    'match_dates'    => [],
                ],
            ]
        );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event );

        $handler = new Get_League_Archive_Handler(
            league_service: $league_service,
            competition_service: $comp_service,
            event_query_service: $this->event_query_service(),
            league_query_service: $this->league_query_service()
        );

        $query = new Get_League_Archive_Query(
            league_name: 'Box 1',
            tab: 'matches'
        );

        $vm = ( $this->create_league_adapter( archive_presenter: $presenter ) )->present_archive( $handler->handle( $query ) );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->view_presenter->render( $vm ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering box league archive template must produce zero PHP warnings' );
        $this->assertStringContainsString( 'Round - Round 1', $output );
        $this->assertStringContainsString( 'Box 1', $output );
    }

    public function test_archive_template_renders_championship_with_zero_warnings(): void {
        $competition = new Competition(
            name: 'Cup Championship',
            type: Competition_Type::CUP,
            age_group: 'Open',
            id: 12
        );
        $competition->set_is_team_entry( true );
        $competition->set_is_championship( true );

        $event = $this->create_event(
            $competition,
            [
                'id'      => 22,
                'name'    => 'Championship Finals',
                'seasons' => [ [ 'name' => '2026' ] ],
            ]
        );

        $league = $this->create_league(
            $event,
            [
                'id'       => 110,
                'title'    => 'Finals League',
                'event_id' => 22,
                'season'   => '2026',
            ]
        );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event );

        $presenter = new League_Archive_Presenter();
        $handler   = new Get_League_Archive_Handler(
            league_service: $league_service,
            competition_service: $comp_service,
            event_query_service: $this->event_query_service(),
            league_query_service: $this->league_query_service()
        );

        $query = new Get_League_Archive_Query(
            league_name: 'Finals League'
        );

        $vm = ( $this->create_league_adapter( archive_presenter: $presenter ) )->present_archive( $handler->handle( $query ) );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->view_presenter->render( $vm ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering championship archive template must produce zero PHP warnings' );
        $this->assertStringContainsString( 'Finals League', $output );
        $this->assertStringNotContainsString( 'id="pageContentTab"', $output );
    }

    public function test_league_selections_renders_dropdown_options_and_form_action_in_archive(): void {
        $competition = new Competition(
            name: 'Summer League 2026',
            type: Competition_Type::LEAGUE,
            age_group: 'Open',
            id: 10
        );
        $event       = $this->create_event( $competition, [ 'seasons' => [ [ 'name' => '2026' ] ] ] );
        $league_a    = $this->create_league(
            $event,
            [
                'id'       => 101,
                'title'    => 'Division A',
                'event_id' => 20,
            ]
        );
        $league_b    = $this->create_league(
            $event,
            [
                'id'       => 102,
                'title'    => 'Division B',
                'event_id' => 20,
            ]
        );

        $event->set_leagues( [ $league_a, $league_b ] );

        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league_a );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event );

        $event_repo  = $this->event_repository_with_results( [ 'query_leagues' => [ $league_a, $league_b ] ] );
        $league_repo = $this->createStub( League_Repository_Interface::class );
        $league_repo->method( 'find_by_id' )->willReturnCallback(
            fn( int $id ) => 101 === $id ? $league_a : ( 102 === $id ? $league_b : null )
        );

        $presenter = new League_Archive_Presenter();
        $handler   = new Get_League_Archive_Handler(
            league_service: $league_service,
            competition_service: $comp_service,
            event_query_service: $this->event_query_service(
                event_repository: $event_repo,
                league_repository: $league_repo
            ),
            league_query_service: $this->league_query_service()
        );

        $query = new Get_League_Archive_Query(
            league_name: 'Division A',
            post_id: 88
        );

        $vm = ( $this->create_league_adapter( archive_presenter: $presenter ) )->present_archive( $handler->handle( $query ) );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->view_presenter->render( $vm ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering league archive must produce zero PHP warnings' );
        $this->assertStringContainsString( 'id="racketmanager_archive_selections"', $output );

        preg_match( '/<div id="racketmanager_archive_selections".*?<\/div>/s', $output, $matches );
        $selections_html = $matches[0] ?? '';

        $this->assertStringContainsString( 'action="https://example.test/page/88"', $selections_html );
        $this->assertStringContainsString( '<input type="hidden" name="page_id" value="88"', $selections_html );
        $this->assertStringContainsString( '<option value="division-a" selected="selected">', $selections_html );
        $this->assertStringContainsString( 'Division A', $selections_html );
        $this->assertStringContainsString( '<option value="division-b">', $selections_html );
        $this->assertStringContainsString( 'Division B', $selections_html );
    }

    private function default_row_handler(): \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler {
        return new \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler(
            $this->createStub( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class ),
            $this->createStub( \Racketmanager\Application\Club\Ports\Team_Service_Interface::class ),
            $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface::class ),
            $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface::class ),
            new \Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query( $this->createStub( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class ) )
        );
    }
}
