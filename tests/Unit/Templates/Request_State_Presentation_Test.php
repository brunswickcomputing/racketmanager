<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\League\Queries\Get_League_Matches_Handler;
use Racketmanager\Application\League\Queries\Get_League_Matches_Query;
use Racketmanager\Infrastructure\Wordpress\Request\League\League_Request_Parser;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Application\League\Queries\Get_League_Teams_Handler;
use Racketmanager\Application\League\Queries\Get_League_Teams_Query;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\League_Shortcode_Adapter;
use Racketmanager\Application\Login\Queries\Get_Login_Form_Handler;
use Racketmanager\Application\Login\Queries\Get_Login_Form_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Query;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Tournament_Shortcode_Adapter;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Details_DTO;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Matches_List_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Team_Details_Presenter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Presentation\View_Models\Matches_List_View_Model;
use Racketmanager\Presentation\View_Models\Team_Match_Row_View_Model;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Player_Stats_Service;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

class Request_State_Presentation_Test extends TestCase {
    use \Racketmanager\Tests\Helpers\Creates_Event_Row_Collaborators;
    use \Racketmanager\Tests\Helpers\Creates_League_Query_Service;
    use Manages_Wordpress_Globals;

    private Shortcode_Template_Renderer $renderer;

    protected function setUp(): void {
        $this->backup_globals();
        $_GET = [];
        unset( $GLOBALS['wp_query'], $GLOBALS['post'] );
        $this->renderer = new Shortcode_Template_Renderer(
            new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            new Club_Presenter(),
            new Player_Presenter()
        );
    }

    protected function tearDown(): void {
        $this->restore_globals();
    }

    public function test_daily_template_uses_view_model_form_target_without_query_global(): void {
        $presenter = new Matches_List_Presenter(
            new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            new Tournament_Presenter(),
            new Club_Presenter(),
            new Player_Presenter()
        );
        $vm = new Matches_List_View_Model(
            template: 'matches-daily',
            match_date: '2026-10-12',
            post_id: 87,
            form_action: 'https://example.test/daily-filter/'
        );

        $html = $presenter->render( $vm );

        self::assertStringContainsString( 'action="https://example.test/daily-filter/"', $html );
        self::assertStringContainsString( 'name="page_id" value="87"', $html );
    }

    #[DataProvider( 'login_actions' )]
    public function test_login_tab_comes_from_query_not_get( string $action, string $tab ): void {
        $options = $this->createStub( Option_Gateway_Interface::class );
        $options->method( 'get_option' )->willReturnCallback( static fn( $key, $default = null ) => 'users_can_register' === $key ? true : $default ); // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound, WordPress.CodeAnalysis.AssignmentInTernaryCondition.FoundInTernaryCondition
        $handler = new Get_Login_Form_Handler( $options, new Settings_Service( [] ), new \Racketmanager\Infrastructure\Wordpress\Auth\Wp_Redirect_Gateway(), new \Racketmanager\Infrastructure\Wordpress\Options\Option_Service( $options ) );
        $result = $handler->handle( new Get_Login_Form_Query( action: $action ) );
        $_GET['action'] = 'register' === $action ? 'login' : 'register';

        $html = $this->renderer->render( $result->template, $result->vars, $result->template_type );

        self::assertStringContainsString( 'data-tabid="' . $tab . '"', $html );
    }

    public static function login_actions(): array {
        return [ 'register' => [ 'register', 'registration' ], 'login' => [ '', 'login' ], 'unknown' => [ 'unknown', 'login' ] ];
    }

