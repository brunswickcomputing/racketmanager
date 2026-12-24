<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Event\DTOs\Event_Partner_Result;
use Racketmanager\Application\Event\Queries\Event_Allowlist_Guard;
use Racketmanager\Infrastructure\Wordpress\Request\Event\Event_Request_Parser;
use Racketmanager\Application\Event\Queries\Get_Event_Clubs_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Clubs_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Draw_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Draw_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Dropdown_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Dropdown_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Matches_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Matches_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Partner_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Partner_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Players_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Players_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Standings_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Standings_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Team_Matches_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Team_Matches_Query;
use Racketmanager\Application\Event\Queries\Get_Event_Teams_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Teams_Query;
use Racketmanager\Application\Event\Queries\Get_Team_Order_Players_Handler;
use Racketmanager\Application\Event\Queries\Get_Team_Order_Players_Query;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Factory;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\DTO\Competition\Competition_Hydration_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Team_Details_Presenter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\View_Models\Event_Header_View_Model;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Tests\Helpers\Club_Test_Factory;
use Racketmanager\Tests\Helpers\Creates_Event_Query_Service;
use Racketmanager\Tests\Helpers\Creates_League_Query_Service;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use ReflectionClass;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Event_Shortcode_Adapter;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Fixture\Fixture_Detail_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Player_Query_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Player_Stats_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Tests\Helpers\Creates_Test_Container;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

