<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use Racketmanager\Tests\Helpers\Creates_Event_Row_Collaborators;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Entry_Query;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Competition_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\League_Shortcode_Adapter;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Application\League\Queries\Get_League_Teams_Handler;
use Racketmanager\Application\League\Queries\Get_League_Teams_Query;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Club\Club_Player;
use Racketmanager\Domain\DTO\Club\Club_Player_DTO;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Season_Collection;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Application\General\Queries\Get_Memberships_Handler;
use Racketmanager\Application\General\Queries\Get_Memberships_Query;
use Racketmanager\Infrastructure\Gateways\Account\Wp_User_Favourites_Gateway;
use Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway;
use Racketmanager\Infrastructure\Security\Security_Service;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Favourite_Presenter;
use Racketmanager\Presentation\Presenters\Fixture_Presenter;
use Racketmanager\Presentation\Presenters\League_Archive_Presenter;
use Racketmanager\Presentation\Presenters\Match_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\Presenters\Team_Details_Presenter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Fixture\Fixture_Link_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Player_Stats_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Tests\Helpers\Club_Test_Factory;
use Racketmanager\Tests\Helpers\Creates_Event_Query_Service;
use Racketmanager\Tests\Helpers\Creates_Team_Match_Row_Presenter;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use stdClass;

class Entry_And_Match_Templates_Test extends TestCase {
    use Creates_Event_Row_Collaborators;
    use Creates_Event_Query_Service;
    use Manages_Wordpress_Globals;
    use Creates_Team_Match_Row_Presenter;