    private function create_league_adapter( ...$args ): League_Shortcode_Adapter {
        $option_gateway = new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway();
        return new League_Shortcode_Adapter(
            current_user: $this->create_current_user(),
            fixture_row_handler: $this->default_row_handler(),
            archive_presenter: $args['archive_presenter'] ?? new \Racketmanager\Presentation\Presenters\League_Archive_Presenter( $option_gateway ),
            tournament_presenter: $args['tournament_presenter'] ?? new Tournament_Presenter( 'd/m/Y' ),
            team_details_presenter: $args['team_details_presenter'] ?? new Team_Details_Presenter( $option_gateway, new Settings_Service( [] ) ),
            player_presenter: $args['player_presenter'] ?? new \Racketmanager\Presentation\Presenters\Player_Presenter(),
            fixture_presenter: $args['fixture_presenter'] ?? new \Racketmanager\Presentation\Presenters\Fixture_Presenter(
                new \Racketmanager\Services\Fixture\Fixture_Link_Service(),
                $option_gateway,
                new \Racketmanager\Services\View\Php_View_Renderer( ( defined( 'RACKETMANAGER_PATH' ) ? RACKETMANAGER_PATH : dirname( __DIR__, 3 ) . '/' ) . 'templates/' )
            ),
            template_renderer: $args['template_renderer'] ?? null,
            request: new Wp_Http_Request()
        );
    }

    public function test_tournament_handler_supplies_selection_form_target(): void {
        $tournament = new Tournament();
        $tournament->set_id( 8 );
        $tournament->set_name( 'Summer Open' );
        $tournament->set_season( '2026' );
        $competition = Competition_Test_Factory::create();
        $competition->set_age_group( 'seniors' );
        $service = $this->createStub( Tournament_Service::class );
        $service->method( 'get_tournament_with_details' )->willReturn( new Tournament_Details_DTO( $tournament, $competition, $this->createStub( Club::class ) ) );
        $service->method( 'get_tournaments' )->willReturn( [ $tournament ] );
        $handler = new Get_Tournament_Handler( $service, $service, new \Racketmanager\Tests\Support\Null_Current_Post() );
        $adapter = new Tournament_Shortcode_Adapter( tournament_presenter: new Tournament_Presenter(), player_presenter: new \Racketmanager\Presentation\Presenters\Player_Presenter(), request: new Wp_Http_Request() );
        $result = $adapter->present_tournament( $handler->handle( new Get_Tournament_Query( tournament: 'Summer Open', post_id: 73 ) ) );

        self::assertSame( 'https://example.test/page/73', $result->vars['form_action'] );
        // A theme can replace the prepared target without the partial rebuilding it.
        $vars = $result->vars;
        $vars['form_action'] = 'https://example.test/tournament-filter/';
        $html = $this->renderer->render( $result->template, $vars, $result->template_type );

        self::assertStringContainsString( 'action="https://example.test/tournament-filter/"', $html );
        self::assertStringContainsString( 'name="page_id" value="73"', $html );
    }

    public function test_league_matches_handler_supplies_selection_form_target(): void {
        $league = $this->league();
        $league->set_num_match_days( 3 );
        $league_query = $this->createStub( League_Query_Service::class );
        $league_query->method( 'get_matches' )->willReturn( [] );
        $league_query->method( 'get_league_teams' )->willReturn( [] );
        $league_query->method( 'set_num_matches' )->willReturn( new \Racketmanager\Application\League\DTOs\League_View_State() );
        $service = $this->createStub( League_Service::class );
        $service->method( 'get_league' )->willReturn( $league );
        $handler = new Get_League_Matches_Handler( $service, $league_query, $league_query, $league_query, new \Racketmanager\Infrastructure\Wordpress\Wp_Current_Post() );
        $adapter = $this->create_league_adapter(
            tournament_presenter: new Tournament_Presenter(),
            template_renderer: $this->renderer
        );
        $query = League_Request_Parser::league_matches( [ 'league_id' => 1, 'template' => '', 'season' => '2026', 'post_id' => 74 ] );
        $result = $adapter->present_matches( $handler->handle( $query ) );

        self::assertSame( 74, $result->vars['post_id'] );
        self::assertSame( 'https://example.test/page/74', $result->vars['form_action'] );
        $vars = $result->vars;
        $vars['form_action'] = 'https://example.test/matches-filter/';
        $html = $this->renderer->render( $result->template, $vars, $result->template_type );

        self::assertStringContainsString( "action='https://example.test/matches-filter/'", $html );
        self::assertStringContainsString( 'name="page_id" value="74"', $html );
    }

