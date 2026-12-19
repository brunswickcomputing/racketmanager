<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\League\DTOs\League_Archive_Result;
use Racketmanager\Application\League\DTOs\League_Championship_Result;
use Racketmanager\Application\League\DTOs\League_Crosstable_Result;
use Racketmanager\Application\League\DTOs\League_Last_Five_Result;
use Racketmanager\Application\League\DTOs\League_Match_Dropdown_Result;
use Racketmanager\Application\League\DTOs\League_Matches_Result;
use Racketmanager\Application\League\DTOs\League_Players_Result;
use Racketmanager\Application\League\DTOs\League_Season_Dropdown_Result;
use Racketmanager\Application\League\DTOs\League_Teams_Result;
use Racketmanager\Application\League\Queries\Get_League_Archive_Handler;
use Racketmanager\Application\League\Queries\Get_League_Championship_Handler;
use Racketmanager\Application\League\Queries\Get_League_Crosstable_Handler;
use Racketmanager\Application\League\Queries\Get_League_Last_Five_Handler;
use Racketmanager\Application\League\Queries\Get_League_Match_Dropdown_Handler;
use Racketmanager\Application\League\Queries\Get_League_Matches_Handler;
use Racketmanager\Application\League\Queries\Get_League_Players_Handler;
use Racketmanager\Application\League\Queries\Get_League_Season_Dropdown_Handler;
use Racketmanager\Application\League\Queries\Get_League_Standings_Handler;
use Racketmanager\Application\League\Queries\Get_League_Teams_Handler;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\League_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Fixture_Shortcode_Adapter;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\League_Standings_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