class Event_Shortcode_Handlers_Test extends TestCase {
    use \Racketmanager\Tests\Helpers\Creates_Event_Row_Collaborators;
    use Creates_Event_Query_Service;
    use Creates_League_Query_Service;
    use Creates_Test_Container;
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET                  = [];
        $_POST                 = [];
        $_REQUEST              = [];
        $GLOBALS['query_vars'] = [];
        unset( $GLOBALS['wp_query'] );
        global $wp;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentional: the shortcode handler tests read the WordPress query global.
        $wp = (object) [ 'query_vars' => [] ];
    }

    protected function tearDown(): void {
        $_GET                  = [];
        $_POST                 = [];
        $_REQUEST              = [];
        $GLOBALS['query_vars'] = [];
        unset( $GLOBALS['wp_query'] );
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_renderer( ?View_Renderer_Interface $renderer = null ): Shortcode_Template_Renderer {
        $php_renderer = $renderer ?? new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        return new Shortcode_Template_Renderer( $php_renderer, new Club_Presenter(), new Player_Presenter() );
    }

    private function competition_presenter(): Competition_Shortcode_Presenter {
        return new Competition_Shortcode_Presenter( new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ), new Club_Presenter(), new Player_Presenter() );
    }

    private function create_event_adapter( mixed ...$args ): Event_Shortcode_Adapter {
        $defaults = [
            'competition_shortcode_presenter' => $this->competition_presenter(),
            'tournament_presenter' => new Tournament_Presenter(),
            'player_presenter' => new Player_Presenter(),
            'team_details_presenter' => new Team_Details_Presenter( new Wp_Option_Gateway(), new Settings_Service() ),
            'template_renderer' => $this->create_renderer(),
        ];

        return new Event_Shortcode_Adapter(
            ...array_merge( $defaults, $args ),
            current_user: $this->create_current_user(),
            fixture_row_handler: $this->create_fixture_row_handler()
        );
    }

    private function present_partner_error( Event_Partner_Result $result ): Shortcode_View_Model {
        $handler = $this->createStub( Get_Event_Partner_Handler::class );
        $handler->method( 'handle' )->willReturn( $result );
        $vm = null;
        $presenter = $this->createStub( Shortcode_View_Presenter::class );
        $presenter->method( 'render' )->willReturnCallback(
            function ( Shortcode_View_Model $value ) use ( &$vm ): string {
                $vm = $value;
                return '';
            }
        );
        $this->create_event_adapter( view_presenter: $presenter, partner_handler: $handler )->show_event_partner();

        return $vm;
    }

    #[DataProvider( 'season_request_handlers' )]
    public function test_event_handlers_resolve_url_season_before_shortcode_attribute( string $name, string $source ): void {
        $_GET  = [];
        $_POST = [];
        if ( 'query_var' === $source ) {
            $GLOBALS['wp']->query_vars['season'] = '2025';
        } else {
            $_GET['season'] = '2025';
        }
        $event = $this->create_test_event( 93, 10, $this->create_test_competition( 10, [ 93 ] ) );
        $event->set_seasons( [ '2025' => [ 'name' => '2025' ], '2026' => [ 'name' => '2026' ] ] );
        $competition_service = $this->createStub( Competition_Service::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $service = $this->event_query_service();
        $stats = $this->createStub( Player_Stats_Service::class );
        $club_service = $this->createStub( Club_Service::class );
        $club_service->method( 'get_club' )->willReturn( Club::from_object( (object) [ 'id' => 1 ] ) );
        [ $handler, $query ] = match ( $name ) {
            'event' => [ new Get_Event_Handler( $competition_service, $service ), new Get_Event_Query( event_id: 93, season: '2026' ) ],
            'partner' => [ new Get_Event_Partner_Handler( $competition_service, $this->createStub( Player_Service::class ), $service ), new Get_Event_Partner_Query( event_id: 93, season: '2026' ) ],
            'standings' => [ new Get_Event_Standings_Handler( $competition_service, $service ), new Get_Event_Standings_Query( event_id: 93, season: '2026' ) ],
            'draw' => [ new Get_Event_Draw_Handler( $competition_service, null, $this->createStub( Fixture_Detail_Service::class ), $service, $this->league_query_service() ), new Get_Event_Draw_Query( event_id: 93, season: '2026' ) ],
            'matches' => [ new Get_Event_Matches_Handler( $competition_service, null, $service, $this->league_query_service() ), new Get_Event_Matches_Query( event_id: 93, season: '2026' ) ],
            'clubs' => [ new Get_Event_Clubs_Handler( $competition_service, $club_service, $stats, $service ), new Get_Event_Clubs_Query( event_id: 93, season: '2026' ) ],
            'teams' => [ new Get_Event_Teams_Handler( $competition_service, $stats, null, $service, $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class ) ), new Get_Event_Teams_Query( event_id: 93, season: '2026' ) ],
            'players' => [ new Get_Event_Players_Handler( $competition_service, $this->createStub( Player_Service::class ), $this->createStub( Player_Query_Service::class ), $stats, $service ), new Get_Event_Players_Query( event_id: 93, season: '2026' ) ],
            'team_matches' => [ new Get_Event_Team_Matches_Handler( $competition_service, $service ), new Get_Event_Team_Matches_Query( event_id: 93, team_id: 1, season: '2026' ) ],
            'team_order_players' => [ new Get_Team_Order_Players_Handler( $competition_service, $club_service, $club_service, $this->createStub( Registration_Service::class ), $this->createStub( Settings_Service::class ), $service ), new Get_Team_Order_Players_Query( event_id: 93, club_id: 1, season: '2026' ) ],
            'dropdown' => [ new Get_Event_Dropdown_Handler( $competition_service, $service ), new Get_Event_Dropdown_Query( event_id: 93, season: '2026' ) ],
        };
        self::assertFalse( $handler->handle( $query )->is_error() );
        self::assertSame( '2025', $event->current_season['name'] );
    }

    public static function season_request_handlers(): array {
        $cases = [];
        foreach ( [ 'event', 'partner', 'standings', 'draw', 'matches', 'clubs', 'teams', 'players', 'team_matches', 'team_order_players', 'dropdown' ] as $handler ) {
            foreach ( [ 'get', 'query_var' ] as $source ) {
                $cases[ $handler . '_' . $source ] = [ $handler, $source ];
            }
        }
        return $cases;
    }

    public function test_event_handler_returns_error_for_unknown_season_in_request(): void {
        $_GET = [ 'season' => '1999' ];
        $event = $this->create_test_event( 93, 10, $this->create_test_competition( 10, [ 93 ] ) );
        $event->set_seasons( [ '2025' => [ 'name' => '2025' ], '2026' => [ 'name' => '2026' ] ] );
        $competition_service = $this->createStub( Competition_Service::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $handler = new Get_Event_Handler( $competition_service, $this->event_query_service() );
        $query   = new Get_Event_Query( event_id: 93 );

        $result = $handler->handle( $query );
        $this->assertTrue( $result->is_error() );
        $this->assertSame( 'season_not_found_for_event', $result->error_message );
    }

    #[DataProvider( 'repository_backed_handlers' )]
    public function test_public_handlers_query_real_events_through_injected_repositories( string $handler_name, string $repository_method, string $template ): void {
        $event = $this->create_test_event( 93, 10, $this->create_test_competition( 10, [ 93 ] ) );
        $competition_service = $this->createStub( Competition_Service::class );
        $competition_service->method( 'get_event_by_id' )->willReturn( $event );
        $repository = $this->createMock( Event_Repository_Interface::class );
        $repository->expects( $this->once() )->method( $repository_method )->with( 93 )->willReturn( [] );
        $service = $this->event_query_service( $repository );
        $stats = $this->createStub( Player_Stats_Service::class );
        $club_service = $this->createStub( Club_Service::class );
        $club = new Club();
        $club->set_id( 50 );
        $club_service->method( 'get_club' )->willReturn( $club );
        [ $handler, $query ] = match ( $handler_name ) {
            'standings' => [ new Get_Event_Standings_Handler( $competition_service, $service ), new Get_Event_Standings_Query( event_id: 93 ) ],
            'draw' => [ new Get_Event_Draw_Handler( $competition_service, null, $this->createStub( Fixture_Detail_Service::class ), $service, $this->league_query_service() ), new Get_Event_Draw_Query( event_id: 93 ) ],
            'matches' => [ new Get_Event_Matches_Handler( $competition_service, null, $service, $this->league_query_service() ), new Get_Event_Matches_Query( event_id: 93 ) ],
            'dropdown' => [ new Get_Event_Dropdown_Handler( $competition_service, $service ), new Get_Event_Dropdown_Query( event_id: 93 ) ],
            'clubs' => [ new Get_Event_Clubs_Handler( $competition_service, $club_service, $stats, $service ), new Get_Event_Clubs_Query( event_id: 93 ) ],
            'teams' => [ new Get_Event_Teams_Handler( $competition_service, $stats, null, $service, $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class ) ), new Get_Event_Teams_Query( event_id: 93 ) ],
            'players' => [ new Get_Event_Players_Handler( $competition_service, $this->createStub( Player_Service::class ), $this->createStub( Player_Query_Service::class ), $stats, $service ), new Get_Event_Players_Query( event_id: 93 ) ],
            'team_matches' => [ new Get_Event_Team_Matches_Handler( $competition_service, $service ), new Get_Event_Team_Matches_Query( event_id: 93, team_id: 5 ) ],
            'order' => [ new Get_Team_Order_Players_Handler( $competition_service, $club_service, $club_service, $this->createStub( Registration_Service::class ), $this->createStub( Settings_Service::class ), $service ), new Get_Team_Order_Players_Query( event_id: 93, club_id: 50 ) ],
        };

        $result = $handler->handle( $query );
        $this->assertFalse( $result->is_error() );
        $this->assertSame( $template, $result->template );
    }

    public static function repository_backed_handlers(): array {
        return [
            [ 'standings', 'query_leagues', 'standings' ],
            [ 'draw', 'query_leagues', 'draw' ],
            [ 'matches', 'query_leagues', 'matches' ],
            [ 'dropdown', 'query_leagues', 'dropdown' ],
            [ 'clubs', 'query_clubs', 'clubs' ],
            [ 'teams', 'query_teams', 'teams' ],
            [ 'players', 'query_players', 'players' ],
            [ 'team_matches', 'query_matches', 'team-matches' ],
            [ 'order', 'query_teams', 'team-players-list' ],
        ];
    }

    private function create_test_competition(
        int $id = 10,
        ?array $allowed_entry_events = null,
        Competition_Type $type = Competition_Type::LEAGUE
    ): Competition {
        $competition = Competition_Factory::create_from_dto(
            new Competition_Hydration_DTO(
                id: $id,
                name: 'Test Competition ' . $id,
                type: $type,
                age_group: 'Adults',
                seasons: [
                    '2025' => [
                        'name'         => '2025',
                        'entry_events' => $allowed_entry_events,
                    ],
                    '2026' => [
                        'name'         => '2026',
                        'entry_events' => $allowed_entry_events,
                    ],
                ],
                settings: []
            )
        );
        $competition->set_current_season( new \DateTimeImmutable( '2026-06-01 12:00:00', new \DateTimeZone( 'UTC' ) ) );
        return $competition;
    }

    private function attach_test_competition( Event $event, ?Competition $competition = null ): Event {
        $comp = $competition ?? $this->create_test_competition();
        $event->set_competition_id( (int) ( $comp->id ?? 10 ) );
        $event->set_competition( $comp );
        if ( empty( $event->seasons ) ) {
            $event->set_seasons( [ '2025' => [ 'name' => '2025' ], '2026' => [ 'name' => '2026' ] ] );
        } elseif ( is_array( $event->seasons ) ) {
            $seasons_map = [];
            foreach ( $event->seasons as $s ) {
                if ( isset( $s['name'] ) ) {
                    $seasons_map[ $s['name'] ] = $s;
                }
            }
            $event->set_seasons( $seasons_map );
        }
        if ( method_exists( $event, 'method' ) ) {
            $event->method( 'get_season_by_name' )->willReturnCallback(
                function ( string $name ) use ( $event ) {
                    $seasons = is_array( $event->seasons ) ? $event->seasons : ( json_decode( (string) $event->seasons, true ) ?? [] );
                    return $seasons[ $name ] ?? null;
                }
            );
        }
        return $event;
    }

    public function test_event_handler_success_and_error(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $handler      = new Get_Event_Handler( $comp_service, $this->event_query_service() );

        // 1. Missing event id / name
        $vm_missing = $handler->handle( new Get_Event_Query() );
        $this->assertTrue( $vm_missing->is_error() );
        $this->assertSame( 'event_not_found', $vm_missing->error_message );

        // 2. Event not found in service
        $comp_service->method( 'get_event_by_id' )->willThrowException( new Competition_Not_Found_Exception( 'Not found' ) );
        $vm_not_found = $handler->handle( new Get_Event_Query( event_id: 999 ) );
        $this->assertTrue( $vm_not_found->is_error() );
        $this->assertSame( 'event_not_found', $vm_not_found->error_message );

        // 3. Season not found
        $comp_service_success = $this->createStub( Competition_Service::class );
        $event_stub = new class() extends Event {
            public function set_season( ?string $season = null, bool $force_overwrite = false, bool $strict = false ): void {
                if ( '2026' === $season ) {
                    $this->set_current_season( [] );
                } else {
                    parent::set_season( $season, $force_overwrite, $strict );
                }
            }
        };
        $event_stub->set_id( 10 );
        $event_stub->set_name( 'Mens Singles' );
        $event_stub->set_type( 'MS' );
        $event_stub->set_seasons( [ [ 'name' => '2025' ] ] );
        $event_stub->set_current_season( [] );
        $this->attach_test_competition( $event_stub );

        $comp_service_success->method( 'get_event_by_id' )->willReturn( $event_stub );
        $handler_success = new Get_Event_Handler( $comp_service_success, $this->event_query_service() );

        $vm_no_season = $handler_success->handle( new Get_Event_Query( event_id: 10, season: '2026' ) );
        $this->assertTrue( $vm_no_season->is_error() );
        $this->assertSame( 'season_not_found_for_event', $vm_no_season->error_message );

        // 4. Success path
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $result = $handler_success->handle( new Get_Event_Query( event_name: 'Mens Singles', tab: 'draw' ) );
        $vm_success = $this->create_event_adapter()->present_event( $result );
        $this->assertFalse( $vm_success->is_error() );
        $this->assertSame( 'event', $vm_success->template );
        $this->assertFalse( $vm_success->template_type );
        $this->assertSame( 'draw', $vm_success->vars['tab'] );
        $this->assertSame( $event_stub, $vm_success->vars['event'] );
    }

    public function test_event_standings_handler_success_and_error(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $event_repository = $this->event_repository_with_results( [ 'query_leagues' => [ (object) [ 'id' => 1 ] ] ] );
        $handler          = new Get_Event_Standings_Handler( $comp_service, $this->event_query_service( $event_repository ) );

        $vm_err = $handler->handle( new Get_Event_Standings_Query() );
        $this->assertTrue( $vm_err->is_error() );

        $event_stub = new Event();
        $event_stub->set_id( 5 );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        $vm_ok = $this->create_event_adapter()->present_standings( $handler->handle( new Get_Event_Standings_Query( event_id: 5 ) ) );
        $this->assertFalse( $vm_ok->is_error() );
        $this->assertSame( 'standings', $vm_ok->template );
        $this->assertSame( 'event', $vm_ok->template_type );
        $this->assertCount( 1, $event_stub->leagues );
    }

    public function test_event_draw_handler_success_and_error(): void {
        $comp_service   = $this->createStub( Competition_Service::class );
        $league_service = $this->createStub( League_Service::class );
        $handler        = new Get_Event_Draw_Handler( $comp_service, $league_service, $this->createStub( Fixture_Detail_Service::class ), $this->event_query_service(), $this->league_query_service() );

        $vm_err = $handler->handle( new Get_Event_Draw_Query() );
        $this->assertTrue( $vm_err->is_error() );

        $event_stub = new Event();
        $event_stub->set_id( 7 );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        $vm_ok = $this->create_event_adapter()->present_draw( $handler->handle( new Get_Event_Draw_Query( event_id: 7 ) ) );
        $this->assertFalse( $vm_ok->is_error() );
        $this->assertSame( 'draw', $vm_ok->template );
        $this->assertSame( 'event', $vm_ok->template_type );

        // Championship template parameter
        $vm_champ = $handler->handle( new Get_Event_Draw_Query( event_id: 7, template: 'championship' ) );
        $this->assertSame( 'draw-championship', $vm_champ->template );
    }

    public function test_event_matches_handler_success_and_error(): void {
        $comp_service   = $this->createStub( Competition_Service::class );
        $league_service = $this->createStub( League_Service::class );
        $handler        = new Get_Event_Matches_Handler( $comp_service, $league_service, $this->event_query_service(), $this->league_query_service() );

        $vm_err = $handler->handle( new Get_Event_Matches_Query() );
        $this->assertTrue( $vm_err->is_error() );

        $event_stub = new Event();
        $event_stub->set_id( 8 );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        $vm_ok = $this->create_event_adapter()->present_matches( $handler->handle( new Get_Event_Matches_Query( event_id: 8, template: 'custom' ) ) );
        $this->assertFalse( $vm_ok->is_error() );
        $this->assertSame( 'matches-custom', $vm_ok->template );
        $this->assertSame( 'event', $vm_ok->template_type );
    }

    public function test_event_clubs_handler_decorates_nonempty_players(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $club_service = $this->createStub( Club_Service::class );
        $event_stub   = new Event();
        $event_stub->set_id( 12 );
        $event_stub->set_seasons( [ '2025' => [ 'name' => '2025' ] ] );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        $club_stub     = Club_Test_Factory::create( id: 101 );
        $club_service->method( 'get_club' )->willReturn( $club_stub );

        [ $low, $high, $stats ] = $this->build_stat_players( $event_stub, '2025', 'event' );
        $event_repository = $this->event_repository_with_results(
            [ 'query_players' => [ (object) [ 'player_id' => 31 ], (object) [ 'player_id' => 32 ] ] ]
        );
        $player_repository = $this->createStub( Player_Repository_Interface::class );
        $player_repository->method( 'find' )->willReturnMap( [ [ 31, $low ], [ 32, $high ] ] );

        $handler = new Get_Event_Clubs_Handler( $comp_service, $club_service, $stats, $this->event_query_service( $event_repository, player_repository: $player_repository ) );
        $vm      = $this->create_event_adapter()->present_clubs( $handler->handle( new Get_Event_Clubs_Query( event_id: 12, club_id: 101 ) ) );

        $this->assertFalse( $vm->is_error() );
        $this->assert_decorated_and_sorted( $low, $high, $vm->vars['event_club']->players );
    }

    /**
     * Build two players (low wins first) and a real stats service over a mocked query service.
     *
     * @return array{0: Player, 1: Player, 2: Player_Stats_Service, 3: MockObject}
     */
    private function build_stat_players( object $grouping, string $season, string $source ): array {
        $low = Player_Test_Factory::create(
            id: 31,
            overrides: [ 'statistics' => [ 's' => [ 'played' => [ 'winner' => 1, 'loser' => 2 ] ] ] ]
        );
        $high = Player_Test_Factory::create(
            id: 32,
            overrides: [ 'statistics' => [ 's' => [ 'played' => [ 'winner' => 4, 'loser' => 0 ] ] ] ]
        );

        $query_service = $this->createMock( Player_Query_Service::class );
        $query_service->expects( $this->exactly( 2 ) )
            ->method( 'get_matches' )
            ->with( $this->isInstanceOf( Player::class ), $grouping, $season, $source )
            ->willReturn( [] );

        return [ $low, $high, new Player_Stats_Service( $query_service ), $query_service ];
    }

    private function assert_decorated_and_sorted( Player $low, Player $high, array $players ): void {
        $this->assertSame( [ $high, $low ], $players );
        $this->assertSame( 4, $high->matches_won );
        $this->assertSame( 4, $high->played );
        $this->assertSame( 1, $low->matches_won );
        $this->assertSame( 3, $low->played );
        $this->assertArrayHasKey( 'total', $high->stats );
        $this->assertSame( [], $high->matches );
    }

    public function test_event_clubs_handler_success_and_error(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $club_service = $this->createStub( Club_Service::class );
        $handler      = new Get_Event_Clubs_Handler( $comp_service, $club_service, $this->createStub( Player_Stats_Service::class ), $this->event_query_service() );

        $vm_err = $handler->handle( new Get_Event_Clubs_Query() );
        $this->assertTrue( $vm_err->is_error() );

        $event_stub = new Event();
        $event_stub->set_id( 12 );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        // All clubs
        $vm_all = $this->create_event_adapter()->present_clubs( $handler->handle( new Get_Event_Clubs_Query( event_id: 12 ) ) );
        $this->assertFalse( $vm_all->is_error() );
        $this->assertSame( 'clubs', $vm_all->template );

        // Specific club found by shortcode
        $club_stub = Club_Test_Factory::create( id: 101, shortcode: 'ltc' );

        $club_service->method( 'get_club_by_shortcode' )->willReturn( $club_stub );

        $vm_club = $this->create_event_adapter()->present_clubs( $handler->handle( new Get_Event_Clubs_Query( event_id: 12, club_id: 'ltc' ) ) );
        $this->assertFalse( $vm_club->is_error() );
        $this->assertSame( $club_stub, $vm_club->vars['event_club'] );
        $this->assertSame( [], $club_stub->players );

        // Specific club not found
        $club_service_err = $this->createStub( Club_Service::class );
        $club_service_err->method( 'get_club' )->willThrowException( new Club_Not_Found_Exception( 'Club not found' ) );
        $handler_club_err = new Get_Event_Clubs_Handler( $comp_service, $club_service_err, $this->createStub( Player_Stats_Service::class ), $this->event_query_service() );
        $vm_club_err = $handler_club_err->handle( new Get_Event_Clubs_Query( event_id: 12, club_id: 999 ) );
        $this->assertTrue( $vm_club_err->is_error() );
        $this->assertSame( 'club_not_found', $vm_club_err->error_message );
    }

    public function test_event_teams_handler_success_and_error(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $team_service = $this->createStub( Team_Service::class );
        $handler      = new Get_Event_Teams_Handler( $comp_service, $this->createStub( Player_Stats_Service::class ), $team_service, $this->event_query_service(), $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class ) );

        $vm_err = $handler->handle( new Get_Event_Teams_Query() );
        $this->assertTrue( $vm_err->is_error() );

        $event_stub = new Event();
        $event_stub->set_id( 15 );
        $event_stub->set_name( 'Summer Open' );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        // All teams
        $vm_all = $this->create_event_adapter()->present_teams( $handler->handle( new Get_Event_Teams_Query( event_id: 15 ) ) );
        $this->assertFalse( $vm_all->is_error() );
        $this->assertSame( 'teams', $vm_all->template );

        // Single team lookup
        $team_stub = new Team();
        $team_stub->set_id( 20 );
        $team_stub->set_title( 'Team 1' );

        $team_service->method( 'get_team_by_id' )->willReturn( $team_stub );

        $vm_team = $handler->handle( new Get_Event_Teams_Query( event_id: 15, team: '20' ) );
        $this->assertFalse( $vm_team->is_error() );
        $this->assertSame( $team_stub, $event_stub->team );

        // Championship fallback to 'list'
        $event_stub->competition->set_is_championship( true );
        $vm_champ = $this->create_event_adapter()->present_teams( $handler->handle( new Get_Event_Teams_Query( event_id: 15, team: null ) ) );
        $this->assertSame( 'teams-list', $vm_champ->template );
    }

    public function test_event_teams_handler_carries_team_edit_permission(): void {
        $cases = [
            [ 'user_id' => 1, 'can_manage' => true, 'expected' => true ],
            [ 'user_id' => 2, 'can_manage' => false, 'expected' => true ],
            [ 'user_id' => 3, 'can_manage' => false, 'expected' => false ],
            [ 'user_id' => 0, 'can_manage' => false, 'expected' => false ],
        ];

        foreach ( $cases as $case ) {
            $event = new Event();
            $event->set_id( 15 );
            $event->set_name( 'Summer Open' );
            $event->set_current_season( [ 'name' => '2025' ] );
            $this->attach_test_competition( $event );

            $competition_service = $this->createStub( Competition_Service::class );
            $competition_service->method( 'get_event_by_id' )->willReturn( $event );

            $bare_team = new Team();
            $bare_team->set_id( 20 );
            $bare_team->set_title( 'Team 1' );
            $details_team = new Team();
            $details_team->set_id( 20 );
            $secretary = new Player();
            $secretary->set_id( 2 );
            $team_details = new \Racketmanager\Domain\DTO\Team\Team_Details_DTO( $details_team, null, $secretary );

            $team_service = $this->createStub( Team_Service::class );
            $team_service->method( 'get_team_by_id' )->willReturn( $bare_team );
            $team_service->method( 'get_team_details' )->willReturn( $team_details );

            $current_user = $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class );
            $current_user->method( 'id' )->willReturn( $case['user_id'] );
            $current_user->method( 'can' )->willReturn( $case['can_manage'] );

            $handler = new Get_Event_Teams_Handler(
                $competition_service,
                $this->createStub( Player_Stats_Service::class ),
                $team_service,
                $this->event_query_service(),
                $current_user
            );

            $result = $handler->handle( new Get_Event_Teams_Query( event_id: 15, team: '20' ) );

            $this->assertSame( $case['expected'], $result->user_can_edit_team );
            $view_model = $this->create_event_adapter()->present_teams( $result );
            $this->assertSame( $case['expected'], $view_model->vars['vm']->user_can_edit_team );
        }
    }

    public function test_event_teams_handler_decorates_nonempty_players(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $team_service = $this->createStub( Team_Service::class );
        $event_stub   = new Event();
        $event_stub->set_id( 15 );
        $event_stub->set_seasons( [ '2025' => [ 'name' => '2025' ] ] );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        $team_stub        = new Team();
        $team_stub->set_id( 20 );
        $team_stub->set_title( 'Team 1' );
        $team_service->method( 'get_team_by_id' )->willReturn( $team_stub );

        [ $low, $high, $stats ] = $this->build_stat_players( $event_stub, '2025', 'event' );
        $event_repository = $this->event_repository_with_results(
            [ 'query_players' => [ (object) [ 'player_id' => 31 ], (object) [ 'player_id' => 32 ] ] ]
        );
        $player_repository = $this->createStub( Player_Repository_Interface::class );
        $player_repository->method( 'find' )->willReturnMap( [ [ 31, $low ], [ 32, $high ] ] );

        $handler = new Get_Event_Teams_Handler( $comp_service, $stats, $team_service, $this->event_query_service( $event_repository, player_repository: $player_repository ), $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class ) );
        $vm      = $handler->handle( new Get_Event_Teams_Query( event_id: 15, team: '20' ) );

        $this->assertFalse( $vm->is_error() );
        $this->assert_decorated_and_sorted( $low, $high, $event_stub->team->players );
    }

    public function test_event_players_handler_numeric_id_and_name_and_all_players(): void {
        $comp_service   = $this->createStub( Competition_Service::class );
        $player_service = $this->createStub( Player_Service::class );
        $query_service = $this->createStub( Player_Query_Service::class );
        $query_service->method( 'get_matches' )->willReturn( [] );
        $stats_service = $this->createStub( Player_Stats_Service::class );
        $stats_service->method( 'get_stats' )->willReturn( [] );
        $handler = new Get_Event_Players_Handler( $comp_service, $player_service, $query_service, $stats_service, $this->event_query_service() );

        $vm_err = $handler->handle( new Get_Event_Players_Query() );
        $this->assertTrue( $vm_err->is_error() );

        $event_stub = new Event();
        $event_stub->set_id( 16 );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        // 1. All players
        $vm_all = $this->create_event_adapter()->present_players( $handler->handle( new Get_Event_Players_Query( event_id: 16 ) ) );
        $this->assertFalse( $vm_all->is_error() );
        $this->assertSame( 'players', $vm_all->template );

        // 2. Numeric player lookup - found
        $player_stub = Player_Test_Factory::create(
            id: 55,
            display_name: 'Roger Federer',
            overrides: [ 'fullname' => 'Roger Federer' ]
        );

        $player_service->method( 'get_player' )->willReturnCallback(
            function ( ?int $id ) use ( $player_stub ) {
                if ( 55 === $id ) {
                      return $player_stub;
                }
                throw new Player_Not_Found_Exception( 'Player not found' );
            }
        );

        $vm_player = $handler->handle( new Get_Event_Players_Query( event_id: 16, player_id: 55 ) );
        $this->assertFalse( $vm_player->is_error() );
        $this->assertSame( $player_stub, $event_stub->player );
        $this->assertSame( [], $event_stub->player->matches );
        $this->assertSame( [], $event_stub->player->stats );

        // 3. Numeric player lookup - not found
        $vm_not_found = $handler->handle( new Get_Event_Players_Query( event_id: 16, player_id: 999 ) );
        $this->assertTrue( $vm_not_found->is_error() );
        $this->assertSame( 'player_not_found', $vm_not_found->error_message );

        // 4. String player name lookup - found
        $player_service->method( 'get_player_by_name' )->willReturnCallback(
            function ( string $name ) use ( $player_stub ) {
                if ( 'Roger Federer' === $name ) {
                      return $player_stub;
                }
                return null;
            }
        );

        $vm_name = $handler->handle( new Get_Event_Players_Query( event_id: 16, player_id: 'Roger Federer' ) );
        $this->assertFalse( $vm_name->is_error() );
        $this->assertSame( $player_stub, $event_stub->player );

        // 5. String player name lookup - not found
        $vm_name_not_found = $handler->handle( new Get_Event_Players_Query( event_id: 16, player_id: 'Unknown Player' ) );
        $this->assertTrue( $vm_name_not_found->is_error() );
        $this->assertSame( 'player_not_found', $vm_name_not_found->error_message );
    }

    public function test_event_partner_handler_gender_rules_and_modal_errors(): void {
        $comp_service   = $this->createStub( Competition_Service::class );
        $player_service = $this->createStub( Player_Service::class );
        $handler        = new Get_Event_Partner_Handler( $comp_service, $player_service, $this->event_query_service() );

        // 1. Missing event id -> modal error
        $vm_no_event = $handler->handle( new Get_Event_Partner_Query() );
        $this->assertTrue( $vm_no_event->is_error() );
        $this->assertSame( 'event_not_found', $vm_no_event->error_message );
        $this->assertSame( 'modal', $this->present_partner_error( $vm_no_event )->error_variant );

        // 2. Event not found -> modal error
        $comp_service->method( 'get_event_by_id' )->willThrowException( new Competition_Not_Found_Exception( 'Not found' ) );
        $vm_event_404 = $handler->handle( new Get_Event_Partner_Query( event_id: 999 ) );
        $this->assertTrue( $vm_event_404->is_error() );
        $this->assertSame( 'event_not_found', $vm_event_404->error_message );
        $this->assertSame( 'modal', $this->present_partner_error( $vm_event_404 )->error_variant );

        // 3. Success path with gender rule (male event -> partner male)
        $comp_service_ok = $this->createStub( Competition_Service::class );
        $event_stub = new Event();
        $event_stub->set_id( 22 );
        $event_stub->set_type( 'MD' );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );

        $comp_service_ok->method( 'get_event_by_id' )->willReturn( $event_stub );

        $partner_player = Player_Test_Factory::create(
            id: 300,
            display_name: 'Partner Name',
            overrides: [ 'fullname' => 'Partner Name' ]
        );
        $player_service->method( 'get_player' )->willReturn( $partner_player );

        $handler_ok = new Get_Event_Partner_Handler( $comp_service_ok, $player_service, $this->event_query_service() );

        $vm_ok = $this->create_event_adapter()->present_partner( $handler_ok->handle( new Get_Event_Partner_Query( event_id: 22, gender: 'M', partner_id: 300 ) ) );
        $this->assertFalse( $vm_ok->is_error() );
        $this->assertSame( 'partner-modal', $vm_ok->template );
        $this->assertSame( 'event', $vm_ok->template_type );
        $this->assertSame( 'M', $vm_ok->vars['partner_gender'] );
        $this->assertSame( 'Partner Name', $vm_ok->vars['partner_name'] );
    }

    public function test_event_partner_handler_event_resolution_and_allowlist(): void {
        $player_service = $this->createStub( Player_Service::class );

        // 1. Missing event id and empty event name -> error 'Event not found'
        $comp_service_empty = $this->createMock( Competition_Service::class );
        $comp_service_empty->expects( $this->never() )->method( 'get_event_by_id' );

        $handler_empty = new Get_Event_Partner_Handler( $comp_service_empty, $player_service, $this->event_query_service() );
        $err_empty     = $handler_empty->handle( new Get_Event_Partner_Query( event_id: null, event_name: '' ) );
        $this->assertTrue( $err_empty->is_error() );
        $this->assertSame( 'event_not_found', $err_empty->error_message );

        // 2. Event name fallback when event_id is null
        $competition = $this->create_test_competition( 10, [ 55 ] );
        $event_stub  = $this->create_test_event( 55, 10, $competition );
        $event_stub->set_name( 'Mixed Doubles' );

        $comp_service_name = $this->createMock( Competition_Service::class );
        $comp_service_name->expects( $this->once() )
            ->method( 'get_event_by_id' )
            ->with( 'Mixed Doubles' )
            ->willReturn( $event_stub );

        $handler_name = new Get_Event_Partner_Handler( $comp_service_name, $player_service, $this->event_query_service() );
        $vm_name      = $handler_name->handle( new Get_Event_Partner_Query( event_id: null, event_name: 'Mixed Doubles' ) );
        $this->assertFalse( $vm_name->is_error() );
        $this->assertSame( 55, $vm_name->event->id );

        // 3. Zero event id is treated as valid identifier and queried
        $comp_service_zero = $this->createMock( Competition_Service::class );
        $comp_service_zero->expects( $this->once() )
            ->method( 'get_event_by_id' )
            ->with( 0 )
            ->willThrowException( new Competition_Not_Found_Exception( 'Not found' ) );

        $handler_zero = new Get_Event_Partner_Handler( $comp_service_zero, $player_service, $this->event_query_service() );
        $err_zero     = $handler_zero->handle( new Get_Event_Partner_Query( event_id: 0 ) );
        $this->assertTrue( $err_zero->is_error() );
        $this->assertSame( 'event_not_found', $err_zero->error_message );

        // 4. Event allowlist rejection
        $blocked_event          = $this->create_test_event( 99, 10, $competition );
        $comp_service_allowlist = $this->createStub( Competition_Service::class );
        $comp_service_allowlist->method( 'get_event_by_id' )->willReturn( $blocked_event );

        $handler_allowlist = new Get_Event_Partner_Handler( $comp_service_allowlist, $player_service, $this->event_query_service() );
        $err_blocked       = $handler_allowlist->handle( new Get_Event_Partner_Query( event_id: 99 ) );
        $this->assertTrue( $err_blocked->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err_blocked->error_message );

        // 5. Season side effect: query season updates event season context via event_query_service
        $season_event = $this->create_test_event( 55, 10, $competition );
        $season_event->set_current_season( [ 'name' => '2025' ] );
        $comp_service_season          = $this->createStub( Competition_Service::class );
        $comp_service_season->method( 'get_event_by_id' )->willReturn( $season_event );

        $handler_season = new Get_Event_Partner_Handler( $comp_service_season, $player_service, $this->event_query_service() );
        $res_season     = $handler_season->handle( new Get_Event_Partner_Query( event_id: 55, season: '2026' ) );
        $this->assertFalse( $res_season->is_error() );
        $this->assertSame( '2026', $res_season->season );

        // When query has no season, existing current_season['name'] is preserved
        $season_event_default                 = $this->create_test_event( 55, 10, $competition );
        $season_event_default->set_seasons( [ '2025' => [ 'name' => '2025' ] ] );
        $season_event_default->set_current_season( [ 'name' => '2025' ] );
        $comp_service_default                 = $this->createStub( Competition_Service::class );
        $comp_service_default->method( 'get_event_by_id' )->willReturn( $season_event_default );

        $handler_default = new Get_Event_Partner_Handler( $comp_service_default, $player_service, $this->event_query_service() );
        $res_default     = $handler_default->handle( new Get_Event_Partner_Query( event_id: 55 ) );
        $this->assertFalse( $res_default->is_error() );
        $this->assertSame( '2025', $res_default->season );

        // When current_season has no 'name', isolates DTO fallback to query season
        $season_event_fallback = new class() extends Event {
            public function set_season( ?string $season = null, bool $force_overwrite = false, bool $strict = false ): void {
                $this->set_current_season( [] );
            }

            public function get_season_by_name( string|int $name ): ?array {
                return [ 'name' => $name ];
            }
        };
        $season_event_fallback->set_id( 55 );
        $season_event_fallback->set_competition_id( 10 );
        $season_event_fallback->set_competition( $competition );
        $season_event_fallback->set_current_season( [] );

        $comp_service_fallback = $this->createStub( Competition_Service::class );
        $comp_service_fallback->method( 'get_event_by_id' )->willReturn( $season_event_fallback );

        $handler_fallback = new Get_Event_Partner_Handler( $comp_service_fallback, $player_service, $this->event_query_service() );
        $res_fallback     = $handler_fallback->handle( new Get_Event_Partner_Query( event_id: 55, season: '2026' ) );
        $this->assertFalse( $res_fallback->is_error() );
        $this->assertArrayNotHasKey( 'name', $season_event_fallback->current_season );
        $this->assertSame( '2026', $res_fallback->season );
    }

    public function test_event_partner_handler_partner_resolution_fallbacks(): void {
        $competition = $this->create_test_competition( 10, [ 22 ] );
        $event_stub  = $this->create_test_event( 22, 10, $competition );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        // 1. Null and zero partner_id -> [ null, null ] without querying player_service
        $player_service_empty = $this->createMock( Player_Service::class );
        $player_service_empty->expects( $this->never() )->method( 'get_player' );

        $handler_empty = new Get_Event_Partner_Handler( $comp_service, $player_service_empty, $this->event_query_service() );

        $res_null = $handler_empty->handle( new Get_Event_Partner_Query( event_id: 22, partner_id: null ) );
        $this->assertFalse( $res_null->is_error() );
        $this->assertNull( $res_null->partner_name );
        $this->assertNull( $res_null->partner_btm );

        $res_zero = $handler_empty->handle( new Get_Event_Partner_Query( event_id: 22, partner_id: 0 ) );
        $this->assertFalse( $res_zero->is_error() );
        $this->assertNull( $res_zero->partner_name );
        $this->assertNull( $res_zero->partner_btm );

        // 2. Player_Not_Found_Exception gracefully caught -> [ null, null ] without error
        $player_service_404 = $this->createMock( Player_Service::class );
        $player_service_404->expects( $this->once() )
            ->method( 'get_player' )
            ->with( 404 )
            ->willThrowException( new Player_Not_Found_Exception( 'Player not found' ) );

        $handler_404 = new Get_Event_Partner_Handler( $comp_service, $player_service_404, $this->event_query_service() );
        $res_404     = $handler_404->handle( new Get_Event_Partner_Query( event_id: 22, partner_id: 404 ) );
        $this->assertFalse( $res_404->is_error() );
        $this->assertNull( $res_404->partner_name );
        $this->assertNull( $res_404->partner_btm );

        // 3. Partner with display_name and btm
        $partner_with_display = Player_Test_Factory::create(
            id: 101,
            display_name: 'Display Name',
            btm: 'BTM12345'
        );

        $player_service_display = $this->createStub( Player_Service::class );
        $player_service_display->method( 'get_player' )->willReturn( $partner_with_display );

        $handler_display = new Get_Event_Partner_Handler( $comp_service, $player_service_display, $this->event_query_service() );
        $res_display     = $handler_display->handle( new Get_Event_Partner_Query( event_id: 22, partner_id: 101 ) );
        $this->assertFalse( $res_display->is_error() );
        $this->assertSame( 'Display Name', $res_display->partner_name );
        $this->assertSame( 'BTM12345', $res_display->partner_btm );

        // 4. Partner with display_name only and null btm
        $partner_without_btm = Player_Test_Factory::create(
            id: 102,
            display_name: 'Display Only',
            btm: null
        );

        $player_service_without_btm = $this->createStub( Player_Service::class );
        $player_service_without_btm->method( 'get_player' )->willReturn( $partner_without_btm );

        $handler_without_btm = new Get_Event_Partner_Handler( $comp_service, $player_service_without_btm, $this->event_query_service() );
        $res_without_btm     = $handler_without_btm->handle( new Get_Event_Partner_Query( event_id: 22, partner_id: 102 ) );
        $this->assertFalse( $res_without_btm->is_error() );
        $this->assertSame( 'Display Only', $res_without_btm->partner_name );
        $this->assertNull( $res_without_btm->partner_btm );

        // 5. Partner with null display_name and null btm
        $partner_null_fields = Player_Test_Factory::create(
            id: 103,
            display_name: null,
            btm: null
        );

        $player_service_null = $this->createStub( Player_Service::class );
        $player_service_null->method( 'get_player' )->willReturn( $partner_null_fields );

        $handler_null = new Get_Event_Partner_Handler( $comp_service, $player_service_null, $this->event_query_service() );
        $res_null     = $handler_null->handle( new Get_Event_Partner_Query( event_id: 22, partner_id: 103 ) );
        $this->assertFalse( $res_null->is_error() );
        $this->assertNull( $res_null->partner_name );
        $this->assertNull( $res_null->partner_btm );
    }

    #[DataProvider( 'partner_gender_matrix_provider' )]
    public function test_event_partner_handler_gender_permutations( ?string $player_gender, string $event_type, string $expected_partner_gender ): void {
        $competition = $this->create_test_competition( 10, [ 22 ] );
        $event_stub  = $this->create_test_event( 22, 10, $competition );
        $event_stub->set_type( $event_type );

        $comp_service   = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );
        $player_service = $this->createStub( Player_Service::class );

        $handler = new Get_Event_Partner_Handler( $comp_service, $player_service, $this->event_query_service() );
        $result  = $handler->handle( new Get_Event_Partner_Query( event_id: 22, gender: $player_gender ) );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $expected_partner_gender, $result->partner_gender );
    }

    public static function partner_gender_matrix_provider(): array {
        return [
            'male in mens doubles'     => [ 'M', 'MD', 'M' ],
            'male in boys doubles'     => [ 'M', 'BD', 'M' ],
            'male in mixed doubles'    => [ 'M', 'XD', 'F' ],
            'male in womens doubles'   => [ 'M', 'WD', 'F' ],
            'male in girls doubles'    => [ 'M', 'GD', 'F' ],
            'male in unclassified'     => [ 'M', '', 'F' ],
            'female in womens doubles' => [ 'F', 'WD', 'F' ],
            'female in girls doubles'  => [ 'F', 'GD', 'F' ],
            'female in mixed doubles'  => [ 'F', 'XD', 'M' ],
            'female in mens doubles'   => [ 'F', 'MD', 'M' ],
            'female in boys doubles'   => [ 'F', 'BD', 'M' ],
            'female in unclassified'   => [ 'F', '', 'M' ],
            'null in womens doubles'   => [ null, 'WD', 'F' ],
            'null in mixed doubles'    => [ null, 'XD', 'M' ],
            'null in mens doubles'     => [ null, 'MD', 'M' ],
        ];
    }

    public function test_event_partner_handler_template_and_metadata_passthrough(): void {
        $competition = $this->create_test_competition( 10, [ 22 ] );
        $event_stub  = $this->create_test_event( 22, 10, $competition );
        $event_stub->set_current_season( [ 'name' => '2025' ] );

        $comp_service   = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );
        $player_service = $this->createStub( Player_Service::class );

        $handler = new Get_Event_Partner_Handler( $comp_service, $player_service, $this->event_query_service() );

        // 1. Default template when template is omitted or empty
        $res_default = $handler->handle( new Get_Event_Partner_Query( event_id: 22 ) );
        $this->assertSame( 'partner-modal', $res_default->template );

        $res_empty = $handler->handle( new Get_Event_Partner_Query( event_id: 22, template: '' ) );
        $this->assertSame( 'partner-modal', $res_empty->template );

        // 2. Custom template prefixed with 'partner-modal-' and metadata passthrough
        $query_custom = new Get_Event_Partner_Query(
            event_id: 22,
            player_id: 15,
            gender: 'M',
            date_end: '2026-08-31',
            modal: 'true',
            partner_id: null,
            tournament_id: 88,
            template: 'tournament'
        );
        $res_custom = $handler->handle( $query_custom );

        $this->assertFalse( $res_custom->is_error() );
        $this->assertSame( 'partner-modal-tournament', $res_custom->template );
        $this->assertSame( 'event', $res_custom->template_type );
        $this->assertSame( 15, $res_custom->player_id );
        $this->assertNull( $res_custom->partner_id );
        $this->assertSame( '2026-08-31', $res_custom->date_end );
        $this->assertSame( 'true', $res_custom->modal );
        $this->assertSame( 88, $res_custom->tournament_id );
        $this->assertSame( $event_stub, $res_custom->event );
    }

    public function test_event_team_matches_handler_success_and_error(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 1 );
        $fixture->method( 'get_league' )->willReturn( null );
        $fixture->method( 'get_title' )->willReturn( 'Match 1' );
        $event_repository = $this->event_repository_with_results( [ 'query_matches' => [ (object) [ 'id' => 1 ] ] ] );
        $fixture_lookup = $this->createStub( \Racketmanager\Domain\Ports\Fixture_Lookup_Interface::class );
        $fixture_lookup->method( 'find_by_id_with_relations' )->willReturn( $fixture );
        $handler = new Get_Event_Team_Matches_Handler( $comp_service, $this->event_query_service( $event_repository, fixture_lookup: $fixture_lookup ) );

        // 1. Missing event id
        $vm_no_event = $handler->handle( new Get_Event_Team_Matches_Query() );
        $this->assertTrue( $vm_no_event->is_error() );
        $this->assertSame( 'no_event_id_supplied', $vm_no_event->error_message );

        // 2. Missing team id
        $event_stub = new Event();
        $event_stub->set_id( 33 );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        $vm_no_team = $handler->handle( new Get_Event_Team_Matches_Query( event_id: 33 ) );
        $this->assertTrue( $vm_no_team->is_error() );
        $this->assertSame( 'no_team_id_supplied', $vm_no_team->error_message );

        // 3. Success path
        $vm_ok = $this->create_event_adapter()->present_team_matches( $handler->handle( new Get_Event_Team_Matches_Query( event_id: 33, team_id: 5, template: 'custom' ) ) );
        $this->assertFalse( $vm_ok->is_error() );
        $this->assertSame( 'team-matches-custom', $vm_ok->template );
        $this->assertSame( 'event', $vm_ok->template_type );
        $this->assertCount( 1, $vm_ok->vars['matches'] );
    }

    public function test_team_order_players_handler_roster_and_age_limits(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $club_service = $this->createStub( Club_Service::class );
        $reg_service  = $this->createStub( Registration_Service::class );
        $settings_service = $this->createStub( Settings_Service::class );

        $handler = new Get_Team_Order_Players_Handler( $comp_service, $club_service, $club_service, $reg_service, $settings_service, $this->event_query_service() );

        // 1. Missing event id
        $vm_no_event = $handler->handle( new Get_Team_Order_Players_Query() );
        $this->assertTrue( $vm_no_event->is_error() );
        $this->assertSame( 'no_event_id_supplied', $vm_no_event->error_message );

        // 2. Missing club id
        $event_stub = new Event();
        $event_stub->set_id( 44 );
        $event_stub->set_type( 'XD' );
        $event_stub->set_age_limit( '45' );
        $event_stub->set_age_offset( '5' );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        $vm_no_club = $handler->handle( new Get_Team_Order_Players_Query( event_id: 44 ) );
        $this->assertTrue( $vm_no_club->is_error() );
        $this->assertSame( 'club_id_not_supplied', $vm_no_club->error_message );

        // 3. Club not found
        $club_service->method( 'get_club' )->willThrowException( new Club_Not_Found_Exception( 'Club not found' ) );
        $vm_club_404 = $handler->handle( new Get_Team_Order_Players_Query( event_id: 44, club_id: 999 ) );
        $this->assertTrue( $vm_club_404->is_error() );
        $this->assertSame( 'club_not_found', $vm_club_404->error_message );

        // 4. Success path with age offset calculation (min_age 45 male, 40 female)
        $club_stub = Club_Test_Factory::create( id: 200 );

        $club_service_ok = $this->createStub( Club_Service::class );
        $club_service_ok->method( 'get_club' )->willReturn( $club_stub );
        $club_service_ok->method( 'can_user_update_as_captain' )->willReturn( true );

        $reg_service->method( 'get_registered_players_list' )->willReturn( [ (object) [ 'id' => 1 ] ] );

        $handler_ok = new Get_Team_Order_Players_Handler( $comp_service, $club_service_ok, $club_service_ok, $reg_service, $settings_service, $this->event_query_service() );
        $vm_ok = $this->create_event_adapter()->present_team_order_players( $handler_ok->handle( new Get_Team_Order_Players_Query( event_id: 44, club_id: 200 ) ) );

        $this->assertFalse( $vm_ok->is_error() );
        $this->assertSame( 'team-players-list', $vm_ok->template );
        $this->assertSame( 'event', $vm_ok->template_type );
        $this->assertTrue( $vm_ok->vars['can_update'] );
        $this->assertArrayHasKey( 'm', $vm_ok->vars['club_players'] );
        $this->assertArrayHasKey( 'f', $vm_ok->vars['club_players'] );
    }

    public function test_team_order_players_handler_with_injected_settings_service(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $club_service = $this->createStub( Club_Service::class );
        $reg_service  = $this->createMock( Registration_Service::class );
        $settings_svc = $this->createMock( Settings_Service::class );
        $settings_svc->expects( $this->once() )
            ->method( 'get_category' )
            ->with( 'rosters', [] )
            ->willReturn( [ 'ageLimitCheck' => 'seniors' ] );

        $competition         = $this->create_test_competition( 1, [ 88 ] );
        $event               = $this->create_test_event( 88, 1, $competition );
        $event->set_name( 'Over 45s' );
        $event->set_type( 'XD' );
        $event->set_age_limit( '45' );
        $event->set_age_offset( '5' );
        $event->set_seasons( [ '2026' => [] ] );
        $event->set_current_season( [ 'name' => '2026' ] );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event );

        $club_stub = Club_Test_Factory::create( id: 50 );
        $club_service->method( 'get_club' )->willReturn( $club_stub );
        $club_service->method( 'can_user_update_as_captain' )->willReturn( true );

        $reg_service->expects( $this->exactly( 2 ) )
            ->method( 'get_registered_players_list' )
            ->willReturnCallback(
                function ( $status, $group, $club_id, $gender, $include_unranked, $max_age, $min_age ) {
                    if ( 'm' === $gender ) {
                          $this->assertSame( 45, $min_age );
                          $this->assertNull( $max_age );
                          return [ (object) [ 'id' => 1 ] ];
                    }
                    if ( 'f' === $gender ) {
                        $this->assertSame( 40, $min_age );
                        $this->assertNull( $max_age );
                        return [ (object) [ 'id' => 2 ] ];
                    }
                    return [];
                }
            );

        $handler = new Get_Team_Order_Players_Handler( $comp_service, $club_service, $club_service, $reg_service, $settings_svc, $this->event_query_service() );
        $vm      = $handler->handle( new Get_Team_Order_Players_Query( event_id: 88, club_id: 50 ) );

        $this->assertFalse( $vm->is_error() );
        $this->assertArrayHasKey( 'club_players', $vm->vars );
        $this->assertCount( 1, $vm->vars['club_players']['m'] );
        $this->assertCount( 1, $vm->vars['club_players']['f'] );
    }

    public function test_partner_query_normalises_string_ids_and_handler_accepts_them(): void {
        $query = Event_Request_Parser::event_partner( [ 'id' => '5', 'partner_id' => '123', 'player_id' => '7', 'tournament_id' => '9' ] );
        $this->assertSame( 123, $query->partner_id );
        $this->assertSame( 7, $query->player_id );
        $this->assertSame( 9, $query->tournament_id );

        $comp_service = $this->createStub( Competition_Service::class );
        $event_stub   = new Event();
        $event_stub->set_id( 5 );
        $event_stub->set_type( 'MD' );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        $partner = Player_Test_Factory::create(
            id: 123,
            display_name: 'Partner Name',
            overrides: [ 'fullname' => 'Partner Name' ]
        );
        $player_service = $this->createMock( Player_Service::class );
        $player_service->expects( $this->once() )->method( 'get_player' )->with( 123 )->willReturn( $partner );

        $handler = new Get_Event_Partner_Handler( $comp_service, $player_service, $this->event_query_service() );
        $vm      = $handler->handle( $query );
        $this->assertFalse( $vm->is_error() );
        $this->assertSame( 'partner-modal', $vm->template );
        $this->assertSame( 123, $this->create_event_adapter()->present_partner( $vm )->vars['partner_id'] );
    }

    #[DataProvider( 'age_limit_provider' )]
    public function test_team_order_players_age_logic( string $age_limit, ?int $exp_max, ?int $exp_min ): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $club_service = $this->createStub( Club_Service::class );
        $reg_service  = $this->createMock( Registration_Service::class );
        $settings_service = $this->createStub( Settings_Service::class );
        $settings_service->method( 'get_category' )->willReturn( [ 'ageLimitCheck' => true ] );

        $event_stub = new Event();
        $event_stub->set_id( 61 );
        $event_stub->set_type( 'BD' );
        $event_stub->set_age_limit( $age_limit );
        $event_stub->set_age_offset( '5' );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        $club_stub = Club_Test_Factory::create( id: 200 );
        $club_service->method( 'get_club' )->willReturn( $club_stub );
        $club_service->method( 'can_user_update_as_captain' )->willReturn( true );

        $reg_service->expects( $this->once() )
            ->method( 'get_registered_players_list' )
            ->with( 'active', null, 200, 'm', true, $exp_max, $exp_min )
            ->willReturn( [] );

        $handler = new Get_Team_Order_Players_Handler( $comp_service, $club_service, $club_service, $reg_service, $settings_service, $this->event_query_service() );
        $vm      = $handler->handle( new Get_Team_Order_Players_Query( event_id: 61, club_id: 200 ) );
        $this->assertFalse( $vm->is_error() );
    }

    public static function age_limit_provider(): array {
        return [
            'junior' => [ '16', 16, null ],
            'senior' => [ '45', null, 45 ],
        ];
    }

    public function test_event_dropdown_handler_success_and_error(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $leagues = [ (object) [ 'id' => 1 ] ];
        $event_repository = $this->event_repository_with_results( [ 'query_leagues' => $leagues ] );
        $handler = new Get_Event_Dropdown_Handler( $comp_service, $this->event_query_service( $event_repository ) );

        $vm_err = $handler->handle( new Get_Event_Dropdown_Query() );
        $this->assertTrue( $vm_err->is_error() );

        $event_stub = new Event();
        $event_stub->set_id( 50 );
        $event_stub->set_seasons( [ [ 'name' => '2024' ], [ 'name' => '2025' ] ] );
        $event_stub->set_current_season( [ 'name' => '2025' ] );
        $this->attach_test_competition( $event_stub );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event_stub );

        $vm_ok = $this->create_event_adapter()->present_dropdown( $handler->handle( new Get_Event_Dropdown_Query( event_id: 50 ) ) );
        $this->assertFalse( $vm_ok->is_error() );
        $this->assertSame( 'dropdown', $vm_ok->template );
        $this->assertSame( 'event', $vm_ok->template_type );
        $this->assertSame( $leagues, $vm_ok->vars['leagues'] );
    }

    public function test_renderer_does_not_write_global_event(): void {
        $inner_renderer = new class() implements View_Renderer_Interface {
            public ?int $observed_event_id = null;
            public function render( string $template_path, object|array $view_model, array $additional_vars = [] ): void {}
            public function render_to_string( string $template_path, object|array $view_model, array $additional_vars = [] ): string {
                $this->observed_event_id = isset( $GLOBALS['event'] ) && is_object( $GLOBALS['event'] ) ? ( $GLOBALS['event']->id ?? null ) : null;
                return 'rendered-output';
            }
            public function template_exists( string $template_path ): bool {
                return true;
            }
        };

        $renderer  = $this->create_renderer( $inner_renderer );
        $event_obj = (object) [ 'id' => 888, 'name' => 'Global Event Test' ];

        // 1. When $event was previously set to another value
        global $event;
        $event = 'previous_event_value';

        $output = $renderer->render( 'event', [ 'event' => $event_obj ] );
        $this->assertSame( 'rendered-output', $output );
        $this->assertNull( $inner_renderer->observed_event_id );
        $this->assertSame( 'previous_event_value', $GLOBALS['event'] );

        // 2. When $event was not previously set
        unset( $GLOBALS['event'] );
        $output_unset = $renderer->render( 'event', [ 'event' => $event_obj ] );
        $this->assertSame( 'rendered-output', $output_unset );
        $this->assertNull( $inner_renderer->observed_event_id );
        $this->assertArrayNotHasKey( 'event', $GLOBALS );
    }

    private function create_test_event( int $id, int $competition_id = 10, ?Competition $competition = null ): Event {
        $event = Event::from_array(
            [
                'id'             => $id,
                'name'           => 'Event ' . $id,
                'competition_id' => $competition && $competition->id ? (int) $competition->id : $competition_id,
                'seasons'        => [ '2026' => [ 'name' => '2026' ] ],
                'type'           => 'MD',
            ],
            $competition
        );
        if ( $competition ) {
            $event->set_competition( $competition );
        }
        $event->set_competition_id( $competition_id );
        $event->set_current_season( [ 'name' => '2026' ] );
        return $event;
    }

    public function test_event_handlers_enforce_allowlist_for_allowed_and_blocked_events(): void {
        $competition   = $this->create_test_competition( 10, [ 101, 102 ] );
        $allowed_event = $this->create_test_event( 101, 10, $competition );
        $blocked_event = $this->create_test_event( 103, 10, $competition );

        $comp_service     = $this->createStub( Competition_Service::class );
        $league_service   = $this->createStub( League_Service::class );
        $club_service     = $this->createStub( Club_Service::class );
        $player_service   = $this->createStub( Player_Service::class );
        $reg_service      = $this->createStub( Registration_Service::class );
        $settings_service = $this->createStub( Settings_Service::class );

        // 1. Get_Event_Handler
        $comp_service->method( 'get_event_by_id' )->willReturnCallback(
            fn( $id ) => 101 === (int) $id ? $allowed_event : $blocked_event
        );
        $event_handler = new Get_Event_Handler( $comp_service, $this->event_query_service() );
        $this->assertFalse( $event_handler->handle( new Get_Event_Query( event_id: 101 ) )->is_error() );
        $err = $event_handler->handle( new Get_Event_Query( event_id: 103 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // 2. Get_Event_Standings_Handler
        $standings_handler = new Get_Event_Standings_Handler( $comp_service, $this->event_query_service() );
        $this->assertFalse( $standings_handler->handle( new Get_Event_Standings_Query( event_id: 101 ) )->is_error() );
        $err = $standings_handler->handle( new Get_Event_Standings_Query( event_id: 103 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // 3. Get_Event_Draw_Handler
        $draw_handler = new Get_Event_Draw_Handler( $comp_service, $league_service, $this->createStub( Fixture_Detail_Service::class ), $this->event_query_service(), $this->league_query_service() );
        $this->assertFalse( $draw_handler->handle( new Get_Event_Draw_Query( event_id: 101 ) )->is_error() );
        $err = $draw_handler->handle( new Get_Event_Draw_Query( event_id: 103 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // 4. Get_Event_Matches_Handler
        $matches_handler = new Get_Event_Matches_Handler( $comp_service, $league_service, $this->event_query_service(), $this->league_query_service() );
        $this->assertFalse( $matches_handler->handle( new Get_Event_Matches_Query( event_id: 101 ) )->is_error() );
        $err = $matches_handler->handle( new Get_Event_Matches_Query( event_id: 103 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // 5. Get_Event_Clubs_Handler
        $clubs_handler = new Get_Event_Clubs_Handler( $comp_service, $club_service, $this->createStub( Player_Stats_Service::class ), $this->event_query_service() );
        $this->assertFalse( $clubs_handler->handle( new Get_Event_Clubs_Query( event_id: 101 ) )->is_error() );
        $err = $clubs_handler->handle( new Get_Event_Clubs_Query( event_id: 103 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // 6. Get_Event_Teams_Handler
        $teams_handler = new Get_Event_Teams_Handler( $comp_service, $this->createStub( Player_Stats_Service::class ), null, $this->event_query_service(), $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class ) );
        $this->assertFalse( $teams_handler->handle( new Get_Event_Teams_Query( event_id: 101 ) )->is_error() );
        $err = $teams_handler->handle( new Get_Event_Teams_Query( event_id: 103 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // 7. Get_Event_Players_Handler
        $players_handler = new Get_Event_Players_Handler(
            $comp_service,
            $player_service,
            $this->createStub( Player_Query_Service::class ),
            $this->createStub( Player_Stats_Service::class ),
            $this->event_query_service()
        );
        $this->assertFalse( $players_handler->handle( new Get_Event_Players_Query( event_id: 101 ) )->is_error() );
        $err = $players_handler->handle( new Get_Event_Players_Query( event_id: 103 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // 8. Get_Event_Partner_Handler
        $partner_handler = new Get_Event_Partner_Handler( $comp_service, $player_service, $this->event_query_service() );
        $this->assertFalse( $partner_handler->handle( new Get_Event_Partner_Query( event_id: 101, player_id: 5 ) )->is_error() );
        $err = $partner_handler->handle( new Get_Event_Partner_Query( event_id: 103, player_id: 5 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // 9. Get_Event_Team_Matches_Handler
        $team_matches_handler = new Get_Event_Team_Matches_Handler( $comp_service, $this->event_query_service() );
        $this->assertFalse( $team_matches_handler->handle( new Get_Event_Team_Matches_Query( event_id: 101, team_id: 2 ) )->is_error() );
        $err = $team_matches_handler->handle( new Get_Event_Team_Matches_Query( event_id: 103, team_id: 2 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // 10. Get_Event_Dropdown_Handler
        $dropdown_handler = new Get_Event_Dropdown_Handler( $comp_service, $this->event_query_service() );
        $this->assertFalse( $dropdown_handler->handle( new Get_Event_Dropdown_Query( event_id: 101 ) )->is_error() );
        $err = $dropdown_handler->handle( new Get_Event_Dropdown_Query( event_id: 103 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // 11. Get_Team_Order_Players_Handler
        $club_stub = Club_Test_Factory::create( id: 50 );
        $club_service->method( 'get_club' )->willReturn( $club_stub );
        $order_handler = new Get_Team_Order_Players_Handler( $comp_service, $club_service, $club_service, $reg_service, $settings_service, $this->event_query_service() );
        $this->assertFalse( $order_handler->handle( new Get_Team_Order_Players_Query( event_id: 101, club_id: 50 ) )->is_error() );
        $err = $order_handler->handle( new Get_Team_Order_Players_Query( event_id: 103, club_id: 50 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );
    }

    public function test_event_allowlist_guard_fails_closed_when_competition_not_found_or_foreign(): void {
        $competition   = $this->create_test_competition( 10, [ 101, 102 ] );
        $foreign_event = $this->create_test_event( 101, 999, $competition );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_event_by_id' )->willReturn( $foreign_event );

        $handler = new Get_Event_Handler( $comp_service, $this->event_query_service() );
        $err     = $handler->handle( new Get_Event_Query( event_id: 101 ) );
        $this->assertTrue( $err->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err->error_message );

        // Competition service throwing not found
        $missing_comp_event = $this->create_test_event( 101, 888 ); // no competition object attached
        $comp_service_missing = $this->createStub( Competition_Service::class );
        $comp_service_missing->method( 'get_event_by_id' )->willReturn( $missing_comp_event );
        $comp_service_missing->method( 'get_by_id' )->willThrowException( new Competition_Not_Found_Exception( 'Competition not found' ) );

        $handler_missing = new Get_Event_Handler( $comp_service_missing, $this->event_query_service() );
        $err_missing     = $handler_missing->handle( new Get_Event_Query( event_id: 101 ) );
        $this->assertTrue( $err_missing->is_error() );
        $this->assertSame( 'event_not_found_for_competition', $err_missing->error_message );
    }

    public function test_event_allowlist_guard_handles_integer_season_without_type_error(): void {
        $competition = $this->create_test_competition( 10, [ 101 ] );
        $event       = $this->create_test_event( 101, 10, $competition );
        // Integer season name simulated from numeric database/JSON payloads
        $event->set_current_season( [ 'name' => 2026 ] );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_event_by_id' )->willReturn( $event );

        $handler = new Get_Event_Handler( $comp_service, $this->event_query_service() );
        $result  = $handler->handle( new Get_Event_Query( event_id: 101, season: '2026' ) );

        $this->assertFalse( $result->is_error() );

        // Direct guard invocation with integer season
        $this->assertTrue( Event_Allowlist_Guard::is_event_allowed( $event, 2026, $comp_service ) );
    }

    public function test_event_query_preserves_routing_metadata_and_rejects_nonscalar_post_ids(): void {
        $from_atts = Event_Request_Parser::event(
            [ 'id' => 10, 'post_id' => 77, 'pagename' => 'x' ]
        );
        $this->assertSame( 77, $from_atts->post_id );
        $this->assertSame( 'x', $from_atts->pagename );

        $from_query_vars = Event_Request_Parser::event(
            [ 'id' => 10 ],
            [ 'pagename' => 'tournament/summer-open/event/mens-singles' ]
        );
        $this->assertSame( 'tournament/summer-open/event/mens-singles', $from_query_vars->pagename );

        $invalid_routing = Event_Request_Parser::event(
            [ 'id' => 10, 'post_id' => [ 77 ], 'pagename' => [ 'invalid' ] ]
        );
        $this->assertSame( '', $invalid_routing->post_id );
        $this->assertSame( '', $invalid_routing->pagename );
    }

    public function test_event_handler_renders_routing_metadata_for_tournament_and_league_events(): void {
        $cases = [
            [
                'type'     => Competition_Type::TOURNAMENT,
                'pagename' => 'tournament/summer-open/event/mens-singles',
            ],
            [
                'type'     => Competition_Type::LEAGUE,
                'pagename' => '/leagues/mens-singles/',
            ],
        ];

        foreach ( $cases as $case ) {
            $competition = $this->create_test_competition( 10, [ 101 ], $case['type'] );
            $competition->apply_current_season(
                [
                    'name'       => '2026',
                    'date_start' => '2026-06-01',
                    'date_end'   => '2026-06-07',
                ],
                new \DateTimeImmutable( '2026-06-01' )
            );
            $event       = $this->create_test_event( 101, 10, $competition );
            $event->set_name( 'Mens Singles' );

            $competition_service = $this->createStub( Competition_Service::class );
            $competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $handler = new Get_Event_Handler( $competition_service, $this->event_query_service() );
            $query   = Event_Request_Parser::event(
                [ 'id' => 101, 'season' => '2026', 'post_id' => 77 ],
                [ 'pagename' => 'tournament/summer-open/event/mens-singles' ]
            );

            $result = $handler->handle( $query );
            $this->assertFalse( $result->is_error() );
            $vm = $this->create_event_adapter()->present_event( $result );
            $this->assertInstanceOf( Event_Header_View_Model::class, $vm->vars['event_header'] );
            $this->assertSame( 77, $vm->vars['event_header']->post_id );
            $this->assertSame( $case['pagename'], $vm->vars['event_header']->pagename );
            $this->assertSame( 'https://example.test/page/77', $vm->vars['event_header']->form_action );

            if ( Competition_Type::TOURNAMENT === $case['type'] ) {
                $renderer = new Shortcode_View_Presenter( $this->create_renderer() );
                $html     = $renderer->render( $vm );
                $this->assertStringContainsString( 'name="page_id" value="77"', $html );
                $this->assertStringContainsString( 'id="pagename" value="tournament/summer-open/event/mens-singles"', $html );
                $this->assertStringContainsString( 'action="https://example.test/page/77"', $html );
            }
        }
    }
}