    #[DataProvider( 'team_permissions' )]
    public function test_team_handler_prepares_permission_and_calendar( bool $logged_in, bool $admin, ?int $secretary_id, bool $can_edit ): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = $logged_in;
        $GLOBALS['wp_stubs_current_user_can'] = $admin;
        $GLOBALS['wp_stubs_get_current_user_id'] = 41;
        $team = new Team();
        $team->set_id( 12 );
        $team->set_id( 12 );
        $team->set_title( 'Westcliff 1' );
        $secretary = null;
        if ( null !== $secretary_id ) {
            $secretary = Player_Test_Factory::create( id: $secretary_id );
        }
        $details = new Team_Details_DTO( $team, match_secretary: $secretary );
        $league = $this->league();
        $league_query = $this->createStub( League_Query_Service::class );
        $league_query->method( 'get_team_dtls' )->willReturn( (object) [ 'captain' => 'Captain', 'match_day' => '', 'match_time' => '', 'players' => [] ] );
        $league_query->method( 'get_league_team' )->willReturn( (object) [ 'rank' => 1, 'done_matches' => 0, 'points_formatted' => [ 'primary' => '0' ] ] );
        $league_query->method( 'get_matches' )->willReturn( [] );
        $league_query->method( 'get_players' )->willReturn( [] );
        $leagues = $this->createStub( League_Service::class );
        $leagues->method( 'get_league' )->willReturn( $league );
        $teams = $this->createStub( Team_Service::class );
        $teams->method( 'get_team_details' )->willReturn( $details );
        $stats = $this->createStub( Player_Stats_Service::class );
        $stats->method( 'populate_players_stats' )->willReturn( [] );
        $matches = $this->createStub( Tournament_Presenter::class );
        $matches->method( 'present_match_list' )->willReturn( [ new Team_Match_Row_View_Model( home_name: 'Westcliff 1', away_name: 'Leigh 1' ) ] );
        $handler = new Get_League_Teams_Handler(
            $leagues,
            $teams,
            $stats,
            $league_query,
            $league_query,
            $league_query,
            new \Racketmanager\Infrastructure\Wordpress\Wp_Current_User()
        );
        $team_presenter = new Team_Details_Presenter( $this->createStub( Option_Gateway_Interface::class ), new Settings_Service( [] ) );
        $adapter = $this->create_league_adapter(
            tournament_presenter: $matches,
            team_details_presenter: $team_presenter,
            template_renderer: $this->renderer
        );
        $result = $adapter->present_teams( $handler->handle( new Get_League_Teams_Query( league_id: 1, team_id: '12' ) ) );
        $vm = $result->vars['vm'];
        self::assertSame( $can_edit, $vm->user_can_edit_team );
        self::assertSame( 'https://example.test/wp-json/racketmanager/v1/export/calendar?league_id=1&team_id=12&season=2026', $vm->calendar_url );

        // Rendering must not recompute these values from user or domain state.
        $GLOBALS['wp_stubs_current_user_can'] = ! $can_edit;
        $GLOBALS['wp_stubs_is_user_logged_in'] = ! $can_edit;
        $league->set_current_season( [ 'name' => '2027' ] );
        $html = $this->renderer->render( $result->template, $result->vars, $result->template_type );

        self::assertSame( $can_edit, str_contains( $html, 'id="teamEditLink"' ) );
        self::assertStringContainsString( 'href="' . esc_url( $vm->calendar_url ) . '"', $html );
    }

    public static function team_permissions(): array {
        return [
            'guest' => [ false, false, null, false ],
            'manager' => [ true, true, null, true ],
            'secretary' => [ true, false, 41, true ],
            'other member' => [ true, false, 42, false ],
            'no secretary' => [ true, false, null, false ],
        ];
    }

    private function league(): League {
        $league = new League();
        $league->set_id( 1 );
        $league->set_name( 'Division 1' );
        $league->set_current_season( [ 'name' => '2026' ] );
        $league->set_is_championship( false );
        $event = new Event();
        $event->set_id( 5 );
        $event->set_is_box( false );
        $event->set_competition( (object) [ 'type' => 'league', 'is_championship' => false, 'is_team_entry' => true, 'is_player_entry' => false ] );
        $league->set_event( $event );
        return $league;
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
