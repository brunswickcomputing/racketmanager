<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Ajax;

use Racketmanager\Tests\Helpers\League_Test_Factory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Event\Queries\Get_Team_Order_Players_Handler;
use Racketmanager\Application\Event\Queries\Get_Team_Order_Players_Query;
use Racketmanager\Application\Tournament\Commands\Create_Tournament_Payment_Handler;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Entry_Handler;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Partner_Handler;
use Racketmanager\Application\Tournament\Commands\Withdraw_Tournament_Entry_Handler;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Adapter;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Tests\Helpers\Club_Test_Factory;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

#[AllowMockObjectsWithoutExpectations]
class Ajax_Adapter_Test extends TestCase {
    use \Racketmanager\Tests\Helpers\Creates_Event_Query_Service;
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['test_current_user_id'] = 3;
    }

    protected function tearDown(): void {
        unset(
            $GLOBALS['test_competition_obj'],
            $GLOBALS['test_tournament_obj'],
            $GLOBALS['test_event_obj'],
            $GLOBALS['test_league_obj'],
            $GLOBALS['test_current_user_id']
        );
        foreach ( [ 'competition-clubs', 'tournament-overview', 'event-draw', 'league-overview' ] as $tag ) {
            remove_shortcode( $tag );
        }
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_tab_data_rejects_invalid_link_id_and_does_not_execute_callback(): void {
        $adapter = $this->create_frontend_adapter();

        $comp = Competition_Test_Factory::create(
            id: 10,
            seasons: [ '2026' => [ 'name' => '2026' ] ],
        );
        $GLOBALS['test_competition_obj'] = $comp;

        $called = false;
        $stub = function () use ( &$called ) {
            $called = true;
            return 'should not be called';
        };
        add_shortcode( 'competition-clubs', $stub );

        $response = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'competition',
                'targetId' => 10,
                'tab'      => 'clubs',
                'link_id'  => '<script>alert(1)</script>',
            ]
        );

        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'Invalid link ID', $response->get_content() );
        $this->assertFalse( $called );
    }

    public function test_tab_data_accepts_valid_link_id_and_valid_season(): void {
        $adapter = $this->create_frontend_adapter();

        $comp = Competition_Test_Factory::create(
            id: 10,
            seasons: [
                '2023' => [ 'name' => '2023', 'date_closing' => '2023-03-01' ],
                '2024' => [ 'name' => '2024', 'date_closing' => '2024-03-01' ],
                '2026' => [ 'name' => '2026', 'date_closing' => '2026-03-01' ],
            ],
        );
        $GLOBALS['test_competition_obj'] = $comp;
        $capture = new class() {
            /** @var array<string, mixed>|null */
            public ?array $args = null;
        };
        $stub = function ( array $args ) use ( $capture ) {
            $capture->args = $args;
            return 'clubs content';
        };
        add_shortcode( 'competition-clubs', $stub );

        $response = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'competition',
                'targetId' => 10,
                'tab'      => 'clubs',
                'link_id'  => 'valid-club_123',
                'season'   => '2023',
            ]
        );

        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'clubs content', $response->get_content() );
        $this->assertIsArray( $capture->args );
        $this->assertSame( '10', $this->captured_argument( $capture->args, 'id' ) );
        $this->assertSame( '2023', $this->captured_argument( $capture->args, 'season' ) );
        $this->assertSame( 'valid-club_123', $this->captured_argument( $capture->args, 'clubs' ) );
    }

    public function test_tab_data_falls_back_to_valid_season_for_manipulated_season(): void {
        $adapter = $this->create_frontend_adapter();

        $comp = Competition_Test_Factory::create(
            id: 10,
            seasons: [
                '2023' => [ 'name' => '2023', 'date_closing' => '2023-03-01' ],
                '2024' => [ 'name' => '2024', 'date_closing' => '2024-03-01' ],
                '2026' => [ 'name' => '2026', 'date_closing' => '2026-03-01' ],
            ],
        );
        $GLOBALS['test_competition_obj'] = $comp;

        $capture = new class() {
            /** @var array<string, mixed>|null */
            public ?array $args = null;
        };
        $stub = function ( array $args ) use ( $capture ) {
            $capture->args = $args;
            return 'clubs content';
        };
        add_shortcode( 'competition-clubs', $stub );

        $response = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'competition',
                'targetId' => 10,
                'tab'      => 'clubs',
                'season'   => '1999', // Not in allowed seasons
            ]
        );

        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'clubs content', $response->get_content() );
        $this->assertIsArray( $capture->args );
        $this->assertSame( '2024', $this->captured_argument( $capture->args, 'season' ) );

        $capture->args = null;
        $response = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'competition',
                'targetId' => 10,
                'tab'      => 'clubs',
            ]
        );

        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'clubs content', $response->get_content() );
        $this->assertIsArray( $capture->args );
        $this->assertSame( '2024', $this->captured_argument( $capture->args, 'season' ) );
    }

    public function test_tab_data_returns_not_found_for_unknown_competition_without_dispatch(): void {
        $adapter = $this->create_frontend_adapter();

        $called = false;
        add_shortcode(
            'competition-clubs',
            static function () use ( &$called ): string {
                $called = true;
                return 'should not be called';
            }
        );

        $response = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'competition',
                'targetId' => 999,
                'tab'      => 'clubs',
                'season'   => '2023',
            ]
        );

        $this->assertSame( 'Competition not found', $response->get_content() );
        $this->assertFalse( $called );
    }

    public function test_tab_data_allows_event_with_invalid_season_using_event_fallback(): void {
        $adapter = $this->create_frontend_adapter();
        $seasons = [
            '2023' => [ 'name' => '2023', 'date_closing' => '2023-03-01' ],
            '2024' => [ 'name' => '2024', 'date_closing' => '2024-03-01', 'entry_events' => [ 31 ] ],
            '2026' => [ 'name' => '2026', 'date_closing' => '2026-03-01' ],
        ];
        $competition = Competition_Test_Factory::create(
            id: 10,
            seasons: $seasons,
            current_season: $seasons['2024'],
        );
        $event = new Event();
        $event->set_id( 31 );
        $event->set_competition( $competition );
        $event->set_seasons( [ '2024' => [ 'name' => '2024' ] ] );
        $event->set_current_season( [ 'name' => '2024' ] );
        $GLOBALS['test_event_obj'] = $event;

        $passed_args = null;
        add_shortcode(
            'event-matches',
            static function ( $args ) use ( &$passed_args ): string {
                $passed_args = $args;
                return 'event matches content';
            }
        );

        $response = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'event',
                'targetId' => 31,
                'tab'      => 'matches',
                'season'   => '1999',
            ]
        );

        $this->assertSame( 'event matches content', $response->get_content() );
        $this->assertIsArray( $passed_args );
        $this->assertArrayNotHasKey( 'season', $passed_args );
    }

    private function allowing_competition( bool $allowed ): \Racketmanager\Domain\Competition\Competition {
        $competition = $this->createStub( \Racketmanager\Domain\Competition\Competition::class );
        $competition->method( 'is_event_allowed' )->willReturn( $allowed );
        return $competition;
    }

    public function test_tab_data_rejects_event_not_on_allowlist(): void {
        $adapter = $this->create_frontend_adapter();
        $event   = new Event();
        $event->set_id( 31 );
        $event->set_competition( $this->allowing_competition( false ) );
        $GLOBALS['test_event_obj'] = $event;
        $res = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'event',
                'targetId' => 31,
                'tab'      => 'matches',
                'season'   => '2026',
            ]
        );
        $this->assertSame( 'Event not found for competition', (string) $res->get_content() );
    }

    public function test_tab_data_validates_event_target_with_json_seasons(): void {
        $adapter = $this->create_frontend_adapter();

        // Real event instance / stub where seasons property is stored as a JSON string
        $event = $this->getMockBuilder( Event::class )->disableOriginalConstructor()->onlyMethods( array( 'get_seasons' ) )->getMock();
        $event->set_id( 20 );
        $event->set_competition( $this->allowing_competition( true ) );
        $event->set_seasons( [ '2026' => [ 'name' => '2026' ], '2025' => [ 'name' => '2025' ] ] );
        $event->method( 'get_seasons' )->willReturn( [ '2026' => [ 'name' => '2026' ], '2025' => [ 'name' => '2025' ] ] );
        $GLOBALS['test_event_obj'] = $event;

        $passed_args = null;
        $stub = function ( $args ) use ( &$passed_args ) {
            $passed_args = $args;
            return 'event draw content';
        };
        add_shortcode( 'event-draw', $stub );

        // Valid season matches
        $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'event',
                'targetId' => 20,
                'tab'      => 'draw',
                'link_id'  => 'draw_link',
                'season'   => '2026',
            ]
        );
        $this->assertSame( '2026', $passed_args['season'] ?? null );

        // Forged season fails closed and is omitted
        $passed_args = [];
        $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'event',
                'targetId' => 20,
                'tab'      => 'draw',
                'link_id'  => 'draw_link',
                'season'   => 'forged_season',
            ]
        );
        $this->assertArrayNotHasKey( 'season', $passed_args );
    }

    public function test_tab_data_loads_league_event_through_injected_event_repository_when_only_event_id_is_known(): void {
        $event = $this->getMockBuilder( Event::class )->disableOriginalConstructor()->onlyMethods( array( 'get_seasons' ) )->getMock();
        $event->set_id( 30 );
        $event->method( 'get_seasons' )->willReturn( [ '2026' => [ 'name' => '2026' ] ] );

        $event_repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\Event_Repository_Interface::class );
        $event_repository->expects( $this->exactly( 2 ) )->method( 'find_by_id' )->with( 30 )->willReturn( $event );

        $adapter = $this->create_frontend_adapter( $event_repository );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 1', 'event_id' => 30 ] );
        League_Test_Factory::set_property( $league, 'event', null );
        $this->assertNull( $league->event );
        $GLOBALS['wp_stubs_leagues'][50] = $league;

        $passed_args = null;
        $stub = function ( $args ) use ( &$passed_args ) {
            $passed_args = $args;
            return 'league overview content';
        };
        add_shortcode( 'standings', $stub );

        $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'league',
                'targetId' => 50,
                'tab'      => 'standings',
                'link_id'  => 'league_link',
                'season'   => '2026',
            ]
        );
        $this->assertSame( '2026', $passed_args['season'] ?? null );

        $passed_args = [];
        $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'league',
                'targetId' => 50,
                'tab'      => 'standings',
                'link_id'  => 'league_link',
                'season'   => '2025',
            ]
        );
        $this->assertArrayNotHasKey( 'season', $passed_args );
    }

    public function test_tab_data_validates_league_target_with_event_json_seasons(): void {
        $adapter = $this->create_frontend_adapter();

        $event = $this->getMockBuilder( Event::class )->disableOriginalConstructor()->onlyMethods( array( 'get_seasons' ) )->getMock();
        $event->set_id( 30 );
        $event->set_seasons( [ '2026' => [ 'name' => '2026' ] ] );
        $event->method( 'get_seasons' )->willReturn( [ '2026' => [ 'name' => '2026' ] ] );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 1' ] );
        League_Test_Factory::set_property( $league, 'event', $event );
        $GLOBALS['wp_stubs_leagues'][50] = $league;

        $passed_args = null;
        $stub = function ( $args ) use ( &$passed_args ) {
            $passed_args = $args;
            return 'league overview content';
        };
        add_shortcode( 'standings', $stub );

        // Valid season
        $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'league',
                'targetId' => 50,
                'tab'      => 'standings',
                'link_id'  => 'league_link',
                'season'   => '2026',
            ]
        );
        $this->assertSame( '2026', $passed_args['season'] ?? null );

        // Forged season
        $passed_args = [];
        $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'league',
                'targetId' => 50,
                'tab'      => 'standings',
                'link_id'  => 'league_link',
                'season'   => 'forged',
            ]
        );
        $this->assertArrayNotHasKey( 'season', $passed_args );
    }

    public function test_tab_data_validates_tournament_target_season(): void {
        $adapter = $this->create_frontend_adapter();

        $tournament = new Tournament();
        $tournament->set_id( 5 );
        $tournament->set_season( '2026' );
        $GLOBALS['test_tournament_obj'] = $tournament;

        $capture = new class() {
            /** @var array<string, mixed>|null */
            public ?array $args = null;
        };
        $stub = function ( array $args ) use ( $capture ) {
            $capture->args = $args;
            return 'tournament overview';
        };
        add_shortcode( 'tournament-overview', $stub );

        // Matching season passes
        $response = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'tournament',
                'targetId' => 5,
                'tab'      => 'overview',
                'season'   => '2026',
            ]
        );
        $this->assertSame( 'tournament overview', $response->get_content() );
        $this->assertIsArray( $capture->args );
        $this->assertSame( '2026', $this->captured_argument( $capture->args, 'season' ) );

        // Mismatched season is filtered out
        $capture->args = null;
        $response = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'tournament',
                'targetId' => 5,
                'tab'      => 'overview',
                'season'   => '2024',
            ]
        );
        $this->assertSame( 'tournament overview', $response->get_content() );
        $this->assertIsArray( $capture->args );
        $this->assertSame( '2026', $this->captured_argument( $capture->args, 'season' ) );
    }

    public function test_tab_data_handles_unknown_target_and_invalid_tab(): void {
        $adapter = $this->create_frontend_adapter();

        $res1 = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'unknown_target',
            ]
        );
        $this->assertSame( 'Invalid target', $res1->get_content() );

        $res_no_target = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
            ]
        );
        $this->assertSame( 'Target ref not found', $res_no_target->get_content() );

        $comp = Competition_Test_Factory::create( id: 10 );
        $GLOBALS['test_competition_obj'] = $comp;

        $res2 = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'competition',
                'targetId' => 10,
                'tab'      => 'invalid_tab_name',
            ]
        );
        $this->assertSame( 'Tab not valid', $res2->get_content() );
    }

    public function test_tab_data_dispatches_via_template_tag_dispatcher_when_function_not_defined(): void {
        $adapter = $this->create_frontend_adapter();

        $comp = Competition_Test_Factory::create( id: 10 );
        $GLOBALS['test_competition_obj'] = $comp;

        // Competition tab 'overview'
        $res = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'competition',
                'targetId' => 10,
                'tab'      => 'overview',
            ]
        );
        $this->assertStringContainsString( "[competition-overview id='10']", (string) $res->get_content() );

        // League tab 'standings'
        $league = League_Test_Factory::from_object( (object) [ 'id' => 20, 'title' => 'Division 1' ] );
        $GLOBALS['wp_stubs_leagues'][20] = $league;
        $res_league = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'league',
                'targetId' => 20,
                'tab'      => 'standings',
            ]
        );
        $this->assertStringContainsString( 'league_id=\'20\'', (string) $res_league->get_content() );
        $this->assertStringContainsString( '[standings', (string) $res_league->get_content() );

        // Event tab 'matches'
        $event = new Event();
        $event->set_id( 30 );
        $event->set_competition( $this->allowing_competition( true ) );
        $GLOBALS['test_event_obj'] = $event;
        $res_event = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'event',
                'targetId' => 30,
                'tab'      => 'matches',
            ]
        );
        $this->assertStringContainsString( "[event-matches id='30']", (string) $res_event->get_content() );

        // Tournament tab 'order_of_play'
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 40 );
        $GLOBALS['test_tournament_obj'] = $tournament;
        $res_tourn = $adapter->tab_data(
            [
                'security' => 'valid_nonce',
                'target'   => 'tournament',
                'targetId' => 40,
                'tab'      => 'order_of_play',
            ]
        );
        $this->assertStringContainsString( "[orderofplay id='40']", (string) $res_tourn->get_content() );

        // Competition tab 'order_of_play' maps to orderofplay with competition_id (never id).
        $res_oop = $adapter->tab_data( [ 'security' => 'valid_nonce', 'target' => 'competition', 'targetId' => 10, 'tab' => 'order_of_play' ] );
        $oop     = (string) $res_oop->get_content();
        $this->assertStringContainsString( "[orderofplay competition_id='10']", $oop );
        $this->assertStringNotContainsString( "id='10'", str_replace( "competition_id='10'", '', $oop ) );
        $this->assertStringNotContainsString( 'competition-order_of_play', $oop );

        // Combinations that map to no registered shortcode are rejected rather than output as raw text.
        $res_bad = $adapter->tab_data( [ 'security' => 'valid_nonce', 'target' => 'competition', 'targetId' => 10, 'tab' => 'standings' ] );
        $this->assertSame( 'Tab not valid', (string) $res_bad->get_content() );
    }

    public function test_tournament_ajax_adapter_returns_400_with_season_error(): void {
        $sec_service  = $this->createStub( Security_Service_Interface::class );
        $sec_service->method( 'verify_nonce' )->willReturn( true );

        $resp_factory = $this->createStub( Json_Response_Factory_Interface::class );
        $resp_factory->method( 'create_error_response' )->willReturnCallback(
            static function ( $content, $status = null ) {
                return new Json_Result( $content, $status ?? 400 );
            }
        );

        $entry_service = $this->createStub( Competition_Entry_Service::class );
        $entry_service->method( 'request_tournament_entry' )->willThrowException(
            new Validation_Failed_Exception( array( 'season' => 'Season does not match this tournament' ) )
        );
        $tournament = $this->createStub( Tournament::class );
        $tournament_service = $this->createStub( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );

        $adapter = new Tournament_Ajax_Adapter(
            $sec_service,
            $resp_factory,
            withdraw_tournament_entry_handler: new Withdraw_Tournament_Entry_Handler( $entry_service ),
            create_tournament_payment_handler: new Create_Tournament_Payment_Handler( $this->createStub( Finance_Service::class ) ),
            submit_tournament_partner_handler: new Submit_Tournament_Partner_Handler( $entry_service ),
            submit_tournament_entry_handler: new Submit_Tournament_Entry_Handler( $entry_service ),
            tournament_service: $tournament_service
        );

        $response = $adapter->tournament_entry_request(
            [
                'racketmanager_nonce' => 'valid_nonce',
                'tournament_id'       => 8,
                'playerId'            => 3,
                'season'              => '2025',
            ]
        );

        $this->assertSame( 400, $response->get_status_code() );
        $details = $response->get_content();
        $this->assertIsObject( $details );
        $this->assertTrue( $details->error );
        $this->assertContains( 'season', $details->err_flds );
    }

    public function test_team_order_players_gender_inclusive_for_senior_and_open_events(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $club_service = $this->createStub( Club_Service::class );
        $reg_service  = $this->createMock( Registration_Service::class );
        $settings_service = $this->createStub( Settings_Service::class );
        $settings_service->method( 'get_category' )->willReturn( [ 'ageLimitCheck' => true ] );

        $comp = $this->getMockBuilder( Competition::class )
            ->disableOriginalConstructor()
            ->onlyMethods( [ 'is_event_allowed' ] )
            ->getMock();
        $comp->set_id( 10 );
        $comp->method( 'is_event_allowed' )->willReturn( true );

        // 1. Test Senior ('S') event type
        $event_s = new Event();
        $event_s->set_id( 77 );
        $event_s->set_type( 'SD' ); // Senior Open Doubles
        $event_s->set_age_limit( '45' );
        $event_s->set_age_offset( '5' );
        $event_s->set_competition_id( 10 );
        $event_s->set_competition( $comp );
        $event_s->set_current_season( [ 'name' => '2026' ] );

        $club = Club_Test_Factory::create( id: 100 );
        $club_service->method( 'get_club' )->willReturn( $club );
        $club_service->method( 'can_user_update_as_captain' )->willReturn( true );

        $comp_service->method( 'get_event_by_id' )->willReturnCallback(
            // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Callback matches the service signature; the fixture does not depend on the requested id.
            function ( $id ) use ( $event_s ) {
                return $event_s;
            }
        );

        // Expect gender = null, min_age = 45 for 'S' event
        $reg_service->expects( $this->once() )
            ->method( 'get_registered_players_list' )
            ->with( 'active', null, 100, null, true, null, 45 )
            ->willReturn( [ (object) [ 'id' => 1, 'name' => 'Senior Player' ] ] );

        $handler = new Get_Team_Order_Players_Handler( $comp_service, $club_service, $club_service, $reg_service, $settings_service, $this->event_query_service() );
        $vm = $handler->handle( new Get_Team_Order_Players_Query( event_id: 77, club_id: 100 ) );

        $this->assertFalse( $vm->is_error() );
        $this->assertArrayHasKey( 'x', $vm->vars['club_players'] );
        $this->assertCount( 1, $vm->vars['club_players']['x'] );
    }

    public function test_team_order_players_gender_inclusive_for_open_events(): void {
        $comp_service = $this->createStub( Competition_Service::class );
        $club_service = $this->createStub( Club_Service::class );
        $reg_service  = $this->createMock( Registration_Service::class );
        $settings_service = $this->createStub( Settings_Service::class );
        $settings_service->method( 'get_category' )->willReturn( [ 'ageLimitCheck' => false ] );

        $comp = $this->getMockBuilder( Competition::class )
            ->disableOriginalConstructor()
            ->onlyMethods( [ 'is_event_allowed' ] )
            ->getMock();
        $comp->set_id( 10 );
        $comp->method( 'is_event_allowed' )->willReturn( true );

        // 2. Test Open ('O') event type
        $event_o = new Event();
        $event_o->set_id( 88 );
        $event_o->set_type( 'OD' ); // Open Doubles
        $event_o->set_age_limit( null );
        $event_o->set_competition_id( 10 );
        $event_o->set_competition( $comp );
        $event_o->set_current_season( [ 'name' => '2026' ] );

        $club = Club_Test_Factory::create( id: 100 );
        $club_service->method( 'get_club' )->willReturn( $club );
        $club_service->method( 'can_user_update_as_captain' )->willReturn( true );

        $comp_service->method( 'get_event_by_id' )->willReturn( $event_o );

        // Expect gender = null for 'O' event
        $reg_service->expects( $this->once() )
            ->method( 'get_registered_players_list' )
            ->with( 'active', null, 100, null, true, null, null )
            ->willReturn( [ (object) [ 'id' => 2, 'name' => 'Open Player' ] ] );

        $handler = new Get_Team_Order_Players_Handler( $comp_service, $club_service, $club_service, $reg_service, $settings_service, $this->event_query_service() );
        $vm = $handler->handle( new Get_Team_Order_Players_Query( event_id: 88, club_id: 100 ) );

        $this->assertFalse( $vm->is_error() );
        $this->assertArrayHasKey( 'x', $vm->vars['club_players'] );
        $this->assertCount( 1, $vm->vars['club_players']['x'] );
    }

    private function captured_argument( mixed $args, string $key ): mixed {
        return is_array( $args ) ? ( $args[ $key ] ?? null ) : null;
    }

    private function create_frontend_adapter( ?\Racketmanager\Domain\Competition\Ports\Event_Repository_Interface $event_repository = null ): Frontend_Ajax_Adapter {
        $sec_service  = $this->createStub( Security_Service_Interface::class );
        $sec_service->method( 'verify_nonce' )->willReturn( true );

        $resp_factory = $this->createStub( Json_Response_Factory_Interface::class );
        $resp_factory->method( 'create_raw_response' )->willReturnCallback(
            static function ( $content, $status = null ) {
                return new Json_Result( $content, $status ?? 200 );
            }
        );

        $comp_service = $this->createStub( Competition_Service::class );
        $comp_service->method( 'get_by_id' )->willReturnCallback(
            // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Callback matches the service signature; the fixed fixture does not use the id.
            function ( $id ) {
                if ( isset( $GLOBALS['test_competition_obj'] ) ) {
                      return $GLOBALS['test_competition_obj'];
                }
                throw new Competition_Not_Found_Exception( 'Competition not found' );
            }
        );
        $comp_service->method( 'get_event_by_id' )->willReturnCallback(
            // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Callback matches the service signature; the fixed fixture does not use the id.
            function ( $id ) {
                if ( isset( $GLOBALS['test_event_obj'] ) ) {
                      return $GLOBALS['test_event_obj'];
                }
                throw new Event_Not_Found_Exception( 'Event not found' );
            }
        );

        $entry_service = $this->createStub( Competition_Entry_Service::class );
        $team_service  = $this->createStub( Team_Service::class );
        $player_service = $this->createStub( Player_Service::class );
        $reg_service   = $this->createStub( Registration_Service::class );
        $club_service  = $this->createStub( Club_Service::class );
        $tourn_service = $this->createStub( Tournament_Service::class );
        $tourn_service->method( 'get_tournament' )->willReturnCallback(
            // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Callback matches the service signature; the fixed fixture does not use the id.
            function ( $id ) {
                if ( isset( $GLOBALS['test_tournament_obj'] ) ) {
                      return $GLOBALS['test_tournament_obj'];
                }
                throw new Tournament_Not_Found_Exception( 'Tournament not found' );
            }
        );

        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );

        $league_repo = $this->createStub( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class );
        $league_repo->method( 'find_by_id' )->willReturnCallback(
            static fn( $id ) => $GLOBALS['wp_stubs_leagues'][ (int) $id ] ?? null
        );

        return new Frontend_Ajax_Adapter(
            $sec_service,
            $resp_factory,
            $comp_service,
            $team_service,
            $reg_service,
            $tourn_service,
            $fixture_repo,
            $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class ),
            search_players_handler: $this->createStub( \Racketmanager\Application\Player\Queries\Search_Players_Handler::class ),
            get_player_details_handler: new \Racketmanager\Application\Player\Queries\Get_Player_Details_Handler(
                $this->createStub( \Racketmanager\Domain\Player\Ports\Player_Repository_Interface::class )
            ),
            submit_cup_entry_handler: new \Racketmanager\Application\Competition\Commands\Submit_Cup_Entry_Handler(
                $entry_service,
                new \Racketmanager\Application\Competition\Commands\Submit_Club_Entry_Authorizer(
                    $this->createStub( \Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service::class ),
                    $this->createStub( \Racketmanager\Application\Ports\Settings_Service_Interface::class )
                )
            ),
            submit_league_entry_handler: new \Racketmanager\Application\Competition\Commands\Submit_League_Entry_Handler(
                $entry_service,
                new \Racketmanager\Application\Competition\Commands\Submit_Club_Entry_Authorizer(
                    $this->createStub( \Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service::class ),
                    $this->createStub( \Racketmanager\Application\Ports\Settings_Service_Interface::class )
                )
            ),
            update_player_handler: new \Racketmanager\Application\Player\Commands\Update_Player_Handler( $player_service ),
            team_repository: $this->createStub( \Racketmanager\Domain\Team\Ports\Team_Repository_Interface::class ),
            player_repository: $this->createStub( \Racketmanager\Domain\Player\Ports\Player_Repository_Interface::class ),
            season_resolver: $this->season_resolver(),
            league_repository: $league_repo,
            event_repository: $event_repository ?? $this->createStub( \Racketmanager\Domain\Competition\Ports\Event_Repository_Interface::class )
        );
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
