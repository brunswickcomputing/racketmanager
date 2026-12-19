<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use Racketmanager\Tests\Helpers\Creates_Event_Row_Collaborators;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\DTOs\Competition_Entry_Result;
use Racketmanager\Application\Competition\DTOs\Competitions_List_Result;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Competition\Queries\Get_Competition_Clubs_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Dropdown_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Dropdown_Query;
use Racketmanager\Application\Competition\Queries\Get_Competition_Events_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Overview_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Players_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Teams_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competition_Winners_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competitions_Handler;
use Racketmanager\Application\Competition\Queries\Get_Competitions_Query;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Infrastructure\Wordpress\Request\Competition\Competition_Request_Parser;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Competition_Shortcode_Adapter;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Fixture\Fixture_Relation_Loader;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Query_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Player_Stats_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Tests\Helpers\Club_Test_Factory;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Creates_Competition_Season_Service;
use Racketmanager\Tests\Helpers\Creates_Event_Query_Service;
use Racketmanager\Tests\Helpers\Creates_Test_Container;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;

class Competition_Shortcode_Adapter_Test extends TestCase {
    use Creates_Event_Row_Collaborators;
    use Creates_Competition_Season_Service;
    use Creates_Event_Query_Service;
    use Creates_Test_Container;
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        global $wp;
        $wp = (object) [ 'query_vars' => [] ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function competition_shortcode_presenter(): Competition_Shortcode_Presenter {
        return new Competition_Shortcode_Presenter( new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ), new Club_Presenter(), new Player_Presenter() );
    }

    private function create_template_renderer( ?\Racketmanager\Application\Ports\View_Renderer_Interface $renderer = null ): Shortcode_Template_Renderer {
        return new Shortcode_Template_Renderer(
            $renderer ?? new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            new Club_Presenter(),
            new Player_Presenter()
        );
    }

    private function create_competition_adapter( mixed ...$args ): Competition_Shortcode_Adapter {
        $defaults = [
            'fixture_row_handler' => $this->create_fixture_row_handler(),
            'competition_shortcode_presenter' => $this->competition_shortcode_presenter(),
            'tournament_presenter' => new Tournament_Presenter(),
            'player_presenter' => new Player_Presenter(),
            'request' => new Wp_Http_Request(),
        ];

        return new Competition_Shortcode_Adapter( ...array_merge( $defaults, $args ) );
    }

    public function test_show_competition_renders_competition_via_handler_and_presenter(): void {
        $competition = Competition_Test_Factory::create(
            seasons: Competition_Test_Factory::season_list( '2026', [ 'venue' => 12, 'orderofplay' => [] ] )
        );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $club_service = $this->createStub( Club_Service::class );
        $venue_club   = Club_Test_Factory::create( id: 12, name: 'Venue Club', shortcode: 'VC' );
        $club_service->method( 'get_club' )->willReturn( $venue_club );

        $security       = $this->createStub( \Racketmanager\Application\Ports\Security_Service_Interface::class );
        $settings       = new \Racketmanager\Services\Settings_Service( [] );
        $player_service = $this->createStub( Player_Service::class );
        $handler        = new Get_Competition_Handler( $comp_service, $club_service, $player_service, $security, $settings, $this->competition_season_service() );
        $renderer       = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $presenter      = new Competition_Shortcode_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            club_service: $club_service,
            get_competition_handler: $handler,
            competition_shortcode_presenter: $presenter
        );

