<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Ajax;

use ArgumentCountError;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Commands\Submit_Cup_Entry_Handler;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Application\Competition\Commands\Submit_Club_Entry_Authorizer;
use Racketmanager\Application\Competition\Commands\Submit_League_Entry_Handler;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Application\General\DTOs\Alert_Result;
use Racketmanager\Application\General\DTOs\Player_Search_Result;
use Racketmanager\Application\General\Queries\Get_Alert_Handler;
use Racketmanager\Application\General\Queries\Get_Alert_Query;
use Racketmanager\Application\General\Queries\Get_Player_Search_Handler;
use Racketmanager\Application\General\Queries\Get_Player_Search_Query;
use Racketmanager\Application\Player\Commands\Update_Player_Command;
use Racketmanager\Application\Player\Commands\Update_Player_Handler;
use Racketmanager\Application\Player\Queries\Get_Player_Details_Handler;
use Racketmanager\Application\Player\Queries\Get_Player_Details_Query;
use Racketmanager\Application\Player\Queries\Search_Players_Handler;
use Racketmanager\Application\Player\Queries\Search_Players_Query;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\DTO\Club\Club_Player_DTO;
use Racketmanager\Domain\DTO\Team\Team_Fixture_Settings_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Rubber;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Registration_Not_Found_Exception;
use Racketmanager\Application\Competition\DTO\Cup_Entry_Request_DTO;
use Racketmanager\Application\Competition\DTO\League_Entry_Request_DTO;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Request_Guard;
use Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Controller;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use ReflectionMethod;

#[AllowMockObjectsWithoutExpectations]
class Frontend_Ajax_Adapter_Test extends TestCase {
    use \Racketmanager\Tests\Helpers\Creates_Event_Row_Collaborators;

    private Stub|Security_Service_Interface $security_service;
    private Competition_Service|MockObject|Stub $competition_service;
    private Competition_Entry_Service|MockObject|Stub $competition_entry_service;
    private Team_Service|MockObject|Stub $team_service;
    private Player_Service|MockObject|Stub $player_service;
    private Registration_Service|MockObject|Stub $registration_service;
    private Club_Service|MockObject|Stub $club_service;
    private Tournament_Service|MockObject|Stub $tournament_service;
    private Fixture_Repository_Interface|MockObject|Stub $fixture_repository;
    private Rubber_Repository_Interface|MockObject|Stub $rubber_repository;
    private Frontend_Ajax_Adapter $adapter;
    /** @var array<int, Team> teams the Validator can find by id. */
    private array $validator_teams = [];
    /** @var array<int, Event> events the Validator can find by id. */
    private array $validator_events = [];
    private Team_Repository_Interface $team_repository;
    private Event_Repository_Interface $event_repository;
    private Player_Repository_Interface $player_repository;

    protected function setUp(): void {
        parent::setUp();
        $this->validator_teams  = [];
        $this->validator_events = [];
        $this->install_validator_container();
        $this->security_service          = $this->createStub( Security_Service_Interface::class );
        $this->security_service->method( 'get_current_user_id' )->willReturn( 7 );
        $this->competition_service       = $this->createStub( Competition_Service::class );
        $this->competition_entry_service = $this->createStub( Competition_Entry_Service::class );
        $this->team_service              = $this->createStub( Team_Service::class );
        $this->player_service            = $this->createStub( Player_Service::class );
        $this->registration_service      = $this->createStub( Registration_Service::class );
        $this->club_service              = $this->createStub( Club_Service::class );
        $this->tournament_service        = $this->createStub( Tournament_Service::class );
        $this->fixture_repository        = $this->createStub( Fixture_Repository_Interface::class );
        $this->rubber_repository         = $this->createStub( Rubber_Repository_Interface::class );
        $this->adapter                   = $this->make_adapter();
        $_POST                           = [];
        $_GET                            = [];
        $_REQUEST                        = [];
        $GLOBALS['wp_stubs_is_user_logged_in'] = false;
    }

    protected function tearDown(): void {
        parent::tearDown();
        unset( $GLOBALS['wp_stubs_is_user_logged_in'] );
        unset( $GLOBALS['wp_stubs_get_current_user_id'] );
    }

    /**
     * The adapter hands its team / event repositories to the Validator.
     */
    private function install_validator_container(): void {
        $this->team_repository = $this->createStub( Team_Repository_Interface::class );
        $this->team_repository->method( 'find_by_id' )->willReturnCallback( fn( $id ): ?Team => $this->validator_teams[ (int) $id ] ?? null );
        $this->event_repository = $this->createStub( Event_Repository_Interface::class );
        $this->event_repository->method( 'find_by_id' )->willReturnCallback( fn( $id ): ?Event => $this->validator_events[ (int) $id ] ?? null );
        $this->player_repository = $this->createStub( Player_Repository_Interface::class );
    }

    private function make_adapter(
        ?Get_Player_Details_Handler $get_player_details_handler = null,
        ?Shortcode_View_Presenter $view_presenter = null,
        ?Search_Players_Handler $search_players_handler = null,
        bool $include_view_presenter = true,
        ?Update_Player_Handler $update_player_handler = null
    ): Frontend_Ajax_Adapter {
        $get_player_details_handler ??= new Get_Player_Details_Handler(
            $this->createStub( Player_Repository_Interface::class )
        );
        $response_factory = $this->createStub( Json_Response_Factory_Interface::class );
        $response_factory->method( 'create_success_response' )->willReturnCallback(
            static fn( $data = null, $status = null ) => new Json_Result( $data, $status ?? 200 )
        );
        $response_factory->method( 'create_error_response' )->willReturnCallback(
            static fn( $data = null, $status = null ) => new Json_Result( $data, $status ?? 400 )
        );
        $response_factory->method( 'create_raw_response' )->willReturnCallback(
            static fn( $content, $status = null ) => new Json_Result( $content, $status ?? 200 )
        );

        if ( null === $view_presenter ) {
            $player_search_handler = $this->createStub( Get_Player_Search_Handler::class );
            $alert_handler         = $this->createStub( Get_Alert_Handler::class );
            $view_presenter        = $this->createStub( Shortcode_View_Presenter::class );
            $view_presenter->method( 'render' )->willReturnCallback(
                function ( Shortcode_View_Model $vm ) {
                    if ( isset( $vm->vars['msg'] ) ) {
                          return '<div class="alert alert-' . ( $vm->vars['class'] ?? 'danger' ) . '">' . $vm->vars['msg'] . '</div>';
                    }
                    return '<div>Player search for: ' . ( is_array( $vm->vars['players'] ?? null ) ? implode( ', ', $vm->vars['players'] ) : ( $vm->vars['players'] ?? '' ) ) . '</div>';
                }
            );
            $player_search_handler->method( 'handle' )->willReturnCallback(
                function ( Get_Player_Search_Query $q ) {
                    return new Player_Search_Result( players: [ $q->search ], search: $q->search );
                }
            );
            $alert_handler->method( 'handle' )->willReturnCallback(
                function ( Get_Alert_Query $q ) {
                    return new Alert_Result( msg: $q->msg, type: $q->type );
                }
            );
        }
        $search_players_handler ??= new Search_Players_Handler(
            player_search_handler: $player_search_handler,
            alert_handler: $alert_handler
        );

        return new Frontend_Ajax_Adapter(
            $this->security_service,
            $response_factory,
            $this->competition_service,
            $this->team_service,
            $this->registration_service,
            $this->tournament_service,
            $this->fixture_repository,
            $this->rubber_repository,
            search_players_handler: $search_players_handler,
            get_player_details_handler: $get_player_details_handler,
            submit_cup_entry_handler: new Submit_Cup_Entry_Handler( $this->competition_entry_service, $this->entry_authorizer() ),
            submit_league_entry_handler: new Submit_League_Entry_Handler( $this->competition_entry_service, $this->entry_authorizer() ),
            update_player_handler: $update_player_handler ?? new Update_Player_Handler( $this->player_service ),
            team_repository: $this->team_repository,
            player_repository: $this->player_repository,
            season_resolver: $this->season_resolver(),
            event_repository: $this->event_repository,
            view_presenter: $include_view_presenter ? $view_presenter : null
        );
    }

    private ?Submit_Club_Entry_Authorizer $authorizer_override = null;

    private function entry_authorizer(): Submit_Club_Entry_Authorizer {
        if ( null !== $this->authorizer_override ) {
            return $this->authorizer_override;
        }
        $players = $this->createStub( \Racketmanager\Application\Player\Ports\Player_Club_Association_Interface::class );
        $players->method( 'find_all_associated_clubs' )->willReturnCallback( static fn( int $user_id, string $type, ?int $club_id ): array => [ (object) [ 'id' => $club_id ] ] );
        $settings = $this->createStub( Settings_Service_Interface::class );
        $settings->method( 'get_field' )->willReturn( 'secretary' );

        return new Submit_Club_Entry_Authorizer(
            new Club_Entry_Selection_Service( $this->createStub( \Racketmanager\Application\Club\Ports\Club_Query_Service_Interface::class ), $players ),
            $settings
        );
    }

    private function create_player_dto( string|float|null $wtn_d = null ): Club_Player_DTO {
        $player = $this->createStub( Club_Player_DTO::class );
        $player->wtn = null !== $wtn_d ? [ 'D' => $wtn_d ] : [];
        return $player;
    }