    private Php_View_Renderer $view_renderer;
    private Shortcode_Template_Renderer $template_renderer;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $template_path           = defined( 'RACKETMANAGER_PATH' ) ? RACKETMANAGER_PATH . 'templates/' : dirname( __DIR__, 3 ) . '/templates/';
        $this->view_renderer     = new Php_View_Renderer( $template_path );
        $this->template_renderer = new Shortcode_Template_Renderer(
            $this->view_renderer,
            new Club_Presenter(),
            new Player_Presenter(),
            favourite_presenter: new Favourite_Presenter( new Wp_User_Favourites_Gateway( new Security_Service() ) )
        );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function render_and_capture_warnings( callable $render_callback, array &$warnings ): string {
        set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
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

    private function present_entry( Get_Competition_Entry_Handler $handler, Get_Competition_Entry_Query $query, ?Tournament_Presenter $tournament_presenter = null ): Shortcode_View_Model {
        $result = $handler->handle( $query );
        if ( $result->is_error() ) {
            return Shortcode_View_Model::error( $result->error_message ?? '' );
        }
        $adapter = new Competition_Shortcode_Adapter(
            fixture_row_handler: $this->create_fixture_row_handler(),
            competition_shortcode_presenter: new Competition_Shortcode_Presenter(
                $this->view_renderer,
                new Club_Presenter(),
                new Player_Presenter()
            ),
            tournament_presenter: $tournament_presenter ?? new Tournament_Presenter(),
            player_presenter: new Player_Presenter(),
            request: new Wp_Http_Request()
        );

        return $adapter->present_entry( $result );
    }

    public function test_entry_league_template_renders_with_real_handler_output_and_zero_warnings(): void {
        $club_service         = $this->createStub( Club_Service::class );
        $player_service       = $this->createStub( Player_Service::class );
        $comp_service         = $this->createStub( Competition_Service::class );
        $tournament_service   = $this->createStub( Tournament_Service::class );
        $team_service         = $this->createStub( Team_Service::class );
        $registration_service = $this->createStub( Registration_Service::class );
        $comp_entry_service   = $this->createStub( Competition_Entry_Service::class );
        $finance_service      = $this->createStub( Finance_Service::class );

        $club_entry_selection = new Club_Entry_Selection_Service( $club_service, $player_service );

        $handler = new Get_Competition_Entry_Handler(
            club_entry_selection: $club_entry_selection,
            competition_service: $comp_service,
            tournament_event: $tournament_service,
            tournament_lookup: $tournament_service,
            tournament_overview: $tournament_service,
            tournament_player: $tournament_service,
            player_service: $player_service,
            club_service: $club_service,
            team_service: $team_service,
            registration_service: $registration_service,
            competition_entry_service: $comp_entry_service,
            finance_service: $finance_service,
            event_query_service: $this->event_query_service(),
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $event = new class() extends Event {
            public function __construct() {
                $this->set_id( 101 );
                $this->set_name( 'Men Premier' );
                $this->set_type( 'MD' );
                $this->set_status( '' );
                $this->set_teams( [] );
                $this->set_event_teams( [] );
            }
            public function get_id(): int {
                return 101;
            }
        };

        $competition = Competition_Test_Factory::create(
            id: 12,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: [
                '2025' => [
                    'name' => '2025',
                ],
                '2026' => [
                    'name'         => '2026',
                    'date_closing' => '2026-05-01',
                ],
            ],
            current_season: [
                'name'         => '2026',
                'date_closing' => '2026-05-01',
            ],
        );
        $competition->set_is_open( true );

        $club = new class() extends Club {
            public function __construct() {
                $this->set_id( 5 );
                $this->set_name( 'Leigh Tennis Club' );
                $this->set_shortcode( 'Leigh TC' );
                $this->set_entry( [] );
            }
            public function get_id(): int {
                return 5;
            }
        };

        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $comp_service->method( 'get_events_for_competition' )->willReturn( [ $event ] );
        $comp_service->method( 'get_entry_events' )->willReturn( [ $event ] );
        $club_service->method( 'get_club_by_shortcode' )->willReturn( $club );
        $club_service->method( 'get_clubs' )->willReturn( 1 );

        $query = new Get_Competition_Entry_Query(
            competition_name: 'Summer League',
            season: '2025',
            club_name: 'Leigh TC',
            user_id: 1,
            is_admin: true,
            entry_level: 'captain'
        );

        $vm = $this->present_entry( $handler, $query );
        $this->assertFalse( $vm->is_error() );
        $this->assertSame( 'entry-league', $vm->template );
        $this->assertSame( 'Monday', $vm->vars['match_days']['0'] );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( $vm->template, $vm->vars, $vm->template_type ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering entry-league template must produce zero PHP warnings' );
        $this->assertStringContainsString( 'Summer League', $output );
        $this->assertStringNotContainsString( 'Entry deadline', $output, 'The 2025 entry form must not inherit the current 2026 deadline' );
        $this->assertStringNotContainsString( '01/05/2026', $output );
        $this->assertMatchesRegularExpression( '/<option[^>]*value="0"[^>]*>Monday<\/option>/', $output );
        $this->assertStringContainsString( 'Men Premier', $output );

        $current_season_query = new Get_Competition_Entry_Query(
            competition_name: 'Summer League',
            season: '2026',
            club_name: 'Leigh TC',
            user_id: 1,
            is_admin: true,
            entry_level: 'captain'
        );
        $current_season_vm = $this->present_entry( $handler, $current_season_query );
        $current_warnings  = [];
        $current_output    = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( $current_season_vm->template, $current_season_vm->vars, $current_season_vm->template_type ),
            $current_warnings
        );

        $this->assertSame( [], $current_warnings, 'Rendering the 2026 league entry template must produce zero PHP warnings' );
        $this->assertStringContainsString( 'Entry deadline', $current_output );
        $this->assertStringContainsString( '01/05/2026', $current_output );
    }

    public function test_entry_cup_template_renders_with_real_handler_output_and_zero_warnings(): void {
        $club_service         = $this->createStub( Club_Service::class );
        $player_service       = $this->createStub( Player_Service::class );
        $comp_service         = $this->createStub( Competition_Service::class );
        $tournament_service   = $this->createStub( Tournament_Service::class );
        $team_service         = $this->createStub( Team_Service::class );
        $registration_service = $this->createStub( Registration_Service::class );
        $comp_entry_service   = $this->createStub( Competition_Entry_Service::class );
        $finance_service      = $this->createStub( Finance_Service::class );

        $club_entry_selection = new Club_Entry_Selection_Service( $club_service, $player_service );

        $handler = new Get_Competition_Entry_Handler(
            club_entry_selection: $club_entry_selection,
            competition_service: $comp_service,
            tournament_event: $tournament_service,
            tournament_lookup: $tournament_service,
            tournament_overview: $tournament_service,
            tournament_player: $tournament_service,
            player_service: $player_service,
            club_service: $club_service,
            team_service: $team_service,
            registration_service: $registration_service,
            competition_entry_service: $comp_entry_service,
            finance_service: $finance_service,
            event_query_service: $this->event_query_service(),
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $event = new class() extends Event {
            public function __construct() {
                $this->set_id( 201 );
                $this->set_name( 'Men Cup Event' );
                $this->set_type( 'MD' );
                $this->set_status( '' );
                $this->set_teams( [] );
            }
            public function get_id(): int {
                return 201;
            }
        };

        $competition = Competition_Test_Factory::create(
            id: 14,
            name: 'Championship Cup',
            type: Competition_Type::CUP,
            seasons: [
                '2026' => [
                    'name'         => '2026',
                    'date_closing' => '2026-06-01',
                ],
            ],
            current_season: [
                'name'         => '2026',
                'date_closing' => '2026-06-01',
            ],
        );
        $competition->set_is_open( true );

        $club = new class() extends Club {
            public function __construct() {
                $this->set_id( 5 );
                $this->set_name( 'Leigh Tennis Club' );
                $this->set_shortcode( 'Leigh TC' );
                $this->set_entry( [] );
            }
            public function get_id(): int {
                return 5;
            }
        };

        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $comp_service->method( 'get_events_for_competition' )->willReturn( [ $event ] );
        $comp_service->method( 'get_entry_events' )->willReturn( [ $event ] );
        $club_service->method( 'get_club_by_shortcode' )->willReturn( $club );
        $club_service->method( 'get_clubs' )->willReturn( 1 );
        $team_service->method( 'get_teams_for_club' )->willReturn( [] );

        $query = new Get_Competition_Entry_Query(
            competition_name: 'Championship Cup',
            season: '2026',
            club_name: 'Leigh TC',
            user_id: 1,
            is_admin: true,
            entry_level: 'captain'
        );

        $vm = $this->present_entry( $handler, $query );
        $this->assertFalse( $vm->is_error() );
        $this->assertSame( 'entry-cup', $vm->template );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( $vm->template, $vm->vars, $vm->template_type ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering entry-cup template must produce zero PHP warnings' );
        $this->assertStringContainsString( 'Championship Cup', $output );
        $this->assertStringContainsString( 'Entry deadline', $output );
        $this->assertStringContainsString( '01/06/2026', $output );
        $this->assertStringContainsString( 'Men Cup Event', $output );

        $competition->set_seasons( [ '2026' => [ 'name' => '2026' ] ] );
        $competition->apply_current_season( [ 'name' => '2026' ], new \DateTimeImmutable( '2026-06-01' ) );
        $missing_date_vm             = $this->present_entry( $handler, $query );
        $missing_date_warnings       = [];
        $missing_date_output         = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( $missing_date_vm->template, $missing_date_vm->vars, $missing_date_vm->template_type ),
            $missing_date_warnings
        );

        $this->assertSame( [], $missing_date_warnings, 'Rendering cup entry without a closing date must produce zero PHP warnings' );
        $this->assertStringNotContainsString( 'Entry deadline', $missing_date_output );
    }

    public function test_entry_tournament_template_renders_with_real_handler_output_and_zero_warnings(): void {
        $GLOBALS['wp_stubs_current_user_id']  = 42;
        $GLOBALS['wp_stubs_current_user_can'] = false;
        $GLOBALS['wp_stubs_clubs'][1]         = (object) [ 'id' => 1, 'name' => 'Leigh Tennis Club' ];

        $club_service         = $this->createStub( Club_Service::class );
        $player_service       = $this->createStub( Player_Service::class );
        $comp_service         = $this->createStub( Competition_Service::class );
        $tournament_service   = $this->createStub( Tournament_Service::class );
        $team_service         = $this->createStub( Team_Service::class );
        $registration_service = $this->createStub( Registration_Service::class );
        $comp_entry_service   = $this->createStub( Competition_Entry_Service::class );
        $finance_service      = $this->createStub( Finance_Service::class );

        $club_entry_selection = new Club_Entry_Selection_Service( $club_service, $player_service );

        $handler = new Get_Competition_Entry_Handler(
            club_entry_selection: $club_entry_selection,
            competition_service: $comp_service,
            tournament_event: $tournament_service,
            tournament_lookup: $tournament_service,
            tournament_overview: $tournament_service,
            tournament_player: $tournament_service,
            player_service: $player_service,
            club_service: $club_service,
            team_service: $team_service,
            registration_service: $registration_service,
            competition_entry_service: $comp_entry_service,
            finance_service: $finance_service,
            event_query_service: $this->event_query_service(),
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $today        = new \DateTimeImmutable( 'today', new \DateTimeZone( 'UTC' ) );
        $date_open    = $today->modify( '-5 days' )->format( 'Y-m-d' );
        $date_closing = $today->modify( '+10 days' )->format( 'Y-m-d' );
        $date_start   = $today->modify( '+30 days' )->format( 'Y-m-d' );
        $date_end     = $today->modify( '+37 days' )->format( 'Y-m-d' );

        $competition = Competition_Test_Factory::create(
            id: 8,
            name: 'Summer Open',
            type: Competition_Type::TOURNAMENT,
            seasons: [
                '2026' => [
                    'name'         => '2026',
                    'date_closing' => $date_closing,
                ],
            ],
            current_season: [
                'name'         => '2026',
                'date_closing' => $date_closing,
            ],
        );
        $competition->set_is_open( true );

        $events = [
            new class() extends Event {
                public ?string $gender = 'M';
                public ?bool $is_singles = true;
                public function __construct() {
                    $this->set_id( 301 );
                    $this->set_name( "Men's Singles" );
                    $this->set_type( 'MS' );
                    $this->set_competition_id( 8 );
                    $this->set_seasons( [ '2026' => [ 'name' => '2026' ] ] );
                }
                public function get_id(): int {
                    return 301;
                }
            },
        ];

        $tournament = Tournament::from_object(
            (object) [
                'id'             => 1,
                'competition_id' => 8,
                'name'           => 'Summer Open',
                'season'         => '2026',
                'date_open'    => $date_open,
                'date_start'   => $date_start,
                'date_end'     => $date_end,
                'date_closing' => $date_closing,
                'fees'         => (object) [
                    'competition' => 5,
                    'event'       => 10,
                ],
            ]
        );

        $player = Player_Test_Factory::create_sparse(
            [
                'id'            => 42,
                'firstname'     => 'Roger',
                'surname'       => 'Federer',
                'display_name'  => 'Roger Federer',
                'gender'        => 'M',
                'year_of_birth' => 1986,
                'age'           => 40,
                'contactno'     => '07123456789',
                'user_email'    => 'roger@example.com',
                'btm'           => '12345678',
            ]
        );

        $tournament_service->method( 'get_tournament_by_name' )->willReturn( $tournament );
        $tournament_service->method( 'get_fees' )->willReturn(
            (object) [
                'competition' => 5,
                'event'       => 10,
            ]
        );
        $tournament_service->method( 'get_events_for_tournament' )->willReturn( $events );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $player_service->method( 'get_player' )->willReturn( $player );

        $club_dto = new Club_Player_DTO(
            $player,
            Club_Test_Factory::create( id: 1, name: 'Leigh Tennis Club', shortcode: 'LTC' ),
            new Club_Player()
        );
        $registration_service->method( 'get_clubs_for_player' )->willReturn( [ $club_dto ] );
        $comp_entry_service->method( 'get_tournament_entry_by_tournament_and_player' )->willReturn(
            Tournament_Entry::from_object(
                (object) [
                    'id'            => 10,
                    'tournament_id' => 1,
                    'player_id'     => 42,
                    'status'        => 1,
                    'fee'           => 15,
                    'club_id'       => 1,
                ]
            )
        );

        $query = new Get_Competition_Entry_Query(
            tournament_name: 'Summer Open',
            user_id: 42
        );

        $vm = $this->present_entry( $handler, $query, new Tournament_Presenter( 'd/m/Y' ) );
        $this->assertFalse( $vm->is_error() );
        $this->assertSame( 'entry-tournament', $vm->template );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( $vm->template, $vm->vars, $vm->template_type ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering entry-tournament must produce zero PHP warnings' );
        $this->assertStringContainsString( 'Summer Open', $output );
        $this->assertStringContainsString( 'Leigh Tennis Club', $output );
        $this->assertStringContainsString( 'Entry deadline', $output );
        $this->assertStringContainsString( $today->modify( '+10 days' )->format( 'd/m/Y' ), $output );
        $this->assertStringContainsString( "Men's Singles", $output );

        $tournament->set_closing_date( null );
        $missing_date_vm          = $this->present_entry( $handler, $query, new Tournament_Presenter( 'd/m/Y' ) );
        $missing_date_warnings   = [];
        $missing_date_output     = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( $missing_date_vm->template, $missing_date_vm->vars, $missing_date_vm->template_type ),
            $missing_date_warnings
        );

        $this->assertSame( [], $missing_date_warnings, 'Rendering tournament entry without a closing date must produce zero PHP warnings' );
        $this->assertStringNotContainsString( 'Entry deadline', $missing_date_output, 'A missing tournament closing date must not display the presenter fallback N/A' );
    }

    public function test_two_row_differing_favourite_buttons_do_not_leak_state(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        $GLOBALS['wp_stubs_get_current_user_id'] = 41;
        $GLOBALS['wp_stubs_user_meta'][41] = [
            'favourite-team' => [ '102' ],
            'favourite-competition' => [ '202' ],
        ];

        $league_service = $this->createStub( League_Service::class );
        $team_service   = $this->createStub( Team_Service::class );
        $stats_service  = $this->createStub( Player_Stats_Service::class );

        $team1 = (object) [ 'id' => 101, 'title' => 'Westcliff 1' ];
        $team2 = (object) [ 'id' => 102, 'title' => 'Leigh TC 2' ];
        $league_query = $this->createStub( League_Query_Service::class );
        $league_query->method( 'get_league_teams' )->willReturn( [ $team1, $team2 ] );
        $league_query->method( 'set_num_teams' )->willReturn( new \Racketmanager\Application\League\DTOs\League_View_State() );
        $league_query->method( 'get_team_dtls' )->willReturn(
            (object) [
                'captain'              => 'John Smith',
                'captain_contactno'    => '01234567890',
                'captain_contactemail' => 'john@test.local',
                'match_day'            => 'Wednesday',
                'match_time'           => '19:00:00',
            ]
        );

        $handler = new Get_League_Teams_Handler(
            $league_service,
            $team_service,
            $stats_service,
            $league_query,
            $league_query,
            $league_query,
            new \Racketmanager\Infrastructure\Wordpress\Wp_Current_User()
        );
        $adapter = new League_Shortcode_Adapter(
            current_user: $this->create_current_user(),
            fixture_row_handler: $this->default_row_handler(),
            archive_presenter: new League_Archive_Presenter( new Wp_Option_Gateway() ),
            tournament_presenter: new Tournament_Presenter( 'd/m/Y' ),
            team_details_presenter: new Team_Details_Presenter( new Wp_Option_Gateway(), new Settings_Service() ),
            player_presenter: new Player_Presenter(),
            fixture_presenter: new Fixture_Presenter( new Fixture_Link_Service(), new Wp_Option_Gateway(), new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ) ),
            request: new Wp_Http_Request(),
            template_renderer: $this->template_renderer
        );

        $league = new class() extends League {
            public function __construct() {
                $this->set_id( 10 );
                $this->set_name( 'Premier Division' );
                $this->set_current_season( [ 'name' => '2026' ] );
                $event = new class() extends Event {
                    public function __construct() {
                        $this->set_id( 20 );
                        $this->set_name( 'Men Premier' );
                        $comp = Competition_Test_Factory::create(
                            type: Competition_Type::LEAGUE,
                        );
                        $comp->set_is_team_entry( true );
                        $comp->set_is_player_entry( false );
                        $this->set_competition( $comp );
                    }
                };
                $this->set_event( $event );
            }
            public function set_template( string $type, string $template ): void {}
            public function set_group( string $group = '', bool $force_overwrite = false ): void {}
        };

        $league_service->method( 'get_league' )->willReturn( $league );

        $vm = $adapter->present_teams( $handler->handle( new Get_League_Teams_Query( league_id: 10 ) ) );
        $this->assertFalse( $vm->is_error() );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( $vm->template, $vm->vars, $vm->template_type ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering two-row teams list must produce zero PHP warnings' );

        // Row 1 (id 101) must NOT be marked as favourite
        $this->assertStringContainsString( 'title="Add favourite" id="fav-101" data-js="add-favourite" data-type="team" data-favourite="101" data-status=""', $output );
        $this->assertDoesNotMatchRegularExpression(
            '/class="[^"]*btn-favourite[^"]*is-favourite[^"]*"[^>]*id="fav-101"/',
            $output,
            'Row 1 must not have is-favourite class'
        );

        // Row 2 (id 102) MUST be marked as favourite
        $this->assertStringContainsString( 'title="Remove favourite" id="fav-102" data-js="add-favourite" data-type="team" data-favourite="102" data-status="1"', $output );
        $this->assertMatchesRegularExpression(
            '/class="[^"]*btn-favourite[^"]*is-favourite[^"]*"[^>]*id="fav-102"/',
            $output,
            'Row 2 must have is-favourite class'
        );

        // Also test favourite icon template in loop (competition/events)
        $events_vars = [
            'competition' => Competition_Test_Factory::create(
                type: Competition_Type::LEAGUE,
                current_season: [ 'name' => '2026' ],
            ),
            'events'      => [
                (object) [
                    'event_id'    => 201,
                    'event_name'  => 'Men Div 1',
                    'num_leagues' => 1,
                    'num_teams'   => 8,
                    'num_players' => null,
                ],
                (object) [
                    'event_id'    => 202,
                    'event_name'  => 'Ladies Div 1',
                    'num_leagues' => 1,
                    'num_teams'   => 8,
                    'num_players' => null,
                ],
            ],
        ];

        $output_events = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( 'events', $events_vars, 'competition' ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering competition event favourite icons must produce zero PHP warnings' );
        $this->assertMatchesRegularExpression(
            '/id="fav-201"[^>]*title="Add favourite"[^>]*data-favourite="201"/',
            $output_events,
            'Event 201 icon must have "Add favourite" title'
        );
        $this->assertMatchesRegularExpression(
            '/id="fav-202"[^>]*title="Remove favourite"[^>]*data-favourite="202"/',
            $output_events,
            'Event 202 icon must have "Remove favourite" title'
        );
    }

    public function test_email_competition_entry_open_renders_with_correct_punctuation_and_dates(): void {
        $option_gateway = new class() implements \Racketmanager\Application\Ports\Option_Gateway_Interface {
            public function get_option( string $option, mixed $default = false ): mixed { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound
                return 'date_format' === $option ? 'd/m/Y' : $default;
            }
            public function update_option( string $option, mixed $value, mixed $autoload = null ): bool {
                return true;
            }
            public function delete_option( string $option ): bool {
                return true;
            }
        };

        $formatter   = new \Racketmanager\Presentation\Formatters\Email_Date_Formatter( $option_gateway );
        $season_dtls = (object) [
            'date_start'   => '2026-05-01',
            'date_end'     => '2026-08-31',
            'date_closing' => '2026-04-15',
        ];

        $vars = [
            'email_subject'        => 'Competition Entry Open',
            'competition'          => 'summer league',
            'season_dtls'          => $season_dtls,
            'date_closing_display' => $formatter->date( $season_dtls->date_closing ),
            'date_start_display'   => $formatter->date( $season_dtls->date_start ),
            'date_end_display'     => $formatter->date( $season_dtls->date_end ),
            'addressee'            => 'Jane Doe',
            'salutation'           => RACKETMANAGER_PATH . 'templates/email/components/salutation.php',
            'paragraph'            => RACKETMANAGER_PATH . 'templates/email/components/paragraph.php',
            'contact'              => RACKETMANAGER_PATH . 'templates/email/components/contact.php',
            'closing'              => RACKETMANAGER_PATH . 'templates/email/components/closing.php',
            'action_link'          => RACKETMANAGER_PATH . 'templates/email/components/action-link.php',
            'from_email'           => 'secretary@example.local',
            'action_url'           => 'https://example.local/entry',
            'site_url'             => 'https://example.local',
            'organisation'         => 'Tennis Association',
            'days_remaining'       => null,
            'is_championship'      => false,
        ];

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( 'competition-entry-open', $vars, 'email' ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering competition-entry-open email must produce zero PHP warnings' );
        $this->assertStringContainsString( 'The entry form for the Summer league is now available. The closing date for entries is 15/04/2026.', $output );
        $this->assertStringContainsString( 'The competition will run from 01/05/2026 until 31/08/2026.', $output );
        $this->assertStringNotContainsString( '..', $output, 'Email body must not contain double periods' );
    }

    public function test_player_clubs_template_renders_with_presenter_formatted_dates_and_zero_warnings(): void {
        $option_gateway = new class() implements \Racketmanager\Application\Ports\Option_Gateway_Interface {
            public function get_option( string $option, mixed $default = false ): mixed { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound
                return 'd/m/Y';
            }
            public function update_option( string $option, mixed $value, mixed $autoload = null ): bool {
                return true;
            }
            public function delete_option( string $option ): bool {
                return true;
            }
        };

        $player_presenter = new Player_Presenter( option_gateway: $option_gateway );

        $active_club = (object) [
            'club_name'         => 'Westcliff Hardcourt',
            'club_display_name' => 'Westcliff Hardcourt Club',
            'role_name'         => 'Member',
            'approval_date'     => '2026-01-10',
            'contactno'         => '0123456789',
            'email'             => 'player@test.com',
            'is_current'        => true,
            'is_pending'        => false,
            'is_expired'        => false,
        ];

        $archived_club = (object) [
            'club_name'         => 'Leigh Tennis Club',
            'club_display_name' => 'Leigh Tennis Club',
            'role_name'         => 'Member',
            'approval_date'     => '2025-02-01',
            'removal_date'      => '2026-05-20',
            'contactno'         => '0123456789',
            'email'             => 'player@test.com',
            'is_current'        => false,
            'is_pending'        => false,
            'is_expired'        => true,
        ];

        $presented_active   = $player_presenter->present_club_membership( $active_club );
        $presented_archived = $player_presenter->present_club_membership( $archived_club );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render(
                'player-clubs',
                [
                    'clubs'         => [ $presented_active ],
                    'clubs_archive' => [ $presented_archived ],
                ],
                'account'
            ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering player-clubs must produce zero PHP warnings' );
        $this->assertStringContainsString( 'Westcliff Hardcourt', $output );
        $this->assertStringContainsString( 'Added: 10/01/2026', $output );
        $this->assertStringContainsString( 'Previous memberships', $output );
        $this->assertStringContainsString( 'Leigh Tennis Club', $output );
        $this->assertStringContainsString( 'Removed: 20/05/2026', $output );
        $this->assertStringContainsString( 'Added: 01/02/2025', $output );
    }

    public function test_player_clubs_template_renders_with_missing_dates_and_zero_warnings(): void {
        $option_gateway = new class() implements \Racketmanager\Application\Ports\Option_Gateway_Interface {
            public function get_option( string $option, mixed $default = false ): mixed { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound
                return 'd/m/Y';
            }
            public function update_option( string $option, mixed $value, mixed $autoload = null ): bool {
                return true;
            }
            public function delete_option( string $option ): bool {
                return true;
            }
        };

        $player_presenter = new Player_Presenter( option_gateway: $option_gateway );

        $club = (object) [
            'club_name'         => 'Hadleigh TC',
            'club_display_name' => 'Hadleigh Tennis Club',
            'approval_date'     => null,
            'removal_date'      => null,
        ];

        $presented_club = $player_presenter->present_club_membership( $club );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( 'player-clubs', [ 'clubs' => [ $presented_club ] ], 'account' ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering player-clubs with missing dates must produce zero PHP warnings' );
        $this->assertStringContainsString( 'Hadleigh TC', $output );
        $this->assertStringNotContainsString( 'Added:', $output );
        $this->assertStringNotContainsString( 'Removed:', $output );
    }

    public function test_get_memberships_handler_full_flow_renders_player_clubs_template(): void {
        $player = $this->createStub( Player::class );
        $player->method( 'get_id' )->willReturn( 42 );

        $player_service = $this->createStub( Player_Service::class );
        $player_service->method( 'get_player' )->willReturn( $player );

        $option_gateway = new class() implements \Racketmanager\Application\Ports\Option_Gateway_Interface {
            public function get_option( string $option, mixed $default = false ): mixed { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound
                return 'd/m/Y';
            }
            public function update_option( string $option, mixed $value, mixed $autoload = null ): bool {
                return true;
            }
            public function delete_option( string $option ): bool {
                return true;
            }
        };

        $player_presenter = new Player_Presenter( option_gateway: $option_gateway );

        $reg_service = $this->createStub( Registration_Service::class );
        $reg_service->method( 'get_clubs_for_player' )->willReturnCallback(
            function ( $id, $status = 'active' ) {
                if ( 'removed' === $status ) {
                      return [
                          (object) [
                              'club_name'         => 'Old Club',
                              'club_display_name' => 'Old Club Display',
                              'approval_date'     => '2024-03-01',
                              'removal_date'      => '2025-04-15',
                          ],
                      ];
                }
                return [
                    (object) [
                        'club_name'         => 'Current Club',
                        'club_display_name' => 'Current Club Display',
                        'approval_date'     => '2026-02-14',
                        'removal_date'      => null,
                    ],
                ];
            }
        );

        $handler = new Get_Memberships_Handler( $player_service, $reg_service );
        $result  = $handler->handle( new Get_Memberships_Query( is_logged_in: true, user_id: 42 ) );

        $this->assertFalse( $result->is_error() );

        $template_args['clubs']         = array_map( fn( $c ) => $player_presenter->present_club_membership( $c ), $result->clubs );
        $template_args['clubs_archive'] = array_map( fn( $c ) => $player_presenter->present_club_membership( $c ), $result->clubs_archive );
        $filename                       = ! empty( $result->template ) ? 'player-clubs-' . $result->template : 'player-clubs';

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( $filename, $template_args, 'account' ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering full handler memberships flow must produce zero PHP warnings' );
        $this->assertStringContainsString( 'Current Club', $output );
        $this->assertStringContainsString( 'Added: 14/02/2026', $output );
        $this->assertStringContainsString( 'Previous memberships', $output );
        $this->assertStringContainsString( 'Old Club', $output );
        $this->assertStringContainsString( 'Removed: 15/04/2025', $output );
        $this->assertStringContainsString( 'href="/clubs/current-club/"', $output );
        $this->assertStringContainsString( 'href="/clubs/old-club/"', $output );
    }

    public function test_player_clubs_template_renders_with_real_club_player_dto_datetimes(): void {
        $option_gateway = new class() implements \Racketmanager\Application\Ports\Option_Gateway_Interface {
            public function get_option( string $option, mixed $default = false ): mixed { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound
                return 'd/m/Y';
            }
            public function update_option( string $option, mixed $value, mixed $autoload = null ): bool {
                return true;
            }
            public function delete_option( string $option ): bool {
                return true;
            }
        };

        $player_presenter = new Player_Presenter( option_gateway: $option_gateway );

        $player = Player_Test_Factory::create( id: 42, display_name: 'Roger Federer' );

        $club_active = Club_Test_Factory::create(
            id: 10,
            name: 'Westcliff Hardcourt Tennis Club',
            shortcode: 'Westcliff Hardcourt',
        );

        $reg_active = Club_Player::from_object(
            (object) [
                'id'             => 101,
                'player_id'      => 42,
                'club_id'        => 10,
                'requested_date' => '2026-01-05 08:30:00',
                'created_date'   => '2026-01-10 14:15:00',
                'removed_date'   => null,
            ]
        );

        $dto_active = new Club_Player_DTO( $player, $club_active, $reg_active );

        $club_archive = Club_Test_Factory::create(
            id: 20,
            name: 'Leigh Tennis Club',
            shortcode: 'Leigh TC',
        );

        $reg_archive = Club_Player::from_object(
            (object) [
                'id'             => 102,
                'player_id'      => 42,
                'club_id'        => 20,
                'requested_date' => '2024-05-01 10:00:00',
                'created_date'   => '2024-05-15 11:20:00',
                'removed_date'   => '2025-11-30 17:45:00',
            ]
        );

        $dto_archive = new Club_Player_DTO( $player, $club_archive, $reg_archive );

        $presented_active  = $player_presenter->present_club_membership( $dto_active );
        $presented_archive = $player_presenter->present_club_membership( $dto_archive );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render(
                'player-clubs',
                [
                    'clubs'         => [ $presented_active ],
                    'clubs_archive' => [ $presented_archive ],
                ],
                'account'
            ),
            $warnings
        );

        $this->assertSame( [], $warnings, 'Rendering player-clubs with Club_Player_DTO must produce zero PHP warnings' );
        $this->assertStringContainsString( 'Westcliff Hardcourt', $output );
        $this->assertStringContainsString( 'Added: 10/01/2026', $output );
        $this->assertStringContainsString( 'Previous memberships', $output );
        $this->assertStringContainsString( 'Leigh TC', $output );
        $this->assertStringContainsString( 'Added: 15/05/2024', $output );
        $this->assertStringContainsString( 'Removed: 30/11/2025', $output );
        $this->assertStringContainsString( 'href="/clubs/westcliff-hardcourt/"', $output );
        $this->assertStringContainsString( 'href="/clubs/leigh-tc/"', $output );
    }

    public static function entry_phase_messaging_matrix_provider(): array {
        return [
            // League cases
            'league_pending_unentered' => [
                'template'       => 'entry-league',
                'phase_flag'     => 'is_pending',
                'entered'        => false,
                'expected_alert' => 'warning',
                'expected_text'  => 'League not currently open for entries',
                'forbidden_text' => 'League entries are now closed.',
            ],
            'league_pending_entered' => [
                'template'       => 'entry-league',
                'phase_flag'     => 'is_pending',
                'entered'        => true,
                'expected_alert' => 'warning',
                'expected_text'  => 'League not currently open for entries',
                'forbidden_text' => 'League entries are now closed.',
            ],
            'league_open_unentered' => [
                'template'       => 'entry-league',
                'phase_flag'     => 'is_open',
                'entered'        => false,
                'expected_alert' => null,
                'expected_text'  => null,
                'forbidden_text' => 'alert_rm mt-3 alert--',
            ],
            'league_open_entered' => [
                'template'       => 'entry-league',
                'phase_flag'     => 'is_open',
                'entered'        => true,
                'expected_alert' => null,
                'expected_text'  => null,
                'forbidden_text' => 'alert_rm mt-3 alert--',
            ],
            'league_closed_unentered' => [
                'template'       => 'entry-league',
                'phase_flag'     => 'is_closed',
                'entered'        => false,
                'expected_alert' => 'warning',
                'expected_text'  => 'League not currently open for entries',
                'forbidden_text' => 'League entries are now closed.',
            ],
            'league_closed_entered' => [
                'template'       => 'entry-league',
                'phase_flag'     => 'is_closed',
                'entered'        => true,
                'expected_alert' => 'info',
                'expected_text'  => 'League entries are now closed.',
                'forbidden_text' => 'League not currently open for entries',
            ],
            'league_started_entered' => [
                'template'       => 'entry-league',
                'phase_flag'     => 'is_started',
                'entered'        => true,
                'expected_alert' => 'info',
                'expected_text'  => 'League entries are now closed.',
                'forbidden_text' => 'League not currently open for entries',
            ],
            'league_complete_entered' => [
                'template'       => 'entry-league',
                'phase_flag'     => 'is_complete',
                'entered'        => true,
                'expected_alert' => 'info',
                'expected_text'  => 'League entries are now closed.',
                'forbidden_text' => 'League not currently open for entries',
            ],

            // Cup cases
            'cup_pending_unentered' => [
                'template'       => 'entry-cup',
                'phase_flag'     => 'is_pending',
                'entered'        => false,
                'expected_alert' => 'warning',
                'expected_text'  => 'Cup not currently open for entries',
                'forbidden_text' => 'Cup entries are now closed.',
            ],
            'cup_pending_entered' => [
                'template'       => 'entry-cup',
                'phase_flag'     => 'is_pending',
                'entered'        => true,
                'expected_alert' => 'warning',
                'expected_text'  => 'Cup not currently open for entries',
                'forbidden_text' => 'Cup entries are now closed.',
            ],
            'cup_open_unentered' => [
                'template'       => 'entry-cup',
                'phase_flag'     => 'is_open',
                'entered'        => false,
                'expected_alert' => null,
                'expected_text'  => null,
                'forbidden_text' => 'alert_rm mt-3 alert--',
            ],
            'cup_open_entered' => [
                'template'       => 'entry-cup',
                'phase_flag'     => 'is_open',
                'entered'        => true,
                'expected_alert' => null,
                'expected_text'  => null,
                'forbidden_text' => 'alert_rm mt-3 alert--',
            ],
            'cup_closed_unentered' => [
                'template'       => 'entry-cup',
                'phase_flag'     => 'is_closed',
                'entered'        => false,
                'expected_alert' => 'warning',
                'expected_text'  => 'Cup not currently open for entries',
                'forbidden_text' => 'Cup entries are now closed.',
            ],
            'cup_closed_entered' => [
                'template'       => 'entry-cup',
                'phase_flag'     => 'is_closed',
                'entered'        => true,
                'expected_alert' => 'info',
                'expected_text'  => 'Cup entries are now closed.',
                'forbidden_text' => 'Cup not currently open for entries',
            ],
            'cup_started_entered' => [
                'template'       => 'entry-cup',
                'phase_flag'     => 'is_started',
                'entered'        => true,
                'expected_alert' => 'info',
                'expected_text'  => 'Cup entries are now closed.',
                'forbidden_text' => 'Cup not currently open for entries',
            ],
            'cup_complete_entered' => [
                'template'       => 'entry-cup',
                'phase_flag'     => 'is_complete',
                'entered'        => true,
                'expected_alert' => 'info',
                'expected_text'  => 'Cup entries are now closed.',
                'forbidden_text' => 'Cup not currently open for entries',
            ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'entry_phase_messaging_matrix_provider' )]
    public function test_entry_templates_render_correct_phase_status_alert_across_all_phases(
        string $template,
        string $phase_flag,
        bool $entered,
        ?string $expected_alert,
        ?string $expected_text,
        string $forbidden_text
    ): void {
        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Test Tournament/League',
            type: ( 'entry-cup' === $template ) ? Competition_Type::CUP : Competition_Type::LEAGUE,
        );

        // Reset phase flags
        $competition->set_is_open( false );
        $competition->set_is_pending( false );
        $competition->set_is_closed( false );
        $competition->set_is_started( false );
        $competition->set_is_complete( false );

        // Apply targeted phase flag
        $setter = 'set_' . $phase_flag;
        $competition->$setter( true );

        $club = Club_Test_Factory::create(
            id: 20,
            name: 'Crowstone TC',
            shortcode: 'crowstone'
        );
        $club->set_entry( $entered ? [ 'some_event' => [ 'team' => 1 ] ] : [] );

        $vars = [
            'competition' => $competition,
            'club'        => $club,
            'events'      => [],
            'season'      => '2027',
            'match_days'  => [],
            'mens_teams'  => [],
            'ladies_teams' => [],
            'mixed_teams' => [],
        ];

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( $template, $vars, 'entry' ),
            $warnings
        );

        $this->assertSame( [], $warnings, "Rendering $template with $phase_flag must produce zero PHP warnings" );

        if ( null === $expected_alert ) {
            $this->assertStringNotContainsString( 'alert_rm mt-3 alert--', $output );
            $this->assertStringNotContainsString( $forbidden_text, $output );
        } else {
            $this->assertStringContainsString( 'alert_rm mt-3 alert--' . $expected_alert, $output );
            $this->assertStringContainsString( $expected_text, $output );
            $this->assertStringNotContainsString( $forbidden_text, $output );

            if ( 'info' === $expected_alert ) {
                $this->assertStringContainsString( 'These are the latest entry details.', $output );
            }
        }
    }

    public function test_entry_form_future_pending_season_shows_warning_and_never_closed_notice_when_club_has_entries(): void {
        $comp_service         = $this->createStub( Competition_Service::class );
        $club_service         = $this->createStub( Club_Service::class );
        $player_service       = $this->createStub( Player_Service::class );
        $tournament_service   = $this->createStub( Tournament_Service::class );
        $team_service         = $this->createStub( Team_Service::class );
        $registration_service = $this->createStub( Registration_Service::class );
        $comp_entry_service   = $this->createStub( Competition_Entry_Service::class );
        $finance_service      = $this->createStub( Finance_Service::class );

        $club_entry_selection = new Club_Entry_Selection_Service( $club_service, $player_service );

        $handler = new Get_Competition_Entry_Handler(
            club_entry_selection: $club_entry_selection,
            competition_service: $comp_service,
            tournament_event: $tournament_service,
            tournament_lookup: $tournament_service,
            tournament_overview: $tournament_service,
            tournament_player: $tournament_service,
            player_service: $player_service,
            club_service: $club_service,
            team_service: $team_service,
            registration_service: $registration_service,
            competition_entry_service: $comp_entry_service,
            finance_service: $finance_service,
            event_query_service: $this->event_query_service(),
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $event = new class() extends Event {
            public function __construct() {
                $this->set_id( 101 );
                $this->set_name( 'Men Division 1' );
                $this->set_type( 'MD' );
                $this->set_status( '' );
                $this->set_teams( [] );
                $this->set_event_teams( [] );
            }
            public function get_id(): int {
                return 101;
            }
        };

        // Relative date offsets: current open season (2026), future pending season (2027)
        $seasons = [
            '2026' => [
                'name'         => '2026',
                'date_open'    => gmdate( 'Y-m-d', time() - ( 30 * 86400 ) ),
                'date_closing' => gmdate( 'Y-m-d', time() + ( 30 * 86400 ) ),
                'date_start'   => gmdate( 'Y-m-d', time() + ( 60 * 86400 ) ),
                'date_end'     => gmdate( 'Y-m-d', time() + ( 120 * 86400 ) ),
            ],
            '2027' => [
                'name'         => '2027',
                'date_open'    => gmdate( 'Y-m-d', time() + ( 365 * 86400 ) ),
                'date_closing' => gmdate( 'Y-m-d', time() + ( 395 * 86400 ) ),
                'date_start'   => gmdate( 'Y-m-d', time() + ( 425 * 86400 ) ),
                'date_end'     => gmdate( 'Y-m-d', time() + ( 485 * 86400 ) ),
            ],
        ];

        $competition = Competition_Test_Factory::create(
            id: 12,
            name: 'Summer League',
            type: Competition_Type::LEAGUE,
            seasons: $seasons,
            current_season: $seasons['2026'],
        );

        $club = Club_Test_Factory::create(
            id: 5,
            name: 'Crowstone TC',
            shortcode: 'crowstone'
        );
        // Club has existing entries / teams
        $club->set_entry( [ 101 => [ 'team' => 1 ] ] );

        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $comp_service->method( 'get_events_for_competition' )->willReturn( [ $event ] );
        $comp_service->method( 'get_entry_events' )->willReturn( [ $event ] );
        $club_service->method( 'get_club_by_shortcode' )->willReturn( $club );
        $club_service->method( 'get_clubs' )->willReturn( 1 );
        $team_service->method( 'get_teams_for_club' )->willReturn( [] );

        $query = new Get_Competition_Entry_Query(
            competition_name: 'Summer League',
            season: '2027',
            club_name: 'crowstone',
            user_id: 1,
            is_admin: true,
            entry_level: 'captain'
        );

        $vm = $this->present_entry( $handler, $query );
        $this->assertFalse( $vm->is_error() );
        $this->assertSame( 'entry-league', $vm->template );

        $warnings = [];
        $output   = $this->render_and_capture_warnings(
            fn() => $this->template_renderer->render( $vm->template, $vm->vars, $vm->template_type ),
            $warnings
        );

        $this->assertSame( [], $warnings );
        $this->assertStringContainsString( 'alert_rm mt-3 alert--warning', $output );
        $this->assertStringContainsString( 'League not currently open for entries', $output );
        $this->assertStringNotContainsString( 'League entries are now closed.', $output );
        $this->assertStringNotContainsString( 'These are the latest entry details.', $output );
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