        $output = $adapter->show_competition( [ 'competition' => '5' ] );
        $this->assertStringContainsString( 'Summer League', $output );
    }

    public function test_show_competition_handles_missing_venue_club_gracefully(): void {
        $competition = Competition_Test_Factory::create(
            seasons: Competition_Test_Factory::season_list( '2026', [ 'venue' => 999, 'orderofplay' => [] ] )
        );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $club_service = $this->createStub( Club_Service::class );
        $club_service->method( 'get_club' )->willThrowException( new Club_Not_Found_Exception( 'Club not found' ) );

        $security       = $this->createStub( \Racketmanager\Application\Ports\Security_Service_Interface::class );
        $settings       = new \Racketmanager\Services\Settings_Service( [] );
        $player_service = $this->createStub( Player_Service::class );
        $handler        = new Get_Competition_Handler( $comp_service, $club_service, $player_service, $security, $settings, $this->competition_season_service() );
        $renderer       = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $presenter      = new Competition_Shortcode_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            club_service: $club_service,
            get_competition_handler: $handler,
            competition_shortcode_presenter: $presenter
        );

        $output = $adapter->show_competition( [ 'competition' => '5' ] );
        $this->assertStringContainsString( 'Summer League', $output );
    }

    public function test_show_competition_returns_danger_alert_when_not_found(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willThrowException( new Competition_Not_Found_Exception( 'Competition not found' ) );

        $club_service   = $this->createStub( Club_Service::class );
        $player_service = $this->createStub( Player_Service::class );
        $security       = $this->createStub( \Racketmanager\Application\Ports\Security_Service_Interface::class );
        $settings       = new \Racketmanager\Services\Settings_Service( [] );
        $handler        = new Get_Competition_Handler( $comp_service, $club_service, $player_service, $security, $settings, $this->competition_season_service() );
        $renderer       = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $presenter      = new Competition_Shortcode_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            get_competition_handler: $handler,
            competition_shortcode_presenter: $presenter
        );

        $output = $adapter->show_competition( [ 'competition' => '99999' ] );
        $this->assertStringContainsString( 'alert--danger', $output );
        $this->assertStringContainsString( 'Competition not found', $output );
    }

    public function test_show_competitions_renders_competition_list(): void {
        $competition = Competition_Test_Factory::create( id: 1, name: 'Division 1' );
        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_criteria' )->willReturn( [ $competition ] );

        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );
        $tournament_service = $this->createStub( Tournament_Service::class );
        $player_service = $this->createStub( Player_Service::class );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            tournament_service: $tournament_service,
            player_service: $player_service,
            template_renderer: $template_renderer,
            competitions_handler: new Get_Competitions_Handler( $comp_service, $tournament_service, $player_service, $this->createStub( Player_Query_Service::class ) ),
            view_presenter: new Shortcode_View_Presenter( $template_renderer )
        );

        $output = $adapter->show_competitions( [ 'type' => 'league' ] );
        $this->assertStringContainsString( 'Division 1', $output );
    }

    public function test_show_competition_overview_renders_overview(): void {
        $competition = Competition_Test_Factory::create( id: 2, name: 'Premier League', seasons: Competition_Test_Factory::season_list() );

        $dto = new Competition_Overview_DTO(
            (object) [
                'id'          => 2,
                'name'        => 'Premier League',
                'settings'    => '{}',
                'num_events'  => 1,
                'num_teams'   => 6,
                'num_clubs'   => 4,
                'num_players' => 24,
            ]
        );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $comp_service->method( 'get_competition_overview' )->willReturn( $dto );

        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );
        $view_presenter    = new Shortcode_View_Presenter( $template_renderer );
        $overview_handler  = new Get_Competition_Overview_Handler( $comp_service, $comp_service, $this->competition_season_service() );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            template_renderer: $template_renderer,
            overview_handler: $overview_handler,
            view_presenter: $view_presenter
        );

        $output = $adapter->show_competition_overview( [ 'id' => '2', 'season' => '2026' ] );
        $this->assertStringContainsString( 'Overview', $output );
    }

    public function test_show_competition_events_renders_events(): void {
        $competition = Competition_Test_Factory::create( id: 3, name: 'Cup Event', type: Competition_Type::CUP, seasons: Competition_Test_Factory::season_list() );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $comp_service->method( 'get_events_with_details_for_competition' )->willReturn( [] );

        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );
        $view_presenter    = new Shortcode_View_Presenter( $template_renderer );
        $events_handler    = new Get_Competition_Events_Handler( $comp_service, $comp_service, $this->competition_season_service() );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            template_renderer: $template_renderer,
            events_handler: $events_handler,
            view_presenter: $view_presenter
        );

        $output = $adapter->show_competition_events( [ 'id' => '3', 'season' => '2026' ] );
        $this->assertStringContainsString( 'Events', $output );
    }

    public function test_show_competition_teams_renders_teams(): void {
        $competition = Competition_Test_Factory::create( id: 4, name: 'Team League', seasons: Competition_Test_Factory::season_list() );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $comp_service->method( 'get_teams_for_competition' )->willReturn( [] );

        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );
        $view_presenter    = new Shortcode_View_Presenter( $template_renderer );
        $teams_handler     = new Get_Competition_Teams_Handler( $comp_service, $comp_service, $this->competition_season_service() );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            template_renderer: $template_renderer,
            teams_handler: $teams_handler,
            view_presenter: $view_presenter
        );

        $output = $adapter->show_competition_teams( [ 'id' => '4', 'season' => '2026' ] );
        $this->assertStringContainsString( 'Teams', $output );
    }

    public function test_show_competition_clubs_renders_clubs(): void {
        $competition = Competition_Test_Factory::create( name: 'Club League', seasons: Competition_Test_Factory::season_list() );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $comp_service->method( 'get_club_details_for_competition' )->willReturn( [] );

        $club_service      = $this->createStub( Club_Service::class );
        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );
        $view_presenter    = new Shortcode_View_Presenter( $template_renderer );
        $clubs_handler     = new Get_Competition_Clubs_Handler( $comp_service, $comp_service, $comp_service, $club_service, $this->createStub( Player_Stats_Service::class ), $this->competition_season_service() );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            club_service: $club_service,
            template_renderer: $template_renderer,
            clubs_handler: $clubs_handler,
            view_presenter: $view_presenter
        );

        $output = $adapter->show_competition_clubs( [ 'id' => '5', 'season' => '2026' ] );
        $this->assertStringContainsString( 'Clubs', $output );
    }

    public function test_show_competition_clubs_single_club_detail(): void {
        $competition = Competition_Test_Factory::create( name: 'Club League', seasons: Competition_Test_Factory::season_list() );

        $fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
        $relation_loader    = new Fixture_Relation_Loader( $this->createStub( League_Repository_Interface::class ) );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );

        $club_service = $this->createStub( Club_Service::class );
        $club         = Club_Test_Factory::create( id: 10, name: 'Westcliff Club', shortcode: 'WST' );
        $club_service->method( 'get_club' )->willReturn( $club );
        $club_service->method( 'get_club_by_shortcode' )->willReturn( $club );

        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );
        $view_presenter    = new Shortcode_View_Presenter( $template_renderer );
        $clubs_handler     = new Get_Competition_Clubs_Handler( $comp_service, $comp_service, $comp_service, $club_service, $this->createStub( Player_Stats_Service::class ), $this->competition_season_service() );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            club_service: $club_service,
            template_renderer: $template_renderer,
            clubs_handler: $clubs_handler,
            view_presenter: $view_presenter
        );

        $output = $adapter->show_competition_clubs( [ 'id' => '5', 'clubs' => 'WST', 'season' => '2026' ] );
        $this->assertStringContainsString( 'Results', $output );
        $this->assertStringContainsString( 'Teams', $output );
        $this->assertStringNotContainsString( 'alert--danger', $output );
    }

    public function test_competition_clubs_handler_decorates_nonempty_players(): void {
        $competition = Competition_Test_Factory::create(
            id: 5,
            seasons: Competition_Test_Factory::season_map( '2026' ),
            current_season: [ 'name' => '2026' ]
        );

        [ $low, $high, $stats ] = $this->build_stat_players( $competition, '2026', 'competition' );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $comp_service->method( 'get_players_for_competition_query' )->willReturn( [ $low, $high ] );
        $club_service = $this->createStub( Club_Service::class );
        $club         = Club_Test_Factory::create( id: 10, name: 'Westcliff Club', shortcode: 'WST' );
        $club_service->method( 'get_club_by_shortcode' )->willReturn( $club );

        $handler = new Get_Competition_Clubs_Handler( $comp_service, $comp_service, $comp_service, $club_service, $stats, $this->competition_season_service() );
        $result  = $handler->handle( new \Racketmanager\Application\Competition\Queries\Get_Competition_Clubs_Query( competition_id: 5, club_identifier: 'WST', season: 2026 ) );

        $this->assertFalse( $result->is_error() );
        $this->assert_decorated_and_sorted( $low, $high, $result->competition_club->players );
    }

    /**
     * Build two players (low wins first) and a real stats service over a mocked query service.
     *
     * @return array{0: Player, 1: Player, 2: Player_Stats_Service, 3: \PHPUnit\Framework\MockObject\MockObject}
     */
    private function build_stat_players( object $grouping, string $season, string $source ): array {
        $low  = Player_Test_Factory::create( id: 31, overrides: [ 'statistics' => [ 's' => [ 'played' => [ 'winner' => 1, 'loser' => 2 ] ] ] ] );
        $high = Player_Test_Factory::create( id: 32, overrides: [ 'statistics' => [ 's' => [ 'played' => [ 'winner' => 4, 'loser' => 0 ] ] ] ] );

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

    public function test_show_competition_players_renders_players(): void {
        $competition = Competition_Test_Factory::create( id: 6, name: 'Player League', seasons: Competition_Test_Factory::season_list() );

        $comp_service   = $this->createStub( Competition_Service::class );
        $player_service = $this->createStub( Player_Service::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $player_service->method( 'get_players_for_competition' )->willReturn( [] );

        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );
        $view_presenter    = new Shortcode_View_Presenter( $template_renderer );
        $players_handler   = new Get_Competition_Players_Handler(
            $comp_service,
            $player_service,
            $this->createStub( Player_Query_Service::class ),
            $this->createStub( Player_Stats_Service::class ),
            $this->competition_season_service()
        );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            player_service: $player_service,
            template_renderer: $template_renderer,
            players_handler: $players_handler,
            view_presenter: $view_presenter
        );

        $output = $adapter->show_competition_players( [ 'id' => '6', 'season' => '2026' ] );
        $this->assertStringContainsString( 'Players', $output );
    }

    public function test_show_competition_winners_renders_winners(): void {
        $competition = Competition_Test_Factory::create( id: 7, name: 'Championship', seasons: Competition_Test_Factory::season_list() );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $comp_service->method( 'get_winners_for_competition' )->willReturn( [] );

        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );
        $view_presenter    = new Shortcode_View_Presenter( $template_renderer );
        $winners_handler   = new Get_Competition_Winners_Handler( $comp_service, $comp_service, $this->competition_season_service() );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            template_renderer: $template_renderer,
            winners_handler: $winners_handler,
            view_presenter: $view_presenter
        );

        $output = $adapter->show_competition_winners( [ 'id' => '7', 'season' => '2026' ] );
        $this->assertStringContainsString( 'Winners', $output );
    }

    public function test_winners_and_overview_without_a_current_season_show_alerts(): void {
        $competition = Competition_Test_Factory::create( id: 7, name: 'No Season League' );
        $service     = $this->createMock( Competition_Service::class );
        $service->method( 'get_by_id' )->willReturn( $competition );
        $service->expects( $this->never() )->method( 'get_winners_for_competition' );
        $service->expects( $this->never() )->method( 'get_competition_overview' );
        $renderer = $this->create_template_renderer();
        $adapter  = $this->create_competition_adapter(
            template_renderer: $renderer,
            winners_handler: new Get_Competition_Winners_Handler( $service, $service, $this->competition_season_service() ),
            overview_handler: new Get_Competition_Overview_Handler( $service, $service, $this->competition_season_service() ),
            view_presenter: new Shortcode_View_Presenter( $renderer )
        );

        $this->assertStringContainsString( 'Season not found', $adapter->show_competition_winners( [ 'id' => '7' ] ) );
        $this->assertStringContainsString( 'Season not found', $adapter->show_competition_overview( [ 'id' => '7' ] ) );
    }

    public function test_non_admin_club_selection_passes_null_for_unspecified_club(): void {
        $GLOBALS['wp_stubs_current_user_can'] = false;
        $competition = Competition_Test_Factory::create( id: 7 );

        $plugin = $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class );
        $plugin->method( 'get_options' )->willReturn( [ 'entry_level' => 'captain' ] );
        $player_service = $this->createMock( Player_Service::class );
        $player_service->expects( $this->once() )->method( 'find_all_associated_clubs' )
            ->with( 1, 'captain', null )->willReturn( [ (object) [ 'shortcode' => 'WST' ] ] );
        $adapter = $this->create_competition_adapter(
            player_service: $player_service,
            option_service: $plugin,
            club_entry_selection: new Club_Entry_Selection_Service( $this->createStub( Club_Service::class ), $player_service )
        );

        $this->assertCount( 1, $adapter->club_selection_available( $competition ) );
    }

    public function test_show_dropdown_renders_dropdown(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_events_for_competition' )->willReturn( [ (object) [ 'id' => 11, 'name' => 'Singles' ] ] );

        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            template_renderer: $template_renderer,
            dropdown_handler: new Get_Competition_Dropdown_Handler( $comp_service, $comp_service ),
            view_presenter: new Shortcode_View_Presenter( $template_renderer )
        );

        $output = $adapter->show_dropdown( [ 'id' => '8' ] );
        $this->assertStringContainsString( '<select', $output );
        $this->assertStringContainsString( 'Singles', $output );
        $this->assertSame( 8, Competition_Request_Parser::competition_dropdown( [ 'id' => '8' ] )->competition_id );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'entry_types_with_match_days' )]
    public function test_present_entry_supplies_match_days_for_cup_and_league( string $type ): void {
        $renderer = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $adapter  = $this->create_competition_adapter( template_renderer: $this->create_template_renderer( $renderer ) );

        $vm = $adapter->present_entry(
            new Competition_Entry_Result(
                type: $type,
                competition: new \stdClass(),
                club: new \stdClass(),
                season: '2026'
            )
        );

        $this->assertSame( \Racketmanager\Infrastructure\Wordpress\Messages\Match_Day_Lookup::all(), $vm->vars['match_days'] );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function entry_types_with_match_days(): array {
        return [
            'cup'    => [ 'cup' ],
            'league' => [ 'league' ],
        ];
    }

    public function test_show_competition_entry_requires_login(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = false;
        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );

        $adapter = $this->create_competition_adapter(
            template_renderer: $template_renderer
        );

        $output = $adapter->show_competition_entry( [] );
        $this->assertStringContainsString( 'alert--danger', $output );
        $this->assertStringContainsString( 'You need to be logged in to enter', $output );
        unset( $GLOBALS['wp_stubs_is_user_logged_in'] );
    }

    public function test_show_competition_players_single_player_detail(): void {
        $competition = Competition_Test_Factory::create( id: 6, name: 'Player League', seasons: Competition_Test_Factory::season_list() );

        $comp_service   = $this->createStub( Competition_Service::class );
        $player_service = $this->createStub( Player_Service::class );
        $player         = Player_Test_Factory::create_sparse(
            [
                'id'           => 42,
                'display_name' => 'Jane Doe',
                'firstname'    => 'Jane',
                'surname'      => 'Doe',
                'user_login'   => 'jdoe',
            ]
        );
        $player_query_service = $this->createStub( Player_Query_Service::class );
        $player_query_service->method( 'get_matches' )->willReturn( [] );
        $player_query_service->method( 'get_competitions' )->willReturn( [] );

        $player_stats_service = $this->createStub( Player_Stats_Service::class );
        $player_stats_service->method( 'get_stats' )->willReturn( [] );
        $player_stats_service->method( 'get_career_stats' )->willReturn( [] );

        $comp_service->method( 'get_by_id' )->willReturn( $competition );
        $player_service->method( 'get_player' )->willReturn( $player );
        $player_service->method( 'get_player_by_name' )->willReturn( $player );

        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );
        $view_presenter    = new Shortcode_View_Presenter( $template_renderer );
        $players_handler   = new Get_Competition_Players_Handler( $comp_service, $player_service, $player_query_service, $player_stats_service, $this->competition_season_service() );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            player_service: $player_service,
            template_renderer: $template_renderer,
            players_handler: $players_handler,
            view_presenter: $view_presenter
        );

        $output = $adapter->show_competition_players( [ 'id' => '6', 'players' => '42', 'season' => '2026' ] );
        $this->assertStringContainsString( 'Jane Doe', $output );
        $this->assertStringNotContainsString( 'alert--danger', $output );
        $this->assertSame( [], $competition->player->matches );
        $this->assertSame( [], $competition->player->stats );
    }

    public function test_get_competitions_handler_reads_user_competitions_from_query_service(): void {
        $competition_service = $this->createStub( Competition_Service::class );
        $competition_service->method( 'get_by_criteria' )->willReturn( [] );
        $tournament_service = $this->createStub( Tournament_Service::class );
        $player_service = $this->createStub( Player_Service::class );
        $player = Player_Test_Factory::create( id: 42 );
        $player_service->method( 'get_player' )->willReturn( $player );
        $query_service = $this->createMock( Player_Query_Service::class );
        $player_competition = (object) [ 'name' => 'Player League', 'season' => '2026', 'current_season' => [ 'name' => '2026' ] ];
        $query_service->expects( $this->once() )
            ->method( 'get_competitions' )
            ->with( $player, [ 'type' => 'league' ] )
            ->willReturn( [ $player_competition ] );

        $handler = new Get_Competitions_Handler( $competition_service, $tournament_service, $player_service, $query_service );
        $result = $handler->handle( new Get_Competitions_Query( type: 'league', user_id: 42 ) );

        $this->assertSame( [ $player_competition ], $result->user_competitions );
    }

    public function test_show_competition_entry_missing_competition_returns_alert(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        global $wp;
        $wp->query_vars['competition_name'] = 'Unknown League';
        $wp->query_vars['competition_type'] = 'league';

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willThrowException( new Competition_Not_Found_Exception( 'Competition not found' ) );

        $renderer          = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $template_renderer = $this->create_template_renderer( $renderer );
        $club_service      = $this->createStub( Club_Service::class );
        $player_service    = $this->createStub( Player_Service::class );

        $adapter = $this->create_competition_adapter(
            competition_service: $comp_service,
            club_service: $club_service,
            team_service: $this->createStub( Team_Service::class ),
            player_service: $player_service,
            tournament_service: $this->createStub( Tournament_Service::class ),
            finance_service: $this->createStub( Finance_Service::class ),
            registration_service: $this->createStub( Registration_Service::class ),
            competition_entry_service: $this->createStub( Competition_Entry_Service::class ),
            template_renderer: $template_renderer,
            club_entry_selection: new Club_Entry_Selection_Service( $club_service, $player_service ),
            competition_shortcode_presenter: $this->competition_shortcode_presenter(),
            tournament_presenter: new Tournament_Presenter(),
            event_query_service: $this->event_query_service()
        );

        $output = $adapter->show_competition_entry( [] );
        $this->assertStringContainsString( 'Competition not found', $output );
        unset( $GLOBALS['wp_stubs_is_user_logged_in'] );
    }

    public function test_competitions_query_preserves_attributes_and_legacy_fallbacks(): void {
        $from_atts = Competition_Request_Parser::competitions( [ 'type' => 'cup', 'age_group' => 'junior' ], [ 'type' => 'league' ] );
        $this->assertSame( 'cup', $from_atts->type );
        $this->assertSame( 'junior', $from_atts->age_group );
        $from_url = Competition_Request_Parser::competitions( [], [ 'type' => 'league', 'age_group' => 'senior' ], [ 'competition_type' => 'cup', 'type' => '<b>cup</b>' ] );
        $this->assertSame( 'cup', $from_url->type );
        $this->assertSame( 'senior', $from_url->age_group );
    }

    public function test_competition_shortcode_presenter_header_date_boundaries(): void {
        $renderer  = $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class );
        $presenter = new Competition_Shortcode_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );

        $competition = (object) [
            'id'             => 10,
            'name'           => 'Summer League 2026',
            'type'           => 'league',
            'current_season' => [ 'name' => '2026' ],
        ];

        // 1. Valid range
        $season_valid = [
            'name'       => '2026',
            'date_start' => '2026-05-01',
            'date_end'   => '2026-08-31',
        ];
        $vm_valid = $presenter->present_header( $competition, $season_valid, '2026', [], '', '', 'd/m/Y' );
        $this->assertTrue( $vm_valid->has_date_range );
        $this->assertSame( '01/05/2026', $vm_valid->date_start_display );
        $this->assertSame( '31/08/2026', $vm_valid->date_end_display );

        // 2. Partial dates: missing end date
        $season_partial = [
            'name'       => '2026',
            'date_start' => '2026-05-01',
            'date_end'   => null,
        ];
        $vm_partial = $presenter->present_header( $competition, $season_partial, '2026', [], '', '', 'd/m/Y' );
        $this->assertFalse( $vm_partial->has_date_range );
        $this->assertNull( $vm_partial->date_start_display );
        $this->assertNull( $vm_partial->date_end_display );

        // 3. Reversed dates
        $season_reversed = [
            'name'       => '2026',
            'date_start' => '2026-09-01',
            'date_end'   => '2026-05-01',
        ];
        $vm_reversed = $presenter->present_header( $competition, $season_reversed, '2026', [], '', '', 'd/m/Y' );
        $this->assertTrue( $vm_reversed->has_date_range );
        $this->assertSame( '01/09/2026', $vm_reversed->date_start_display );
        $this->assertSame( '01/05/2026', $vm_reversed->date_end_display );

        // 4. Empty / zero dates
        $season_empty = [
            'name'       => '2026',
            'date_start' => '0000-00-00',
            'date_end'   => '',
        ];
        $vm_empty = $presenter->present_header( $competition, $season_empty, '2026', [], '', '', 'd/m/Y' );
        $this->assertFalse( $vm_empty->has_date_range );
        $this->assertNull( $vm_empty->date_start_display );
        $this->assertNull( $vm_empty->date_end_display );

        // 5. DateTimeInterface dates (valid and reversed)
        $season_datetime = [
            'name'       => '2026',
            'date_start' => new \DateTimeImmutable( '2026-05-01' ),
            'date_end'   => new \DateTimeImmutable( '2026-08-31' ),
        ];
        $vm_dt = $presenter->present_header( $competition, $season_datetime, '2026', [], '', '', 'd/m/Y' );
        $this->assertTrue( $vm_dt->has_date_range );
        $this->assertSame( '01/05/2026', $vm_dt->date_start_display );
        $this->assertSame( '31/08/2026', $vm_dt->date_end_display );

        $season_dt_reversed = [
            'name'       => '2026',
            'date_start' => new \DateTime( '2026-09-01' ),
            'date_end'   => new \DateTime( '2026-05-01' ),
        ];
        $vm_dt_rev = $presenter->present_header( $competition, $season_dt_reversed, '2026', [], '', '', 'd/m/Y' );
        $this->assertTrue( $vm_dt_rev->has_date_range );
        $this->assertSame( '01/09/2026', $vm_dt_rev->date_start_display );
        $this->assertSame( '01/05/2026', $vm_dt_rev->date_end_display );
    }

    public function test_competition_shortcode_presenter_event_header_date_boundaries(): void {
        $renderer  = $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class );
        $presenter = new Competition_Shortcode_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );

        $build_event = static fn( mixed $start, mixed $end ) => (object) [
            'name'        => 'Premier Division',
            'competition' => (object) [
                'type'           => 'league',
                'current_season' => [
                    'name'       => '2026',
                    'date_start' => $start,
                    'date_end'   => $end,
                ],
            ],
        ];

        // 1. Integer dates (e.g. timestamp or numeric year)
        $event_int = $build_event( 20260501, 20260831 );
        $vm_int    = $presenter->present_event_header( event: $event_int, date_format: 'Y-m-d' );
        $this->assertTrue( $vm_int->has_date_range );
        $this->assertSame( '2026-05-01', $vm_int->date_start_display );
        $this->assertSame( '2026-08-31', $vm_int->date_end_display );

        // 2. DateTime strings (Y-m-d H:i:s fallback)
        $event_dt_str = $build_event( '2026-05-01 10:00:00', '2026-08-31 18:00:00' );
        $vm_dt_str    = $presenter->present_event_header( event: $event_dt_str, date_format: 'd/m/Y' );
        $this->assertTrue( $vm_dt_str->has_date_range );
        $this->assertSame( '01/05/2026', $vm_dt_str->date_start_display );
        $this->assertSame( '31/08/2026', $vm_dt_str->date_end_display );

        // 3. Reversed dates
        $event_rev = $build_event( '2026-09-01', '2026-05-01' );
        $vm_rev    = $presenter->present_event_header( event: $event_rev, date_format: 'd/m/Y' );
        $this->assertTrue( $vm_rev->has_date_range );
        $this->assertSame( '01/09/2026', $vm_rev->date_start_display );
        $this->assertSame( '01/05/2026', $vm_rev->date_end_display );

        // 4. DateTimeInterface instances
        $event_dt = $build_event( new \DateTimeImmutable( '2026-05-01' ), new \DateTime( '2026-08-31' ) );
        $vm_dt    = $presenter->present_event_header( event: $event_dt, date_format: 'd/m/Y' );
        $this->assertTrue( $vm_dt->has_date_range );
        $this->assertSame( '01/05/2026', $vm_dt->date_start_display );
        $this->assertSame( '31/08/2026', $vm_dt->date_end_display );
    }

    public function test_club_match_and_result_groups_assemble_rows_without_membership_lookup(): void {
        $fixture = new \Racketmanager\Domain\Fixture\Fixture();
        $fixture->set_home_team( '10' );
        $fixture->set_away_team( '20' );

        $clubs = $this->createMock( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class );
        $clubs->expects( self::never() )->method( 'is_player_in_club' );

        $presenter = $this->createMock( Tournament_Presenter::class );
        $presenter->method( 'is_tournament_competition' )->willReturn( false );
        $presenter->expects( self::exactly( 2 ) )
            ->method( 'present_match_group' )
            ->with(
                '2026-01-01',
                self::callback(
                    static function ( array $matches ) use ( $fixture ): bool {
                        return 1 === count( $matches )
                            && $matches[0] instanceof \Racketmanager\Presentation\Presenters\Fixture_Presentation_Adapter
                            && $fixture === $matches[0]->fixture;
                    }
                ),
                false,
                [ 'current_club' => 10, 'show_header' => true, 'by_date' => true ]
            )
            ->willReturnCallback(
                static fn( string $key ): \Racketmanager\Presentation\View_Models\Team_Matches_Group_View_Model => new \Racketmanager\Presentation\View_Models\Team_Matches_Group_View_Model( key: $key, header: '' )
            );

        $club    = (object) [
            'id'      => 10,
            'matches' => [ '2026-01-01' => [ $fixture ] ],
            'results' => [ '2026-01-01' => [ $fixture ] ],
        ];
        $competition_presenter = $this->createStub( Competition_Shortcode_Presenter::class );
        $competition_presenter->method( 'present_competition_club_detail_links' )->willReturn(
            [ 'club_url' => '', 'team_links' => [], 'player_links' => [] ]
        );
        $adapter = $this->create_competition_adapter(
            competition_shortcode_presenter: $competition_presenter,
            tournament_presenter: $presenter,
            fixture_row_handler: $this->create_fixture_row_handler( $clubs )
        );

        $adapter->present_clubs( new \Racketmanager\Application\Competition\DTOs\Competition_Clubs_Result( competition: Competition_Test_Factory::create(), competition_club: $club ) );
    }

    public function test_present_entry_maps_placeholder_team_name_and_preserves_real_team_name(): void {
        $adapter          = $this->create_competition_adapter();
        $placeholder_team = (object) [
            'team_id' => 0,
            'name'    => 'new_team',
        ];
        $real_team        = (object) [
            'team_id' => 5,
            'name'    => 'clubs',
        ];
        $event            = (object) [
            'id'          => 1,
            'event_teams' => [ $placeholder_team, $real_team ],
        ];
        $competition      = Competition_Test_Factory::create( name: 'Premier League' );
        $club             = Club_Test_Factory::create( id: 10, name: 'Main Club', shortcode: 'MC' );
        $result           = new Competition_Entry_Result(
            template: 'entry-league',
            type: 'league',
            competition: $competition,
            club: $club,
            events: [ $event ],
        );

        $vm = $adapter->present_entry( $result );

        $this->assertSame( 'New team', $placeholder_team->name );
        $this->assertSame( 'clubs', $real_team->name );
        $this->assertSame( [ $event ], $vm->vars['events'] );
    }

    public function test_present_competitions_maps_type_label(): void {
        $adapter = $this->create_competition_adapter();

        $result_leagues = new Competitions_List_Result(
            template: 'competitions-list',
            type: 'leagues',
            competition_type: 'league',
            competitions: [],
            user_competitions: []
        );
        $vm_leagues     = $adapter->present_competitions( $result_leagues );
        $this->assertSame( 'Leagues', $vm_leagues->vars['type'] );

        $result_cups = new Competitions_List_Result(
            template: 'competitions-list',
            type: 'cups',
            competition_type: 'cup',
            competitions: [],
            user_competitions: []
        );
        $vm_cups     = $adapter->present_competitions( $result_cups );
        $this->assertSame( 'Cups', $vm_cups->vars['type'] );

        $result_tournaments = new Competitions_List_Result(
            template: 'competitions-list',
            type: 'tournaments',
            competition_type: 'tournament',
            competitions: [],
            user_competitions: []
        );
        $vm_tournaments     = $adapter->present_competitions( $result_tournaments );
        $this->assertSame( 'Tournaments', $vm_tournaments->vars['type'] );

        $result_competitions = new Competitions_List_Result(
            template: 'competitions-list',
            type: 'competitions',
            competition_type: 'all',
            competitions: [],
            user_competitions: []
        );
        $vm_competitions     = $adapter->present_competitions( $result_competitions );
        $this->assertSame( 'Competitions', $vm_competitions->vars['type'] );
    }
}