    /**
     * @param array<int, Club_Player_DTO> $players
     */
    private function create_registration_service_for_players( array $players ): Registration_Service {
        $reg_service = $this->createStub( Registration_Service::class );
        $reg_service->method( 'get_registration' )->willReturnCallback(
            static fn( int $id ) => $players[ $id ] ?? null
        );
        return $reg_service;
    }

    private function setup_event_for_team_order( int $event_id = 10, string $type = 'MD' ): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $event = new Event();
        $event->set_type( $type );
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( $this->once() )->method( 'get_event_by_id' )->with( $event_id )->willReturn( $event );
        $this->competition_service = $competition_service;
    }

    private function create_rubber_with_recorder( int $rubber_number, ?array &$recorded_players, int $id = 1, int $match_id = 555 ): Rubber {
        $rubber = $this->getMockBuilder( Rubber::class )
            ->disableOriginalConstructor()
            ->onlyMethods( [ 'get_id', 'set_players' ] )
            ->getMock();
        $rubber->method( 'get_id' )->willReturn( $id );
        $rubber->set_rubber_number( $rubber_number );
        $rubber->set_match_id( $match_id );
        $rubber->method( 'set_players' )->willReturnCallback(
            static function ( array $players ) use ( &$recorded_players ): void {
                $recorded_players = $players;
            }
        );
        return $rubber;
    }

    private function setup_fixture_repo_for_match( int $match_id, ?object $match ): void {
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( $match_id )
            ->willReturn( $match );
        $this->fixture_repository = $fixture_repo;
    }

    public function test_register_hooks_routes_all_frontend_actions(): void {
        $controller = new Frontend_Ajax_Controller( $this->createStub( \Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Adapter::class ), new Wp_Http_Request() );
        $guard      = $this->createStub( Ajax_Request_Guard::class );
        $registry   = new Ajax_Registry( $guard );
        $GLOBALS['wp_action_hooks'] = [];
        $controller->register_hooks( $registry );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_update_team', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_update_team'][0] );
        $this->assertSame( [ $controller, 'logged_out' ], $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_update_team'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_update_player', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_update_player'][0] );
        $this->assertSame( [ $controller, 'logged_out' ], $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_update_player'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_cup_entry', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_cup_entry'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_league_entry', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_league_entry'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_search_players', $GLOBALS['wp_action_hooks'] );
        $this->assertArrayHasKey( 'wp_ajax_nopriv_racketmanager_search_players', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_search_players'][0] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_search_players'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_get_tab_data', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_get_tab_data'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_get_player_details', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_get_player_details'][0] );
    }

    public function test_logged_out_returns_401(): void {
        $response = $this->adapter->logged_out();
        $this->assertSame( 401, $response->get_status_code() );
    }

    public function test_logged_out_modal_returns_401_with_modal_alert(): void {
        $response = $this->adapter->logged_out_modal();
        $this->assertSame( 401, $response->get_status_code() );
    }

    public function test_search_players_returns_raw_string(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $response = $this->adapter->search_players(
            [
                'security'      => 'valid',
                'search_string' => 'John',
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertIsString( $response->get_content() );
        $this->assertStringContainsString( 'Player search for: John', (string) $response->get_content() );
    }

    public function test_search_players_missing_string_returns_alert(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $response = $this->adapter->search_players(
            [
                'security' => 'valid',
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'Search string not supplied', (string) $response->get_content() );
    }

    public function test_search_players_nonce_failure_returns_200_html(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $response = $this->adapter->search_players(
            [
                'security' => 'invalid',
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'alert-danger', (string) $response->get_content() );
    }

    public function test_tab_data_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $comp = $this->createStub( Competition::class );
        $this->competition_service = $this->createMock( Competition_Service::class );
        $this->competition_service->expects( $this->once() )->method( 'get_by_id' )->with( 1 )->willReturn( $comp );

        $this->adapter  = $this->make_adapter();
        $response       = $this->adapter->tab_data(
            [
                'security' => 'valid',
                'target'   => 'competition',
                'targetId' => 1,
                'tab'      => 'events',
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
    }

    public function test_tab_data_event_teams_link_id_reaches_event_teams_query_as_selected_team(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $competition = new Competition( 'Summer Cup', \Racketmanager\Domain\Competition\Competition_Type::CUP, 'Open', [ '2026' => [ 'name' => '2026' ] ] );
        $event = new Event();
        $event->set_id( 7 );
        $event->set_competition( $competition );
        $event->set_seasons( [ '2026' => [ 'name' => '2026' ] ] );
        $event->set_is_championship( false );
        $this->competition_service = $this->createMock( Competition_Service::class );
        $this->competition_service->expects( $this->atLeastOnce() )->method( 'get_event_by_id' )->with( 7 )->willReturn( $event );
        $this->adapter = $this->make_adapter();

        $team = new class() {
            public int $id = 301;
            public string $name = 'Alpha 1st';
            public ?object $info = null;
            public array $matches = [];
            public array $players = [];
            public function get_id(): int {
                return 301;
            }
            public function get_name(): string {
                return 'Alpha 1st';
            }
        };
        $team->info = (object) [
            'match_time' => '19:00:00',
            'match_day'  => 'Monday',
            'captain'    => 'Captain',
            'players'    => [],
        ];
        $team_details = (object) [
            'team'            => $team,
            'club'            => (object) [
                'id'        => 10,
                'name'      => 'Alpha Club',
                'shortcode' => 'ALPH',
                'address'   => '1 Tennis Road',
                'website'   => '',
            ],
            'match_secretary' => null,
        ];
        $event->set_team( $team );

        $teams_handler = $this->createMock( \Racketmanager\Application\Event\Queries\Get_Event_Teams_Handler::class );
        $teams_handler->expects( $this->once() )
            ->method( 'handle' )
            ->willReturnCallback(
                function ( \Racketmanager\Application\Event\Queries\Get_Event_Teams_Query $query ) use ( $event, $team, $team_details ): \Racketmanager\Application\Event\DTOs\Event_Teams_Result {
                    $this->assertSame( 7, $query->event_id );
                    $this->assertSame( '301', (string) $query->team );
                    $this->assertSame( '2026', $query->season );

                    return new \Racketmanager\Application\Event\DTOs\Event_Teams_Result(
                        event: $event,
                        teams: [ $team ],
                        curr_season: '2026',
                        team: $team,
                        team_details: $team_details
                    );
                }
            );

        $template_renderer = new \Racketmanager\Presentation\View\Shortcode_Template_Renderer(
            new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            new \Racketmanager\Presentation\Presenters\Club_Presenter(),
            new \Racketmanager\Presentation\Presenters\Player_Presenter()
        );
        $view_presenter = new \Racketmanager\Presentation\Presenters\Shortcode_View_Presenter( $template_renderer );
        $team_details_presenter = new \Racketmanager\Presentation\Presenters\Team_Details_Presenter(
            new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway(),
            new \Racketmanager\Services\Settings_Service()
        );
        $competition_presenter = new \Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter(
            new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            new \Racketmanager\Presentation\Presenters\Club_Presenter(),
            new \Racketmanager\Presentation\Presenters\Player_Presenter()
        );

        $event_adapter = new \Racketmanager\Infrastructure\Wordpress\Shortcodes\Event_Shortcode_Adapter(
            competition_shortcode_presenter: $competition_presenter,
            tournament_presenter: new \Racketmanager\Presentation\Presenters\Tournament_Presenter(),
            player_presenter: new \Racketmanager\Presentation\Presenters\Player_Presenter(),
            team_details_presenter: $team_details_presenter,
            fixture_row_handler: $this->create_fixture_row_handler(),
            current_user: $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class ),
            template_renderer: $template_renderer,
            view_presenter: $view_presenter,
            teams_handler: $teams_handler
        );

        $container = new Simple_Container();
        $container->set( \Racketmanager\Infrastructure\Wordpress\Shortcodes\Event_Shortcode_Adapter::class, $event_adapter );
        \Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher::set_container( $container );
        add_shortcode( 'event-teams', [ $event_adapter, 'show_event_teams' ] );

        try {
            $response = $this->adapter->tab_data(
                [
                    'security' => 'valid',
                    'target'   => 'event',
                    'targetId' => 7,
                    'tab'      => 'teams',
                    'link_id'  => '301',
                    'season'   => '2026',
                ]
            );
        } finally {
            \Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher::set_container( null );
            unset( $GLOBALS['shortcode_tags']['event-teams'], $GLOBALS['wp_stubs_added_shortcodes']['event-teams'] );
        }

        $this->assertSame( 200, $response->get_status_code() );
        $content = (string) $response->get_content();
        $this->assertStringContainsString( 'Alpha 1st', $content );
        $this->assertStringContainsString( 'Alpha Club', $content );
        $this->assertStringContainsString( '19:00', $content );
        $this->assertStringNotContainsString( 'data-link-type="standings"', $content );
    }

    public function test_tab_data_nonce_failure_returns_200_plain_text(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $response = $this->adapter->tab_data(
            [
                'security' => 'invalid',
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertIsString( $response->get_content() );
    }

    public function test_tab_data_invalid_target(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $response = $this->adapter->tab_data(
            [
                'security' => 'valid',
                'target'   => 'unknown',
                'targetId' => 1,
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
    }

    public function test_show_team_order_players_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $response = $this->adapter->show_team_order_players(
            [
                'security' => 'valid',
                'teamId'   => 1,
                'eventId'  => 2,
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'team-order-players', (string) $response->get_content() );
    }

    public function test_validate_team_order_missing_event_id_returns_404(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $response = $this->adapter->validate_team_order(
            [
                'security' => 'valid',
            ]
        );
        $this->assertSame( 404, $response->get_status_code() );
        $validator = $response->get_content();
        $this->assertTrue( $validator->error );
        $this->assertContains( 'event_id', $validator->err_flds );
        $this->assertContains( 'Event id not supplied', $validator->err_msgs );
    }

    public function test_validate_team_order_event_not_found_returns_404(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( $this->once() )->method( 'get_event_by_id' )
            ->with( 999 )
            ->willThrowException( new Event_Not_Found_Exception( 'Event not found' ) );
        $this->competition_service = $competition_service;
        $this->adapter             = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security' => 'valid',
                'eventId'  => 999,
            ]
        );
        $this->assertSame( 404, $response->get_status_code() );
        $validator = $response->get_content();
        $this->assertTrue( $validator->error );
        $this->assertContains( 'event_id', $validator->err_flds );
        $this->assertContains( 'Event not found', $validator->err_msgs );
    }

    public function test_validate_team_order_unselected_player_returns_400(): void {
        $this->setup_event_for_team_order();
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'rubber_num' => [ 1 ],
                'players'    => [ 1 => [ 'p1' => 0 ] ],
            ]
        );
        $this->assertSame( 400, $response->get_status_code() );
        $validator = $response->get_content();
        $this->assertTrue( $validator->error );
        $this->assertContains( 'players_1_p1', $validator->err_flds );
        $this->assertContains( 'Player not selected', $validator->err_msgs );
    }

    public function test_validate_team_order_registration_not_found_returns_400(): void {
        $this->setup_event_for_team_order();
        $reg_service = $this->createMock( Registration_Service::class );
        $reg_service->expects( $this->once() )->method( 'get_registration' )
            ->with( 404 )
            ->willThrowException( new Registration_Not_Found_Exception( 'Player registration not found' ) );

        $this->registration_service = $reg_service;
        $this->adapter              = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'rubber_num' => [ 1 ],
                'players'    => [ 1 => [ 'p1' => 404 ] ],
            ]
        );
        $this->assertSame( 400, $response->get_status_code() );
        $validator = $response->get_content();
        $this->assertTrue( $validator->error );
        $this->assertContains( 'players_1_p1', $validator->err_flds );
        $this->assertContains( 'Player registration not found', $validator->err_msgs );
    }

    public function test_validate_team_order_duplicate_player_returns_400(): void {
        $this->setup_event_for_team_order();
        $player1 = $this->create_player_dto( '10.0' );

        $reg_service = $this->createMock( Registration_Service::class );
        $reg_service->expects( $this->exactly( 2 ) )->method( 'get_registration' )
            ->with( 100 )
            ->willReturn( $player1 );

        $this->registration_service = $reg_service;
        $this->adapter              = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'rubber_num' => [ 1, 2 ],
                'players'    => [
                    1 => [ 'p1' => 100 ],
                    2 => [ 'p1' => 100 ],
                ],
            ]
        );
        $this->assertSame( 400, $response->get_status_code() );
        $validator = $response->get_content();
        $this->assertTrue( $validator->error );
        $this->assertContains( 'players_2_p1', $validator->err_flds );
        $this->assertContains( 'Player already selected', $validator->err_msgs );
    }

    public function test_validate_team_order_wtn_calculation_with_default_40_9(): void {
        $this->setup_event_for_team_order();
        $this->registration_service = $this->create_registration_service_for_players(
            [
                101 => $this->create_player_dto( '15.2' ),
                102 => $this->create_player_dto(), // Missing WTN, should default to 40.9
            ]
        );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'rubber_num' => [ 1 ],
                'players'    => [
                    1 => [ 'p1' => 101, 'p2' => 102 ],
                ],
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertTrue( $content->valid );
        $this->assertSame( 56.1, $content->rubbers[1]->wtn );
        $this->assertSame( 'Valid playing order', $content->msg );
    }

    public function test_validate_team_order_valid_wtn_ordering_assigns_winner_status(): void {
        $this->setup_event_for_team_order();
        // Rubber 1 (WTN 20.0) <= Rubber 2 (WTN 30.0) => Valid Order
        $this->registration_service = $this->create_registration_service_for_players(
            [
                1 => $this->create_player_dto( '10.0' ),
                2 => $this->create_player_dto( 10.0 ),
                3 => $this->create_player_dto( 15.0 ),
                4 => $this->create_player_dto( '15.0' ),
            ]
        );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'rubber_num' => [ 1, 2 ],
                'players'    => [
                    1 => [ 'p1' => 1, 'p2' => 2 ],
                    2 => [ 'p1' => 3, 'p2' => 4 ],
                ],
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertTrue( $content->valid );
        $this->assertSame( 'Valid playing order', $content->msg );
        $this->assertSame( 20.0, $content->rubbers[1]->wtn );
        $this->assertSame( 30.0, $content->rubbers[2]->wtn );
        $this->assertSame( 'W', $content->rubbers[1]->status );
        $this->assertSame( 'winner', $content->rubbers[1]->status_class );
        $this->assertSame( 'W', $content->rubbers[2]->status );
        $this->assertSame( 'winner', $content->rubbers[2]->status_class );
    }

    public function test_validate_team_order_three_rubbers_valid_exercises_middle_rubber(): void {
        $this->setup_event_for_team_order( 10, 'XD' );
        // Rubber 1: 10 + 10 = 20.0
        // Rubber 2: 15 + 15 = 30.0
        // Rubber 3: 20 + 20 = 40.0
        $this->registration_service = $this->create_registration_service_for_players(
            [
                1 => $this->create_player_dto( '10.0' ),
                2 => $this->create_player_dto( 10.0 ),
                3 => $this->create_player_dto( 15.0 ),
                4 => $this->create_player_dto( '15.0' ),
                5 => $this->create_player_dto( 20.0 ),
                6 => $this->create_player_dto( 20.0 ),
            ]
        );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'rubber_num' => [ 1, 2, 3 ],
                'players'    => [
                    1 => [ 'p1' => 1, 'p2' => 2 ],
                    2 => [ 'p1' => 3, 'p2' => 4 ],
                    3 => [ 'p1' => 5, 'p2' => 6 ],
                ],
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertTrue( $content->valid );
        $this->assertSame( 'Valid playing order', $content->msg );
        $this->assertSame( 20.0, $content->rubbers[1]->wtn );
        $this->assertSame( 30.0, $content->rubbers[2]->wtn );
        $this->assertSame( 40.0, $content->rubbers[3]->wtn );
        $this->assertSame( 'W', $content->rubbers[1]->status );
        $this->assertSame( 'W', $content->rubbers[2]->status );
        $this->assertSame( 'W', $content->rubbers[3]->status );
    }

    public function test_validate_team_order_invalid_wtn_ordering_assigns_loser_status(): void {
        $this->setup_event_for_team_order();
        // Rubber 1 (WTN 35.0) > Rubber 2 (WTN 20.0) => Invalid Order
        $this->registration_service = $this->create_registration_service_for_players(
            [
                1 => $this->create_player_dto( '20.0' ),
                2 => $this->create_player_dto( 15.0 ),
                3 => $this->create_player_dto( 10.0 ),
                4 => $this->create_player_dto( '10.0' ),
            ]
        );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'rubber_num' => [ 1, 2 ],
                'players'    => [
                    1 => [ 'p1' => 1, 'p2' => 2 ],
                    2 => [ 'p1' => 3, 'p2' => 4 ],
                ],
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertFalse( $content->valid );
        $this->assertSame( 'Invalid playing order', $content->msg );
        $this->assertSame( 35.0, $content->rubbers[1]->wtn );
        $this->assertSame( 20.0, $content->rubbers[2]->wtn );
        $this->assertSame( 'L', $content->rubbers[1]->status );
        $this->assertSame( 'loser', $content->rubbers[1]->status_class );
        $this->assertSame( 'L', $content->rubbers[2]->status );
        $this->assertSame( 'loser', $content->rubbers[2]->status_class );
    }

    public function test_validate_team_order_set_team_home_opponent_persists_players(): void {
        $this->setup_event_for_team_order();
        $this->registration_service = $this->create_registration_service_for_players(
            [
                1 => $this->create_player_dto( '10.0' ),
                2 => $this->create_player_dto( 10.0 ),
            ]
        );

        $rubber1_players_called = null;
        $match = Fixture_Factory::from_array( [ 'id' => 555, 'home_team' => '100', 'away_team' => '200' ] );
        $rubber = $this->create_rubber_with_recorder( 1, $rubber1_players_called, 1, 555 );
        $this->rubber_repository = $this->createMock( Rubber_Repository_Interface::class );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_fixture_id' )->with( 555 )->willReturn( [ $rubber ] );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 555 )->willReturn( $match );
        $fixture_repo->expects( $this->once() )->method( 'save_with_rubbers' )->with( $match )->willReturn( true );
        $this->fixture_repository = $fixture_repo;

        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'teamId'     => 100,
                'matchId'    => 555,
                'setTeam'    => '1',
                'rubber_num' => [ 1 ],
                'players'    => [
                    1 => [ 'p1' => 1, 'p2' => 2 ],
                ],
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertTrue( $content->valid );
        $this->assertSame( 'Team players set', $content->msg );
        $this->assertSame( $rubber1_players_called, [ 'home' => [ 'p1' => 1, 'p2' => 2 ] ] );
    }

    public function test_validate_team_order_set_team_away_opponent_persists_players(): void {
        $this->setup_event_for_team_order();
        $this->registration_service = $this->create_registration_service_for_players(
            [
                1 => $this->create_player_dto( '10.0' ),
                2 => $this->create_player_dto( 10.0 ),
            ]
        );

        $rubber1_players_called = null;
        $match = Fixture_Factory::from_array( [ 'id' => 555, 'home_team' => '100', 'away_team' => '200' ] );
        $rubber = $this->create_rubber_with_recorder( 1, $rubber1_players_called, 1, 555 );
        $this->rubber_repository = $this->createMock( Rubber_Repository_Interface::class );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_fixture_id' )->with( 555 )->willReturn( [ $rubber ] );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 555 )->willReturn( $match );
        $fixture_repo->expects( $this->once() )->method( 'save_with_rubbers' )->with( $match )->willReturn( true );
        $this->fixture_repository = $fixture_repo;

        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'teamId'     => 200,
                'matchId'    => 555,
                'setTeam'    => '1',
                'rubber_num' => [ 1 ],
                'players'    => [
                    1 => [ 'p1' => 1, 'p2' => 2 ],
                ],
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertTrue( $content->valid );
        $this->assertSame( 'Team players set', $content->msg );
        $this->assertSame( $rubber1_players_called, [ 'away' => [ 'p1' => 1, 'p2' => 2 ] ] );
    }

    public function test_validate_team_order_set_team_denies_and_makes_no_writes_when_fixture_result_is_confirmed(): void {
        $this->setup_event_for_team_order();
        $this->registration_service = $this->create_registration_service_for_players(
            [
                1 => $this->create_player_dto( '10.0' ),
                2 => $this->create_player_dto( 10.0 ),
            ]
        );

        $rubber1_players_called = null;
        $match = Fixture_Factory::from_array(
            [
                'id'        => 555,
                'home_team' => '100',
                'away_team' => '200',
                'confirmed' => 'Y',
            ]
        );
        $rubber = $this->create_rubber_with_recorder( 1, $rubber1_players_called, 1, 555 );
        $this->rubber_repository = $this->createMock( Rubber_Repository_Interface::class );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_fixture_id' )->with( 555 )->willReturn( [ $rubber ] );
        $this->rubber_repository->expects( $this->never() )->method( 'save_players' );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 555 )->willReturn( $match );
        $fixture_repo->expects( $this->never() )->method( 'save_with_rubbers' );
        $this->fixture_repository = $fixture_repo;

        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'teamId'     => 100,
                'matchId'    => 555,
                'setTeam'    => '1',
                'rubber_num' => [ 1 ],
                'players'    => [
                    1 => [ 'p1' => 1, 'p2' => 2 ],
                ],
            ]
        );
        $this->assertSame( 422, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertTrue( $data->error );
        $this->assertSame( 'Cannot assign players to a fixture with an entered or confirmed result', $data->msg );
        $this->assertNull( $rubber1_players_called );
    }

    public function test_validate_team_order_set_team_denies_and_makes_no_writes_when_fixture_result_is_entered(): void {
        $this->setup_event_for_team_order();
        $this->registration_service = $this->create_registration_service_for_players(
            [
                1 => $this->create_player_dto( '10.0' ),
                2 => $this->create_player_dto( 10.0 ),
            ]
        );

        $rubber1_players_called = null;
        $match = Fixture_Factory::from_array(
            [
                'id'                  => 555,
                'home_team'           => '100',
                'away_team'           => '200',
                'date_result_entered' => '2026-05-01 10:00:00',
            ]
        );
        $rubber = $this->create_rubber_with_recorder( 1, $rubber1_players_called, 1, 555 );
        $this->rubber_repository = $this->createMock( Rubber_Repository_Interface::class );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_fixture_id' )->with( 555 )->willReturn( [ $rubber ] );
        $this->rubber_repository->expects( $this->never() )->method( 'save_players' );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 555 )->willReturn( $match );
        $fixture_repo->expects( $this->never() )->method( 'save_with_rubbers' );
        $this->fixture_repository = $fixture_repo;

        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'teamId'     => 100,
                'matchId'    => 555,
                'setTeam'    => '1',
                'rubber_num' => [ 1 ],
                'players'    => [
                    1 => [ 'p1' => 1, 'p2' => 2 ],
                ],
            ]
        );
        $this->assertSame( 422, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertTrue( $data->error );
        $this->assertSame( 'Cannot assign players to a fixture with an entered or confirmed result', $data->msg );
        $this->assertNull( $rubber1_players_called );
    }

    public function test_validate_team_order_set_team_returns_error_response_when_save_with_rubbers_fails(): void {
        $this->setup_event_for_team_order();
        $this->registration_service = $this->create_registration_service_for_players(
            [
                1 => $this->create_player_dto( '10.0' ),
                2 => $this->create_player_dto( 10.0 ),
            ]
        );

        $rubber1_players_called = null;
        $match = Fixture_Factory::from_array( [ 'id' => 555, 'home_team' => '100', 'away_team' => '200' ] );
        $rubber = $this->create_rubber_with_recorder( 1, $rubber1_players_called, 1, 555 );
        $this->rubber_repository = $this->createMock( Rubber_Repository_Interface::class );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_fixture_id' )->with( 555 )->willReturn( [ $rubber ] );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 555 )->willReturn( $match );
        $fixture_repo->expects( $this->once() )->method( 'save_with_rubbers' )->with( $match )->willReturn( false );
        $this->fixture_repository = $fixture_repo;

        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'teamId'     => 100,
                'matchId'    => 555,
                'setTeam'    => '1',
                'rubber_num' => [ 1 ],
                'players'    => [
                    1 => [ 'p1' => 1, 'p2' => 2 ],
                ],
            ]
        );
        $this->assertSame( 500, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertTrue( $data->error );
        $this->assertSame( 'Unable to set team players', $data->msg );
    }

    public function test_validate_team_order_set_team_returns_error_response_when_save_with_rubbers_throws_database_operation_exception(): void {
        $this->setup_event_for_team_order();
        $this->registration_service = $this->create_registration_service_for_players(
            [
                1 => $this->create_player_dto( '10.0' ),
                2 => $this->create_player_dto( 10.0 ),
            ]
        );

        $rubber1_players_called = null;
        $match = Fixture_Factory::from_array( [ 'id' => 555, 'home_team' => '100', 'away_team' => '200' ] );
        $rubber = $this->create_rubber_with_recorder( 1, $rubber1_players_called, 1, 555 );
        $this->rubber_repository = $this->createMock( Rubber_Repository_Interface::class );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_fixture_id' )->with( 555 )->willReturn( [ $rubber ] );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 555 )->willReturn( $match );
        $fixture_repo->expects( $this->once() )->method( 'save_with_rubbers' )->with( $match )
            ->willThrowException( new Database_Operation_Exception( 'Simulated save error' ) );
        $this->fixture_repository = $fixture_repo;

        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'teamId'     => 100,
                'matchId'    => 555,
                'setTeam'    => '1',
                'rubber_num' => [ 1 ],
                'players'    => [
                    1 => [ 'p1' => 1, 'p2' => 2 ],
                ],
            ]
        );
        $this->assertSame( 500, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertTrue( $data->error );
        $this->assertSame( 'Unable to set team players', $data->msg );
    }

    public function test_validate_team_order_set_team_no_matching_opponent_returns_unable_to_set_team(): void {
        $this->setup_event_for_team_order();
        $this->registration_service = $this->create_registration_service_for_players(
            [
                1 => $this->create_player_dto( '10.0' ),
                2 => $this->create_player_dto( 10.0 ),
            ]
        );

        $match = Fixture_Factory::from_array(
            [
                'id'        => 555,
                'home_team' => '100',
                'away_team' => '200',
            ]
        );

        $this->setup_fixture_repo_for_match( 555, $match );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->validate_team_order(
            [
                'security'   => 'valid',
                'eventId'    => 10,
                'teamId'     => 300,
                'matchId'    => 555,
                'setTeam'    => '1',
                'rubber_num' => [ 1 ],
                'players'    => [
                    1 => [ 'p1' => 1, 'p2' => 2 ],
                ],
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertTrue( $content->valid );
        $this->assertSame( 'Valid playing order but unable to set team', $content->msg );
    }

    public function test_get_player_details_performs_lookup(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $player_repo = $this->createMock( Player_Repository_Interface::class );
        $player_repo->expects( $this->once() )
            ->method( 'find_registered_player_autocomplete' )
            ->with( 'Smith', 'name', 'M', null, 100 )
            ->willReturn(
                [
                    [
                        'id'         => 10,
                        'playerId'   => 1,
                        'name'       => 'John Smith',
                        'user_email' => 'john@example.com',
                        'club_id'    => 100,
                        'club'       => 'Club A',
                        'btm'        => '111',
                        'contactno'  => '01234',
                    ],
                ]
            );

        $handler       = new Get_Player_Details_Handler( $player_repo );
        $this->adapter = $this->make_adapter( $handler );

        $response = $this->adapter->get_player_details(
            [
                'security' => 'valid',
                'type'     => 'name',
                'name'     => 'Smith',
                'gender'   => 'M',
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $decoded = json_decode( (string) $response->get_content(), true );
        $this->assertIsArray( $decoded );
        $this->assertSame( 'John Smith', $decoded[0]['value'] );
        $this->assertSame( 'John Smith', $decoded[0]['name'] );
        $this->assertSame( 'John Smith - Club A', $decoded[0]['label'] );
        $this->assertSame( 1, $decoded[0]['playerId'] );
        $this->assertSame( 10, $decoded[0]['id'] );
        $this->assertSame( 100, $decoded[0]['club_id'] );
        $this->assertSame( 'Club A', $decoded[0]['club'] );
        $this->assertArrayNotHasKey( 'user_pass', $decoded[0] );
        $this->assertArrayNotHasKey( 'user_activation_key', $decoded[0] );
    }

    public function test_get_player_details_reads_partner_gender_key(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $player_repo = $this->createMock( Player_Repository_Interface::class );
        $player_repo->expects( $this->once() )
            ->method( 'find_registered_player_autocomplete' )
            ->with( 'Jane', 'name', 'F', null, 100 )
            ->willReturn(
                [
                    [
                        'id'         => 20,
                        'playerId'   => 2,
                        'name'       => 'Jane Doe',
                        'user_email' => 'jane@example.com',
                        'club_id'    => 101,
                        'club'       => 'Club B',
                        'btm'        => '222',
                        'contactno'  => '',
                    ],
                ]
            );

        $handler       = new Get_Player_Details_Handler( $player_repo );
        $this->adapter = $this->make_adapter( $handler );

        $response = $this->adapter->get_player_details(
            [
                'security'      => 'valid',
                'type'          => 'name',
                'name'          => 'Jane',
                'partnerGender' => 'F',
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $decoded = json_decode( (string) $response->get_content(), true );
        $this->assertSame( 'Jane Doe', $decoded[0]['value'] );
        $this->assertSame( 2, $decoded[0]['playerId'] );
    }

    public function test_get_player_details_registered_or_club_type_returns_empty_list(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->get_player_details(
            [
                'security' => 'valid',
                'type'     => 'registered',
            ]
        );

        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( '[]', (string) $response->get_content() );
    }

    public function test_get_player_details_btm_lookup(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $player_repo = $this->createMock( Player_Repository_Interface::class );
        $player_repo->expects( $this->once() )
            ->method( 'find_registered_player_autocomplete' )
            ->with( '999888', 'btm', null, null, 100 )
            ->willReturn(
                [
                    [
                        'id'         => 55,
                        'playerId'   => 10,
                        'name'       => 'Roger Federer',
                        'user_email' => 'roger@example.com',
                        'club_id'    => 105,
                        'club'       => 'Basel Club',
                        'btm'        => '999888',
                        'contactno'  => '0123456789',
                    ],
                ]
            );

        $handler       = new Get_Player_Details_Handler( $player_repo );
        $this->adapter = $this->make_adapter( $handler );

        $response = $this->adapter->get_player_details(
            [
                'security' => 'valid',
                'type'     => 'btm',
                'name'     => '999888',
            ]
        );

        $this->assertSame( 200, $response->get_status_code() );
        $decoded = json_decode( (string) $response->get_content(), true );
        $this->assertCount( 1, $decoded );
        $this->assertSame( '999888', $decoded[0]['value'] );
        $this->assertSame( 'Roger Federer', $decoded[0]['name'] );
        $this->assertSame( 'Roger Federer - Basel Club', $decoded[0]['label'] );
        $this->assertSame( 10, $decoded[0]['playerId'] );
        $this->assertSame( 55, $decoded[0]['id'] );
        $this->assertSame( 105, $decoded[0]['club_id'] );
        $this->assertSame( 'Basel Club', $decoded[0]['club'] );
    }

    public function test_get_team_event_info_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $raw_data = (object) [
            'captain_id'         => 1,
            'captain_name'       => 'John',
            'captain_email'      => 'john@example.com',
            'captain_contact_no' => '123',
            'match_day'          => 'Monday',
            'match_time'         => '19:00',
        ];
        $team_info = new Team_Fixture_Settings_DTO( $raw_data );
        $this->team_service = $this->createMock( Team_Service::class );
        $this->team_service->expects( $this->once() )
            ->method( 'get_latest_team_details_for_event' )
            ->with( 20, 10 )
            ->willReturn( $team_info );

        $this->adapter  = $this->make_adapter();
        $response       = $this->adapter->get_team_event_info(
            [
                'security' => 'valid',
                'eventId'  => 10,
                'teamId'   => 20,
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertSame( $team_info, $content->info );
    }

    public function test_update_team_nonce_failure_returns_403(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $response = $this->adapter->update_team( [ 'racketmanager_nonce' => 'invalid' ] );
        $this->assertSame( 403, $response->get_status_code() );
    }

    public function test_update_team_direct_input_validation_failure(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $response = $this->adapter->update_team(
            [
                'racketmanager_nonce' => 'valid',
                'event_id'            => 1,
                'team_id'             => 2,
            ]
        );
        $this->assertSame( 404, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertTrue( $data->error );
        $this->assertSame( [ 'event', 'contactno' ], $data->err_flds );
        $this->assertSame( [ 'Event not found', 'Team not found' ], $data->err_msgs );
        $this->assertSame( 'Unable to update team', $data->msg );
    }

    public function test_update_team_missing_team_input_returns_mapped_text(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $this->validator_teams[20]  = $this->createStub( Team::class );
        $this->validator_events[10] = $this->createStub( Event::class );
        $team_service               = $this->createMock( Team_Service::class );
        $team_service->expects( $this->never() )->method( 'update_team_event' );
        $this->team_service = $team_service;
        $this->adapter      = $this->make_adapter();

        $response = $this->adapter->update_team(
            [
                'racketmanager_nonce' => 'valid',
                'event_id'            => 10,
                'team_id'             => 20,
            ]
        );

        $this->assertSame( 400, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertSame( [ 'captain-10-20', 'contactno-10-20', 'contactemail-10-20', 'matchday-10-20', 'matchtime-10-20' ], $data->err_flds );
        $this->assertSame(
            [ 'Captain not selected', 'Telephone number required', 'Email address is required', 'Match day not selected', 'Match time not selected' ],
            $data->err_msgs
        );
        $this->assertSame( 'Unable to update team', $data->msg );
    }

    public function test_update_team_direct_input_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $this->validator_teams[20]  = $this->createStub( Team::class );
        $this->validator_events[10] = $this->createStub( Event::class );

        $team_service = $this->createMock( Team_Service::class );
        $team_service->expects( $this->once() )
            ->method( 'update_team_event' )
            ->with( 20, 10, 5, '07700900111', 'capt@example.com', 1, '19:00' )
            ->willReturn( 'Team successfully updated' );

        $this->team_service = $team_service;
        $this->adapter      = $this->make_adapter();

        $response = $this->adapter->update_team(
            [
                'racketmanager_nonce'      => 'valid',
                'event_id'                 => 10,
                'team_id'                  => 20,
                'captainId-10-20'          => 5,
                'contactno-10-20'          => '07700900111',
                'contactemail-10-20'       => 'capt@example.com',
                'matchday-10-20'           => 1,
                'matchtime-10-20'          => '19:00',
            ]
        );

        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'Team successfully updated', $response->get_content() );
    }

    public function test_update_player_direct_input_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $request = [
            'racketmanager_nonce' => 'valid',
            'playerId'            => 1,
            'firstname'           => 'John',
            'surname'             => 'Doe',
        ];

        $player_service = $this->createMock( Player_Service::class );
        $player_service->expects( $this->once() )
            ->method( 'amend_player_details' )
            ->with(
                1,
                $this->callback(
                    function ( array $data ) {
                        return ( $data['playerId'] ?? null ) === 1
                        && ( $data['firstname'] ?? null ) === 'John'
                        && ( $data['surname'] ?? null ) === 'Doe';
                    }
                )
            )
            ->willReturn( $this->createStub( Player::class ) );

        $this->player_service = $player_service;
        $this->adapter        = $this->make_adapter();

        $response = $this->adapter->update_player( $request );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'Player updated', $response->get_content()->msg );
    }

    public function test_update_player_uses_injected_handler(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $request = [
            'racketmanager_nonce' => 'valid',
            'playerId'            => 42,
            'firstname'           => 'Injected',
            'surname'             => 'Handler',
        ];

        $player = $this->createStub( Player::class );
        $update_handler = $this->createMock( Update_Player_Handler::class );
        $update_handler->expects( $this->once() )
            ->method( 'handle' )
            ->with( $this->callback( fn( Update_Player_Command $c ) => 42 === $c->player_id && 'Injected' === $c->first_name ) )
            ->willReturn( $player );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->method( 'create_success_response' )->willReturnCallback(
            static fn( $data = null, $status = null ) => new Json_Result( $data, $status ?? 200 )
        );

        $adapter = new Frontend_Ajax_Adapter(
            security_service: $this->security_service,
            response_factory: $response_factory,
            competition_service: $this->competition_service,
            team_service: $this->team_service,
            registration_service: $this->registration_service,
            tournament_service: $this->tournament_service,
            fixture_repository: $this->fixture_repository,
            rubber_repository: $this->rubber_repository,
            search_players_handler: $this->createStub( Search_Players_Handler::class ),
            get_player_details_handler: $this->createStub( Get_Player_Details_Handler::class ),
            submit_cup_entry_handler: new Submit_Cup_Entry_Handler( $this->competition_entry_service, $this->entry_authorizer() ),
            submit_league_entry_handler: new Submit_League_Entry_Handler( $this->competition_entry_service, $this->entry_authorizer() ),
            update_player_handler: $update_handler,
            team_repository: $this->team_repository,
            player_repository: $this->player_repository,
            season_resolver: $this->season_resolver()
        );

        $response = $adapter->update_player( $request );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'Player updated', $response->get_content()->msg );
    }

    public function test_update_player_translates_validation_failure_to_field_errors(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $update_handler = $this->createMock( Update_Player_Handler::class );
        $update_handler->expects( $this->once() )
            ->method( 'handle' )
            ->with( $this->isInstanceOf( Update_Player_Command::class ) )
            ->willThrowException( new Validation_Failed_Exception( [ 'firstname' => 'First name required', 'surname' => 'Surname required' ] ) );

        $response = $this->make_adapter( update_player_handler: $update_handler )->update_player(
            [
                'racketmanager_nonce' => 'valid',
                'playerId'            => 42,
                'firstname'           => '',
                'surname'             => '',
            ]
        );

        $this->assertSame( 400, $response->get_status_code() );
        $details = $response->get_content();
        $this->assertTrue( $details->error );
        $this->assertSame( 400, $details->status );
        $this->assertSame( 'Error with player details', $details->msg );
        $this->assertSame( [ 'firstname', 'surname' ], $details->err_flds );
        $this->assertSame( [ 'First name required', 'Surname required' ], $details->err_msgs );
    }

    public function test_search_players_uses_injected_handler(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $request = [
            'security'      => 'valid',
            'search_string' => 'Federer',
        ];

        $search_handler = $this->createMock( Search_Players_Handler::class );
        $search_handler->expects( $this->once() )
            ->method( 'handle' )
            ->with( $this->callback( fn( Search_Players_Query $q ) => 'Federer' === $q->search_string ) )
            ->willReturn( new Player_Search_Result( players: [ 'Federer' ], search: 'Federer' ) );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->method( 'create_raw_response' )->willReturnCallback(
            static fn( $content, $status = null ) => new Json_Result( $content, $status ?? 200 )
        );

        $view_presenter = $this->createMock( Shortcode_View_Presenter::class );
        $view_presenter->expects( $this->once() )
            ->method( 'render' )
            ->with(
                $this->callback(
                    function ( Shortcode_View_Model $vm ) {
                        return $vm->template === 'players-list' // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $vm->vars === [ 'players' => [ 'Federer' ] ] // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && false === $vm->template_type;
                    }
                )
            )
            ->willReturn( '<div class="players">Federer Results</div>' );

        $adapter = new Frontend_Ajax_Adapter(
            security_service: $this->security_service,
            response_factory: $response_factory,
            competition_service: $this->competition_service,
            team_service: $this->team_service,
            registration_service: $this->registration_service,
            tournament_service: $this->tournament_service,
            fixture_repository: $this->fixture_repository,
            rubber_repository: $this->rubber_repository,
            search_players_handler: $search_handler,
            get_player_details_handler: $this->createStub( Get_Player_Details_Handler::class ),
            submit_cup_entry_handler: new Submit_Cup_Entry_Handler( $this->competition_entry_service, $this->entry_authorizer() ),
            submit_league_entry_handler: new Submit_League_Entry_Handler( $this->competition_entry_service, $this->entry_authorizer() ),
            update_player_handler: new Update_Player_Handler( $this->player_service ),
            team_repository: $this->team_repository,
            player_repository: $this->player_repository,
            season_resolver: $this->season_resolver(),
            view_presenter: $view_presenter
        );

        $response = $adapter->search_players( $request );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( '<div class="players">Federer Results</div>', $response->get_content() );
    }

    public function test_search_players_maps_alert_result_to_view_model(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $search_handler = $this->createMock( Search_Players_Handler::class );
        $search_handler->expects( $this->once() )
            ->method( 'handle' )
            ->willReturn( new Alert_Result( msg: 'No players found', type: 'warning', template: 'custom' ) );
        $view_presenter = $this->createMock( Shortcode_View_Presenter::class );
        $view_presenter->expects( $this->once() )
            ->method( 'render' )
            ->with(
                $this->callback(
                    function ( Shortcode_View_Model $vm ) {
                        return $vm->template === 'alert-custom' // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $vm->vars === [ 'msg' => 'No players found', 'class' => 'warning' ] // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && false === $vm->template_type;
                    }
                )
            )
            ->willReturn( '<div class="alert alert-warning">No players found</div>' );

        $adapter  = $this->make_adapter( view_presenter: $view_presenter, search_players_handler: $search_handler );
        $response = $adapter->search_players( [ 'security' => 'valid', 'search_string' => 'unknown' ] );

        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( '<div class="alert alert-warning">No players found</div>', $response->get_content() );
    }

    public function test_search_players_fails_visibly_without_presenter(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $search_handler = $this->createStub( Search_Players_Handler::class );
        $search_handler->method( 'handle' )->willReturn( new Player_Search_Result( players: [ 'Federer' ] ) );
        $adapter = $this->make_adapter( search_players_handler: $search_handler, include_view_presenter: false );

        $this->expectException( \RuntimeException::class );
        $this->expectExceptionMessage( 'Search presenter is required' );
        $adapter->search_players( [ 'security' => 'valid', 'search_string' => 'Federer' ] );
    }

    public function test_get_player_details_uses_injected_handler(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $request = [
            'security' => 'valid',
            'type'     => 'name',
            'name'     => 'Serena',
            'gender'   => 'F',
        ];

        $details_handler = $this->createMock( Get_Player_Details_Handler::class );
        $details_handler->expects( $this->once() )
            ->method( 'handle' )
            ->with( $this->callback( fn( Get_Player_Details_Query $q ) => 'name' === $q->type && 'Serena' === $q->name && 'F' === $q->gender ) )
            ->willReturn( [ [ 'id' => 10, 'name' => 'Serena' ] ] );

        $response_factory = $this->createMock( Json_Response_Factory_Interface::class );
        $response_factory->method( 'create_success_response' )->willReturnCallback(
            static fn( $data = null, $status = null ) => new Json_Result( $data, $status ?? 200 )
        );

        $adapter = new Frontend_Ajax_Adapter(
            security_service: $this->security_service,
            response_factory: $response_factory,
            competition_service: $this->competition_service,
            team_service: $this->team_service,
            registration_service: $this->registration_service,
            tournament_service: $this->tournament_service,
            fixture_repository: $this->fixture_repository,
            rubber_repository: $this->rubber_repository,
            search_players_handler: $this->createStub( Search_Players_Handler::class ),
            get_player_details_handler: $details_handler,
            submit_cup_entry_handler: new Submit_Cup_Entry_Handler( $this->competition_entry_service, $this->entry_authorizer() ),
            submit_league_entry_handler: new Submit_League_Entry_Handler( $this->competition_entry_service, $this->entry_authorizer() ),
            update_player_handler: new Update_Player_Handler( $this->player_service ),
            team_repository: $this->team_repository,
            player_repository: $this->player_repository,
            season_resolver: $this->season_resolver()
        );

        $response = $adapter->get_player_details( $request );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( wp_json_encode( [ [ 'id' => 10, 'name' => 'Serena' ] ] ), $response->get_content() );
    }

    public function test_constructor_requires_player_query_handlers(): void {
        $ctor = new ReflectionMethod( Frontend_Ajax_Adapter::class, '__construct' );
        $params = [];
        foreach ( $ctor->getParameters() as $param ) {
            $params[ $param->getName() ] = $param;
        }

        foreach ( [
            'search_players_handler' => Search_Players_Handler::class,
            'get_player_details_handler' => Get_Player_Details_Handler::class,
            'submit_cup_entry_handler' => Submit_Cup_Entry_Handler::class,
            'submit_league_entry_handler' => Submit_League_Entry_Handler::class,
            'update_player_handler' => Update_Player_Handler::class,
            'team_repository' => Team_Repository_Interface::class,
            'player_repository' => Player_Repository_Interface::class,
        ] as $name => $class ) {
            $this->assertArrayHasKey( $name, $params );
            $this->assertFalse( $params[ $name ]->isOptional(), "$name must be a required constructor argument." );
            $this->assertFalse( $params[ $name ]->allowsNull(), "$name must not be nullable." );
            $this->assertSame( $class, (string) $params[ $name ]->getType() );
        }
        $this->assertFalse( method_exists( Player_Service::class, 'get_player_repository' ), 'Player_Service must not expose its repository.' );
    }

    public function test_direct_construction_without_details_handler_fails_fast(): void {
        $this->expectException( ArgumentCountError::class );
        $this->assertInstanceOf(
            Frontend_Ajax_Adapter::class,
            new Frontend_Ajax_Adapter(
                security_service: $this->security_service,
                response_factory: $this->createStub( Json_Response_Factory_Interface::class ),
                competition_service: $this->competition_service,
                team_service: $this->team_service,
                registration_service: $this->registration_service,
                tournament_service: $this->tournament_service,
                fixture_repository: $this->fixture_repository,
                rubber_repository: $this->rubber_repository,
                search_players_handler: $this->createStub( Search_Players_Handler::class ),
                submit_cup_entry_handler: new Submit_Cup_Entry_Handler( $this->competition_entry_service, $this->entry_authorizer() ),
                submit_league_entry_handler: new Submit_League_Entry_Handler( $this->competition_entry_service, $this->entry_authorizer() ),
                update_player_handler: new Update_Player_Handler( $this->player_service ),
                team_repository: $this->team_repository,
                player_repository: $this->player_repository,
                season_resolver: $this->season_resolver()
            )
        );
    }

    public function test_get_player_details_name_type_returns_json_string_without_secrets(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $player_repo = $this->createMock( Player_Repository_Interface::class );
        $player_repo->expects( $this->once() )
            ->method( 'find_registered_player_autocomplete' )
            ->with( 'jo', 'name', 'M', null, 100 )
            ->willReturn(
                [
                    [
                        'id'                  => 50,
                        'playerId'            => 5,
                        'name'                => 'Jo Bloggs',
                        'user_email'          => 'jo@example.com',
                        'club_id'             => 100,
                        'club'                => 'Club Jo',
                        'btm'                 => '999',
                        'contactno'           => '07700',
                        'user_pass'           => '$P$secret',
                        'user_activation_key' => 'activation-secret',
                        'year_of_birth'       => '1990',
                    ],
                ]
            );

        $player_service = $this->createMock( Player_Service::class );
        $player_service->expects( $this->never() )->method( 'get_all_players' );
        $reg_service = $this->createMock( Registration_Service::class );
        $reg_service->expects( $this->never() )->method( 'get_clubs_for_player' );

        $this->player_service       = $player_service;
        $this->registration_service = $reg_service;
        $this->adapter              = $this->make_adapter(
            new Get_Player_Details_Handler( $player_repo )
        );

        $response = $this->adapter->get_player_details(
            [
                'security'      => 'valid',
                'type'          => 'name',
                'name'          => 'jo',
                'partnerGender' => 'M',
            ]
        );

        $this->assertSame( 200, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertIsString( $content );
        $decoded = json_decode( $content, true );
        $this->assertIsArray( $decoded );
        $this->assertSame( 'Jo Bloggs - Club Jo', $decoded[0]['label'] );
        $this->assertSame( 'Jo Bloggs', $decoded[0]['value'] );
        $this->assertSame( 'Jo Bloggs', $decoded[0]['name'] );
        $this->assertSame( 5, $decoded[0]['playerId'] );
        $this->assertSame( 50, $decoded[0]['id'] );
        $this->assertSame( 100, $decoded[0]['club_id'] );
        $this->assertSame( 'Club Jo', $decoded[0]['club'] );
        $this->assertSame( '999', $decoded[0]['btm'] );
        $this->assertSame( '07700', $decoded[0]['contactno'] );
        $this->assertSame( 'jo@example.com', $decoded[0]['user_email'] );
        $this->assertSame(
            [ 'label', 'value', 'name', 'id', 'playerId', 'btm', 'contactno', 'user_email', 'club_id', 'club' ],
            array_keys( $decoded[0] )
        );
        $this->assertStringNotContainsString( 'user_pass', $content );
        $this->assertStringNotContainsString( 'user_activation_key', $content );
        $this->assertStringNotContainsString( 'secret', $content );
        $this->assertStringNotContainsString( 'year_of_birth', $content );
    }

    public function test_get_player_details_empty_name_returns_empty_json_array(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $player_repo = $this->createMock( Player_Repository_Interface::class );
        $player_repo->expects( $this->never() )->method( 'find_registered_player_autocomplete' );
        $player_service = $this->createMock( Player_Service::class );
        $player_service->expects( $this->never() )->method( 'get_all_players' );

        $this->player_service = $player_service;
        $this->adapter        = $this->make_adapter(
            new Get_Player_Details_Handler( $player_repo )
        );

        $response = $this->adapter->get_player_details(
            [
                'security' => 'valid',
                'type'     => 'name',
                'name'     => '',
            ]
        );

        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( '[]', $response->get_content() );
        $this->assertSame( [], json_decode( (string) $response->get_content(), true ) );
    }

    public function test_update_player_nonce_failure_returns_403(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $response = $this->adapter->update_player( [ 'racketmanager_nonce' => 'invalid' ] );
        $this->assertSame( 403, $response->get_status_code() );
    }

    public function test_nonce_failure_missing_nonce_returns_403_with_generic_problem_message(): void {
        // Missing nonce entirely from request array
        $response = $this->adapter->update_player( [] );
        $this->assertSame( 403, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertStringContainsString( 'There was a problem with your request', $content->msg );
    }

    public function test_nonce_failure_invalid_nonce_returns_403_with_expired_invalid_message(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $response = $this->adapter->update_player( [ 'racketmanager_nonce' => 'invalid_token' ] );
        $this->assertSame( 403, $response->get_status_code() );
        $content = $response->get_content();
        $this->assertStringContainsString( 'expired or is invalid', $content->msg );
    }

    public function test_cup_entry_success_when_logged_in_maps_dto(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $request = [
            'racketmanager_nonce' => 'valid',
            'competitionId'       => 5,
            'season'              => '2026',
            'clubId'              => 12,
            'user_id'             => 999,
            'is_admin'            => true,
            'commentDetails'      => 'Entering cup',
            'acceptance'          => '1',
            'event'               => [ 101 ],
            'team'                => [ 101 => 201 ],
            'captain'             => [ 101 => 'Alice Captain' ],
            'captainId'           => [ 101 => 301 ],
            'contactno'           => [ 101 => '01234567890' ],
            'contactemail'        => [ 101 => 'alice@example.com' ],
            'matchday'            => [ 101 => 2 ],
            'matchtime'           => [ 101 => '18:30' ],
        ];

        $entry_service = $this->createMock( Competition_Entry_Service::class );
        $entry_service->expects( $this->once() )
            ->method( 'request_cup_entry' )
            ->with(
                $this->callback(
                    function ( Cup_Entry_Request_DTO $dto ) {
                        return $dto->competition_id === 5 // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->season === '2026' // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->club_id === 12 // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->user_id === 7 // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->is_admin === false // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->comments === 'Entering cup' // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->acceptance === true // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && isset( $dto->events_entered[101] )
                        && $dto->events_entered[101]->team_id === 201 // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->events_entered[101]->captain_id === 301 // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->events_entered[101]->email === 'alice@example.com'; // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                    }
                )
            )
            ->willReturn( true );

        $this->competition_entry_service = $entry_service;
        $this->adapter                   = $this->make_adapter();

        $response = $this->adapter->cup_entry( $request );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'Cup entry complete', $response->get_content() );
    }

    public function test_cup_entry_validation_failure_returns_field_errors(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $entry_service = $this->createMock( Competition_Entry_Service::class );
        $entry_service->expects( $this->once() )
            ->method( 'request_cup_entry' )
            ->willThrowException( new Validation_Failed_Exception( [ 'event' => 'Pick an event', 'captain' => 'Captain needed' ] ) );
        $this->competition_entry_service = $entry_service;
        $this->adapter                   = $this->make_adapter();

        $response = $this->adapter->cup_entry( [ 'racketmanager_nonce' => 'valid', 'competitionId' => 5, 'season' => '2026', 'clubId' => 12 ] );

        $this->assertSame( 400, $response->get_status_code() );
        $details = $response->get_content();
        $this->assertSame( 'Errors in cup entry form', $details->msg );
        $this->assertSame( [ 'event', 'captain' ], $details->err_flds );
        $this->assertSame( [ 'Pick an event', 'Captain needed' ], $details->err_msgs );
    }

    public function test_league_entry_validation_failure_returns_field_errors(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $entry_service = $this->createMock( Competition_Entry_Service::class );
        $entry_service->expects( $this->once() )
            ->method( 'request_league_entry' )
            ->willThrowException( new Validation_Failed_Exception( [ 'event' => 'Pick an event', 'captain' => 'Captain needed' ] ) );
        $this->competition_entry_service = $entry_service;
        $this->adapter                   = $this->make_adapter();

        $response = $this->adapter->league_entry( [ 'racketmanager_nonce' => 'valid', 'competitionId' => 5, 'season' => '2026', 'clubId' => 12 ] );

        $this->assertSame( 400, $response->get_status_code() );
        $details = $response->get_content();
        $this->assertSame( 'Errors in league entry form', $details->msg );
        $this->assertSame( [ 'event', 'captain' ], $details->err_flds );
        $this->assertSame( [ 'Pick an event', 'Captain needed' ], $details->err_msgs );
    }

    /**
     * A service exception mixing coded errors (with context) and legacy prose.
     *
     * @return Validation_Failed_Exception
     */
    private function coded_entry_exception(): Validation_Failed_Exception {
        return new Validation_Failed_Exception(
            [
                'contactemail-1'     => 'email_used_by',
                'club'               => 'Club not found',
                'numCourtsAvailable' => 'not_enough_courts',
            ],
            null,
            400,
            null,
            [
                'contactemail-1'     => 'email_used_by',
                'numCourtsAvailable' => 'not_enough_courts',
            ],
            [],
            [
                'contactemail-1'     => [ 'name' => 'Jo Bloggs' ],
                'numCourtsAvailable' => [ 'match_day' => '1', 'match_time' => '19:00', 'courts_needed' => 4.0 ],
            ]
        );
    }

    public function test_cup_entry_coded_validation_failure_maps_codes_to_text(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $entry_service = $this->createMock( Competition_Entry_Service::class );
        $entry_service->expects( $this->once() )->method( 'request_cup_entry' )->willThrowException( $this->coded_entry_exception() );
        $this->competition_entry_service = $entry_service;
        $this->adapter                   = $this->make_adapter();

        $response = $this->adapter->cup_entry( [ 'racketmanager_nonce' => 'valid', 'competitionId' => 5, 'season' => '2026', 'clubId' => 12 ] );

        $this->assertSame( 400, $response->get_status_code() );
        $details = $response->get_content();
        $this->assertSame( 'Errors in cup entry form', $details->msg );
        $this->assertSame( [ 'contactemail-1', 'club', 'numCourtsAvailable' ], $details->err_flds );
        $this->assertSame(
            [
                'Email address already used by Jo Bloggs',
                'Club not found',
                'There are not enough courts available for Tuesday at 19:00. You need 4 courts.',
            ],
            $details->err_msgs
        );
    }

    public function test_league_entry_coded_validation_failure_maps_codes_to_text(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $entry_service = $this->createMock( Competition_Entry_Service::class );
        $entry_service->expects( $this->once() )->method( 'request_league_entry' )->willThrowException( $this->coded_entry_exception() );
        $this->competition_entry_service = $entry_service;
        $this->adapter                   = $this->make_adapter();

        $response = $this->adapter->league_entry( [ 'racketmanager_nonce' => 'valid', 'competitionId' => 5, 'season' => '2026', 'clubId' => 12 ] );

        $this->assertSame( 400, $response->get_status_code() );
        $details = $response->get_content();
        $this->assertSame( 'Errors in league entry form', $details->msg );
        $this->assertSame( [ 'contactemail-1', 'club', 'numCourtsAvailable' ], $details->err_flds );
        $this->assertSame(
            [
                'Email address already used by Jo Bloggs',
                'Club not found',
                'There are not enough courts available for Tuesday at 19:00. You need 4 courts.',
            ],
            $details->err_msgs
        );
    }

    public function test_cup_entry_unauthorised_club_returns_club_field_error(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $players = $this->createStub( \Racketmanager\Application\Player\Ports\Player_Club_Association_Interface::class );
        $players->method( 'find_all_associated_clubs' )->willReturn( [] );
        $settings = $this->createStub( Settings_Service_Interface::class );
        $settings->method( 'get_field' )->willReturn( 'secretary' );
        $this->authorizer_override = new Submit_Club_Entry_Authorizer(
            new Club_Entry_Selection_Service( $this->createStub( \Racketmanager\Application\Club\Ports\Club_Query_Service_Interface::class ), $players ),
            $settings
        );
        $entry_service = $this->createMock( Competition_Entry_Service::class );
        $entry_service->expects( $this->never() )->method( 'request_cup_entry' );
        $this->competition_entry_service = $entry_service;
        $this->adapter                   = $this->make_adapter();

        $response = $this->adapter->cup_entry( [ 'racketmanager_nonce' => 'valid', 'competitionId' => 5, 'season' => '2026', 'clubId' => 12 ] );

        $this->assertSame( 400, $response->get_status_code() );
        $details = $response->get_content();
        $this->assertSame( [ 'club' ], $details->err_flds );
        $this->assertSame( [ 'User not authorised for club entry for this competition' ], array_values( (array) $details->err_msgs ) );
    }

    public function test_league_entry_unauthorised_club_returns_club_field_error(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $players = $this->createStub( \Racketmanager\Application\Player\Ports\Player_Club_Association_Interface::class );
        $players->method( 'find_all_associated_clubs' )->willReturn( [] );
        $settings = $this->createStub( Settings_Service_Interface::class );
        $settings->method( 'get_field' )->willReturn( 'secretary' );
        $this->authorizer_override = new Submit_Club_Entry_Authorizer(
            new Club_Entry_Selection_Service( $this->createStub( \Racketmanager\Application\Club\Ports\Club_Query_Service_Interface::class ), $players ),
            $settings
        );
        $entry_service = $this->createMock( Competition_Entry_Service::class );
        $entry_service->expects( $this->never() )->method( 'request_league_entry' );
        $this->competition_entry_service = $entry_service;
        $this->adapter                   = $this->make_adapter();

        $response = $this->adapter->league_entry( [ 'racketmanager_nonce' => 'valid', 'competitionId' => 5, 'season' => '2026', 'clubId' => 12 ] );

        $this->assertSame( 400, $response->get_status_code() );
        $details = $response->get_content();
        $this->assertSame( [ 'club' ], $details->err_flds );
        $this->assertSame( [ 'User not authorised for club entry for this competition' ], array_values( (array) $details->err_msgs ) );
    }

    public function test_cup_entry_fails_when_not_logged_in(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = false;
        $GLOBALS['wp_stubs_get_current_user_id'] = 0;
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $response = $this->adapter->cup_entry( [ 'racketmanager_nonce' => 'valid' ] );
        $this->assertSame( 400, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertTrue( $data->error );
    }

    public function test_cup_entry_nonce_failure_returns_403(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $response = $this->adapter->cup_entry( [ 'racketmanager_nonce' => 'invalid' ] );
        $this->assertSame( 403, $response->get_status_code() );
    }

    public function test_league_entry_success_when_logged_in_maps_dto(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $request = [
            'racketmanager_nonce' => 'valid',
            'competitionId'       => 6,
            'season'              => '2026',
            'clubId'              => 14,
            'user_id'             => 999,
            'is_admin'            => true,
            'numCourtsAvailable'  => 4,
            'commentDetails'      => 'League comments',
            'acceptance'          => '1',
            'competition_events'  => '201,202',
            'event'               => [ 201 ],
            'teamEvent'           => [ 201 => [ 501 ] ],
            'teamEventTitle'      => [ 201 => [ 501 => 'Men A' ] ],
            'teamEventLeague'     => [ 201 => [ 501 => 1 ] ],
            'captain'             => [ 201 => [ 501 => 'Bob Captain' ] ],
            'captainId'           => [ 201 => [ 501 => 601 ] ],
            'contactno'           => [ 201 => [ 501 => '07700900222' ] ],
            'contactemail'        => [ 201 => [ 501 => 'bob@example.com' ] ],
            'matchday'            => [ 201 => [ 501 => 3 ] ],
            'matchtime'           => [ 201 => [ 501 => '19:30' ] ],
        ];

        $entry_service = $this->createMock( Competition_Entry_Service::class );
        $entry_service->expects( $this->once() )
            ->method( 'request_league_entry' )
            ->with(
                $this->callback(
                    function ( League_Entry_Request_DTO $dto ) {
                        return $dto->competition_id === 6 // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->season === '2026' // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->club_id === 14 // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->user_id === 7 // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->is_admin === false // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->num_courts_available === 4 // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->comments === 'League comments' // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->acceptance === true // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && isset( $dto->events_entered[201][501] )
                        && $dto->events_entered[201][501]->team_name === 'Men A' // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                        && $dto->events_entered[201][501]->email === 'bob@example.com'; // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda
                    }
                )
            )
            ->willReturn( true );

        $this->competition_entry_service = $entry_service;
        $this->adapter                   = $this->make_adapter();

        $response = $this->adapter->league_entry( $request );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'League entry complete', $response->get_content() );
    }

    public function test_league_entry_fails_when_not_logged_in(): void {
        $GLOBALS['wp_stubs_is_user_logged_in'] = false;
        $GLOBALS['wp_stubs_get_current_user_id'] = 0;
        $this->security_service->method( 'verify_nonce' )->willReturn( true );

        $response = $this->adapter->league_entry( [ 'racketmanager_nonce' => 'valid' ] );
        $this->assertSame( 400, $response->get_status_code() );
        $data = $response->get_content();
        $this->assertTrue( $data->error );
    }

    public function test_league_entry_nonce_failure_returns_403(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $response = $this->adapter->league_entry( [ 'racketmanager_nonce' => 'invalid' ] );
        $this->assertSame( 403, $response->get_status_code() );
    }

    public function test_show_team_edit_modal_direct_input(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $response = $this->adapter->show_team_edit_modal(
            [
                'security' => 'valid',
                'teamId'   => 1,
                'eventId'  => 2,
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'team-edit', (string) $response->get_content() );
    }

    public function test_get_event_team_match_dropdown_direct_input(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $response = $this->adapter->get_event_team_match_dropdown(
            [
                'security' => 'valid',
                'eventId'  => 2,
                'teamId'   => 1,
            ]
        );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'event-team-matches', (string) $response->get_content() );
    }

    private function season_resolver(): \Racketmanager\Application\Competition\Queries\Resolve_Valid_Target_Season {
        $clock = new class() implements \Racketmanager\Domain\Ports\Clock_Interface {
            public function now(): \DateTimeImmutable {
                return new \DateTimeImmutable( '2025-06-01' );
            }
        };
        return new \Racketmanager\Application\Competition\Queries\Resolve_Valid_Target_Season( $clock );
    }
}