class League_Shortcode_Adapter_Test extends TestCase {
    use \Racketmanager\Tests\Helpers\Creates_Event_Row_Collaborators;
    use \Racketmanager\Tests\Helpers\Creates_League_Query_Service;
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        global $wp;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentional: the shortcode request reads the WordPress $wp global.
        $wp = (object) [ 'query_vars' => [] ];
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_adapter( array $overrides = [] ): League_Shortcode_Adapter {
        return new League_Shortcode_Adapter(
            current_user: $this->create_current_user(),
            fixture_row_handler: $this->default_row_handler(),
            archive_presenter: $overrides['archive_presenter'] ?? new \Racketmanager\Presentation\Presenters\League_Archive_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() ),
            tournament_presenter: $overrides['tournament_presenter'] ?? new \Racketmanager\Presentation\Presenters\Tournament_Presenter(),
            team_details_presenter: $overrides['team_details_presenter'] ?? new \Racketmanager\Presentation\Presenters\Team_Details_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway(), new \Racketmanager\Services\Settings_Service() ),
            player_presenter: $overrides['player_presenter'] ?? new \Racketmanager\Presentation\Presenters\Player_Presenter(),
            fixture_presenter: $overrides['fixture_presenter'] ?? new \Racketmanager\Presentation\Presenters\Fixture_Presenter(
                new \Racketmanager\Services\Fixture\Fixture_Link_Service(),
                new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway(),
                new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' )
            ),
            request: $overrides['request'] ?? new Wp_Http_Request(),
            get_league_standings_handler: $overrides['get_league_standings_handler'] ?? $this->createStub( Get_League_Standings_Handler::class ),
            league_standings_presenter: $overrides['league_standings_presenter'] ?? $this->createStub( League_Standings_Presenter::class ),
            view_presenter: $overrides['view_presenter'] ?? $this->createStub( Shortcode_View_Presenter::class ),
            championship_handler: $overrides['championship_handler'] ?? $this->createStub( Get_League_Championship_Handler::class ),
            archive_handler: $overrides['archive_handler'] ?? $this->createStub( Get_League_Archive_Handler::class ),
            crosstable_handler: $overrides['crosstable_handler'] ?? $this->createStub( Get_League_Crosstable_Handler::class ),
            matches_handler: $overrides['matches_handler'] ?? $this->createStub( Get_League_Matches_Handler::class ),
            teams_handler: $overrides['teams_handler'] ?? $this->createStub( Get_League_Teams_Handler::class ),
            players_handler: $overrides['players_handler'] ?? $this->createStub( Get_League_Players_Handler::class ),
            season_dropdown_handler: $overrides['season_dropdown_handler'] ?? $this->createStub( Get_League_Season_Dropdown_Handler::class ),
            match_dropdown_handler: $overrides['match_dropdown_handler'] ?? $this->createStub( Get_League_Match_Dropdown_Handler::class ),
            last_5_handler: $overrides['last_5_handler'] ?? $this->createStub( Get_League_Last_Five_Handler::class ),
            template_renderer: $overrides['template_renderer'] ?? $this->createStub( Shortcode_Template_Renderer::class ),
            query_vars: $overrides['query_vars'] ?? new \Racketmanager\Infrastructure\Wordpress\Request\Wp_Query_Vars()
        );
    }

    private function create_standings_team_row( array $overrides = [] ): object {
        $defaults = [
            'rank'           => 1,
            'status'         => '',
            'title'          => 'Leigh LTC 1',
            'done_matches'   => 10,
            'won_matches'    => 8,
            'draw_matches'   => 1,
            'lost_matches'   => 1,
            'diff'           => 14,
            'points_plus'    => 25,
            'points_minus'   => 5,
            'table_id'       => 101,
            'points_2_plus'  => 0,
            'points_2_minus' => 0,
            'add_points'     => 0,
        ];

        return (object) array_merge( $defaults, $overrides );
    }

    private function create_standings_league(
        string $title = 'Premier Division',
        array $team_overrides = [],
        array $standings_cols = [ 'rank' => 1, 'status' => 1, 'pld' => 1, 'won' => 1, 'pts' => 1 ]
    ): League {
        $team       = $this->create_standings_team_row( $team_overrides );
        $league_obj = $this->createStub( League::class );
        League_Test_Factory::set_property( $league_obj, 'id', 1 );
        League_Test_Factory::set_property( $league_obj, 'title', $title );
        League_Test_Factory::set_property( $league_obj, 'sport', 'tennis' );
        League_Test_Factory::set_property( $league_obj, 'standings', $standings_cols );
        League_Test_Factory::set_property( $league_obj, 'teams', [ $team ] );

        return $league_obj;
    }

    private function create_standings_adapter( ?League $league_obj = null, ?League_Standings_Presenter $presenter = null ): League_Shortcode_Adapter {
        $league_service = $this->createStub( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league_obj );

        $league_repo = $this->createStub( League_Repository_Interface::class );
        if ( $league_obj && ! empty( $league_obj->teams ) ) {
            $league_repo->method( 'query_league_teams' )->willReturn( $league_obj->teams );
        }

        $handler   = new Get_League_Standings_Handler( $league_service, null, $this->league_query_service( $league_repo ), $this->league_query_service( $league_repo ) );
        $renderer  = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $presenter = $presenter ?? new League_Standings_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );

        return $this->create_adapter(
            [
                'get_league_standings_handler' => $handler,
                'league_standings_presenter'   => $presenter,
            ]
        );
    }

    public function test_show_standings_renders_standings_via_handler_and_presenter(): void {
        $league_obj = $this->create_standings_league( 'Premier Division', [ 'title' => 'Leigh LTC 1' ] );
        $renderer   = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $presenter  = new League_Standings_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );
        $adapter    = $this->create_standings_adapter( $league_obj, $presenter );

        $output = $adapter->show_standings( [ 'league_id' => 1 ] );
        $this->assertStringContainsString( 'Premier Division', $output );
        $this->assertStringContainsString( 'Leigh LTC 1', $output );
        $this->assertStringContainsString( 'Pld', $output );
        $this->assertStringContainsString( 'Pts', $output );
    }

    public function test_show_standings_handles_default_attributes_without_season_or_group(): void {
        $league_obj = $this->create_standings_league(
            'Division 1',
            [
                'title'        => 'Westcliff 1',
                'done_matches' => 4,
                'won_matches'  => 3,
                'draw_matches' => 0,
                'lost_matches' => 1,
                'diff'         => 6,
                'points_plus'  => 12,
                'points_minus' => 4,
                'table_id'     => 102,
            ],
            [ 'pld' => 1, 'pts' => 1 ]
        );

        $adapter = $this->create_standings_adapter( $league_obj );

        // No season, no group
        $output = $adapter->show_standings( [ 'league_id' => 1 ] );
        $this->assertStringContainsString( 'Division 1', $output );
        $this->assertStringContainsString( 'Westcliff 1', $output );
    }

    public function test_present_championship_and_matches_map_league_not_found_code(): void {
        $adapter = $this->create_adapter();
        $code    = \Racketmanager\Application\Common\Query_Error::LEAGUE_NOT_FOUND->value;

        $this->assertSame( 'League not found', $adapter->present_championship( League_Championship_Result::error( $code ) )->error_message );
        $this->assertSame( 'League not found', $adapter->present_matches( League_Matches_Result::error( $code ) )->error_message );
    }

    public function test_dropdown_crosstable_and_last_five_map_error_codes(): void {
        $adapter = $this->create_adapter();
        $code    = static fn( \Racketmanager\Application\Common\Query_Error $e ): string => $e->value;
        $e       = \Racketmanager\Application\Common\Query_Error::class;

        $this->assertSame( 'League not found', $adapter->present_crosstable( \Racketmanager\Application\League\DTOs\League_Crosstable_Result::error( $code( $e::LEAGUE_NOT_FOUND ) ) )->error_message );
        $this->assertSame( 'Season not found', $adapter->present_season_dropdown( \Racketmanager\Application\League\DTOs\League_Season_Dropdown_Result::error( $code( $e::SEASON_NOT_FOUND ) ) )->error_message );
        $this->assertSame( 'Season not found', $adapter->present_match_dropdown( \Racketmanager\Application\League\DTOs\League_Match_Dropdown_Result::error( $code( $e::SEASON_NOT_FOUND ) ) )->error_message );
        $this->assertSame( 'No team ID found', $adapter->present_last_5( \Racketmanager\Application\League\DTOs\League_Last_Five_Result::error( $code( $e::NO_TEAM_ID_FOUND ) ) )->error_message );
    }

    public function test_show_standings_handles_missing_league(): void {
        $adapter = $this->create_standings_adapter( null );

        $output = $adapter->show_standings( [ 'league_id' => 99999 ] );
        $this->assertSame( '', $output );
    }

    public function test_handler_forwarding_methods_render_view_models(): void {
        $view_presenter = $this->createMock( Shortcode_View_Presenter::class );
        $view_presenter->expects( self::exactly( 9 ) )->method( 'render' )->willReturnCallback(
            fn( Shortcode_View_Model $vm ) => '<div class="' . $vm->template . '"></div>'
        );

        $championship_handler    = $this->createStub( Get_League_Championship_Handler::class );
        $archive_handler         = $this->createStub( Get_League_Archive_Handler::class );
        $crosstable_handler      = $this->createStub( Get_League_Crosstable_Handler::class );
        $matches_handler         = $this->createStub( Get_League_Matches_Handler::class );
        $teams_handler           = $this->createStub( Get_League_Teams_Handler::class );
        $players_handler         = $this->createStub( Get_League_Players_Handler::class );
        $season_dropdown_handler = $this->createStub( Get_League_Season_Dropdown_Handler::class );
        $match_dropdown_handler  = $this->createStub( Get_League_Match_Dropdown_Handler::class );
        $last_5_handler          = $this->createStub( Get_League_Last_Five_Handler::class );

        $championship_handler->method( 'handle' )->willReturn( new League_Championship_Result() );
        $archive_handler->method( 'handle' )->willReturn( new League_Archive_Result( league: (object) [ 'sport' => 'tennis' ], event: (object) [ 'id' => 1 ] ) );
        $crosstable_handler->method( 'handle' )->willReturn( new League_Crosstable_Result() );
        $matches_handler->method( 'handle' )->willReturn( new League_Matches_Result() );
        $teams_handler->method( 'handle' )->willReturn( new League_Teams_Result() );
        $players_handler->method( 'handle' )->willReturn( new League_Players_Result() );
        $season_dropdown_handler->method( 'handle' )->willReturn( new League_Season_Dropdown_Result() );
        $match_dropdown_handler->method( 'handle' )->willReturn( new League_Match_Dropdown_Result() );
        $last_5_handler->method( 'handle' )->willReturn( new League_Last_Five_Result() );

        $adapter = $this->create_adapter(
            [
                'view_presenter'          => $view_presenter,
                'championship_handler'    => $championship_handler,
                'archive_handler'         => $archive_handler,
                'crosstable_handler'      => $crosstable_handler,
                'matches_handler'         => $matches_handler,
                'teams_handler'           => $teams_handler,
                'players_handler'         => $players_handler,
                'season_dropdown_handler' => $season_dropdown_handler,
                'match_dropdown_handler'  => $match_dropdown_handler,
                'last_5_handler'          => $last_5_handler,
            ]
        );

        $this->assertSame( '<div class="championship"></div>', $adapter->show_championship( [ 'league_id' => 1 ] ) );
        $this->assertSame( '<div class="archive"></div>', $adapter->show_archive( [ 'league_id' => 1 ] ) );
        $this->assertSame( '<div class="crosstable"></div>', $adapter->show_crosstable( [ 'league_id' => 1 ] ) );
        $this->assertSame( '<div class="matches"></div>', $adapter->show_matches( [ 'league_id' => 1 ] ) );
        $this->assertSame( '<div class="teams-list"></div>', $adapter->show_teams( [ 'league_id' => 1 ] ) );
        $this->assertSame( '<div class="players"></div>', $adapter->show_league_players( [ 'league_id' => 1 ] ) );
        $this->assertSame( '<div class="season-dropdown"></div>', $adapter->show_season_dropdown( [ 'league_id' => 1 ] ) );
        $this->assertSame( '<div class="match-dropdown"></div>', $adapter->show_match_dropdown( [ 'league_id' => 1 ] ) );
        $this->assertSame( '<div class="last-5"></div>', $adapter->show_last_5( [ 'league_id' => 1 ] ) );
    }

    public function test_show_archive_sets_match_day_minus_one_when_match_day_is_zero(): void {
        global $wp, $wp_query;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentional: the archive request reads the WordPress $wp global.
        $wp = new class() {
            public array $query_vars = [ 'match_day' => '0' ];
        };
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentional: the archive request reads the WordPress $wp_query global.
        $wp_query = new class() {
            public array $query_vars = [ 'match_day' => '0' ];
            public function set( string $key, mixed $val ): void {
                $this->query_vars[ $key ] = $val;
            }
            public function get( string $key, mixed $fallback = '' ): mixed {
                return $this->query_vars[ $key ] ?? $fallback;
            }
        };

        $view_presenter  = $this->createStub( Shortcode_View_Presenter::class );
        $view_presenter->method( 'render' )->willReturn( '<div class="archive"></div>' );
        $archive_handler = $this->createMock( Get_League_Archive_Handler::class );
        $archive_handler->expects( self::once() )
            ->method( 'handle' )
            ->with( self::callback( fn( $query ) => '-1' === $query->match_day ) )
            ->willReturn( new League_Archive_Result( league: (object) [ 'sport' => 'tennis' ], event: (object) [ 'id' => 1 ] ) );

        $adapter = $this->create_adapter(
            [
                'view_presenter'  => $view_presenter,
                'archive_handler' => $archive_handler,
            ]
        );

        $output = $adapter->show_archive( [ 'league_id' => 1 ] );
        $this->assertSame( '<div class="archive"></div>', $output );
        $this->assertSame( '-1', get_query_var( 'match_day' ) );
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
