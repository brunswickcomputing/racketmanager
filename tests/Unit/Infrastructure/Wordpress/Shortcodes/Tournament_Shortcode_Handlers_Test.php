<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use PHPUnit\Framework\TestCase;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Tests\Helpers\Creates_Test_Container;
use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use Racketmanager\Application\Tournament\Queries\Get_Latest_Tournament_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Latest_Tournament_Query;
use Racketmanager\Application\Tournament\Queries\Get_Order_Of_Play_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Order_Of_Play_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Draws_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Draws_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Events_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Events_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Match_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Match_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Matches_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Matches_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Overview_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Overview_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Players_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Players_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Winners_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Winners_Query;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Withdrawal_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Withdrawal_Query;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Event_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Entry_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Parser;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Tournament_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Order_Of_Play_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Repositories\Competition_Repository;
use Racketmanager\Repositories\Fixture_Repository;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use stdClass;

class Tournament_Shortcode_Handlers_Test extends TestCase {
    use Creates_Test_Container;

    private Tournament_Service $tournament_service;
    private Tournament_Shortcode_Adapter $adapter;

    protected function setUp(): void {
        parent::setUp();
        $this->tournament_service = $this->createStub( Tournament_Service::class );
        $this->adapter            = new Tournament_Shortcode_Adapter(
            new Tournament_Presenter(),
            new Player_Presenter(),
            new Wp_Http_Request()
        );
    }

    // -------------------------------------------------------------------------
    // 1. Get_Tournament_Handler
    // -------------------------------------------------------------------------

    public function test_tournament_handler_missing_tournament_delegates_to_latest_with_active(): void {
        $active_tournament = $this->createStub( Tournament::class );
        $active_tournament->method( 'get_name' )->willReturn( 'Summer Open' );

        $this->tournament_service->method( 'get_active_tournament' )->willReturn( $active_tournament );

        $latest_handler = new Get_Latest_Tournament_Handler( $this->tournament_service );
        $handler        = new Get_Tournament_Handler( $this->tournament_service, $this->tournament_service, new \Racketmanager\Tests\Support\Null_Current_Post(), $latest_handler );

        $result = $handler->handle( new Get_Tournament_Query() );
        $vm     = $this->adapter->present_tournament( $result );
        $this->assertTrue( $vm->is_raw_html() );
        $this->assertStringContainsString( 'location.href = "/tournament/summer-open/"', $vm->raw_html );
    }

    public function test_tournament_handler_missing_tournament_delegates_to_latest_without_active(): void {
        $this->tournament_service->method( 'get_active_tournament' )->willReturn( null );

        $latest_handler = new Get_Latest_Tournament_Handler( $this->tournament_service );
        $handler        = new Get_Tournament_Handler( $this->tournament_service, $this->tournament_service, new \Racketmanager\Tests\Support\Null_Current_Post(), $latest_handler );

        $result = $handler->handle( new Get_Tournament_Query() );
        $vm     = $this->adapter->present_tournament( $result );
        $this->assertTrue( $vm->is_raw_html() );
        $this->assertStringContainsString( 'location.href = "/tournaments/"', $vm->raw_html );
    }

    public function test_tournament_handler_success_with_details(): void {
        $tournament = new Tournament();
        $tournament->set_season( '2026' );

        $competition = Competition_Test_Factory::create();
        $competition->set_age_group( 'seniors' );

        $club = $this->createStub( Club::class );
        $club->method( 'get_shortcode' )->willReturn( 'WTC' );

        $details = new Tournament_Details_DTO( $tournament, $competition, $club );

        $this->tournament_service->method( 'get_tournament_with_details' )
            ->willReturn( $details );

        $this->tournament_service->method( 'get_tournaments' )
            ->willReturn( [ $details ] );

        $handler = new Get_Tournament_Handler( $this->tournament_service, $this->tournament_service, new \Racketmanager\Tests\Support\Null_Current_Post() );
        $result  = $handler->handle( new Get_Tournament_Query( tournament: 'Summer Open', template: 'custom' ) );
        $vm      = $this->adapter->present_tournament( $result );

        $this->assertSame( 'tournament-custom', $vm->template );
        $this->assertSame( $details, $vm->vars['tournament_details'] );
        $this->assertFalse( $vm->template_type );
    }

    public function test_tournament_handler_renders_header_dates_entry_link_and_optional_venue(): void {
        $had_wp_query = array_key_exists( 'wp_query', $GLOBALS );
        $previous_wp_query = $GLOBALS['wp_query'] ?? null;
        $previous_can_user = $GLOBALS['wp_stubs_current_user_can'] ?? null;
        $GLOBALS['wp_query'] = (object) [ 'post' => (object) [ 'ID' => 77 ] ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        try {
            $view_presenter = new Shortcode_View_Presenter(
                new Shortcode_Template_Renderer( new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ), new Club_Presenter(), new Player_Presenter() )
            );
            $render_page = function ( bool $is_open, string $venue ) use ( $view_presenter ): array {
                $tournament = new Tournament();
                $tournament->set_id( 8 );
                $tournament->set_name( 'Summer Open' );
                $tournament->set_competition_id( 5 );
                $tournament->set_season( '2026' );
                $tournament->set_start_date( '2026-06-01' );
                $tournament->set_end_date( '2026-06-07' );
                $tournament->set_is_open( $is_open );
                $tournament->set_is_closed( ! $is_open );

                $competition = Competition_Test_Factory::create();
                $competition->set_age_group( 'seniors' );
                $club = $this->createStub( Club::class );
                $club->method( 'get_shortcode' )->willReturn( $venue );
                $details = new Tournament_Details_DTO( $tournament, $competition, $club );

                $service = $this->createStub( Tournament_Service::class );
                $service->method( 'get_tournament_with_details' )->willReturn( $details );
                $service->method( 'get_tournaments' )->willReturn( [ $tournament ] );
                $handler    = new Get_Tournament_Handler( $service, $service, new \Racketmanager\Tests\Support\Null_Current_Post() );
                $result     = $handler->handle( new Get_Tournament_Query( tournament: 'Summer Open' ) );
                $view_model = $this->adapter->present_tournament( $result );

                return [ $view_model, $view_presenter->render( $view_model ) ];
            };

            [ $open_view, $open_html ] = $render_page( true, 'Westcliff LTC' );
            $this->assertFalse( $open_view->is_error() );
            $this->assertSame( 'Westcliff LTC', $open_view->vars['tournament_header']->venue_name );
            $this->assertTrue( $open_view->vars['tournament_header']->show_entry_button );
            $this->assertStringContainsString( 'Summer Open - Tournament', $open_html );
            $this->assertStringContainsString( '2026-06-01', $open_html );
            $this->assertStringContainsString( '2026-06-07', $open_html );
            $this->assertStringContainsString( 'href="/tournament/entry-form/summer-open/"', $open_html );
            $this->assertStringContainsString( '>Enter</span>', $open_html );

            $GLOBALS['wp_stubs_current_user_can'] = false;
            [ $closed_view, $closed_html ] = $render_page( false, '' );
            $this->assertFalse( $closed_view->vars['tournament_header']->show_entry_button );
            $this->assertStringNotContainsString( '>Enter</span>', $closed_html );
            $this->assertSame( 1, substr_count( $closed_html, '<small class="media__subheading">' ) );

            $GLOBALS['wp_stubs_current_user_can'] = true;
            [ $admin_closed_view, $admin_closed_html ] = $render_page( false, '' );
            $this->assertTrue( $admin_closed_view->vars['tournament_header']->show_entry_button );
            $this->assertStringContainsString( '>Enter</span>', $admin_closed_html );
            $this->assertStringContainsString( 'href="/tournament/entry-form/summer-open/"', $admin_closed_html );
        } finally {
            $GLOBALS['wp_stubs_current_user_can'] = $previous_can_user;
            if ( $had_wp_query ) {
                $GLOBALS['wp_query'] = $previous_wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            } else {
                unset( $GLOBALS['wp_query'] );
            }
        }
    }

    public function test_tournament_handler_not_found_exception(): void {
        $this->tournament_service->method( 'get_tournament_with_details' )
            ->willThrowException( new Tournament_Not_Found_Exception( 'Tournament not found' ) );

        $handler = new Get_Tournament_Handler( $this->tournament_service, $this->tournament_service, new \Racketmanager\Tests\Support\Null_Current_Post() );
        $result  = $handler->handle( new Get_Tournament_Query( tournament: 'Missing Tourn' ) );
        $vm      = $this->adapter->present_tournament( $result );

        $this->assertTrue( $vm->is_error() );
        $this->assertSame( 'Tournament not found', $vm->error_message );
    }

    public function test_tournament_query_from_atts_and_globals(): void {
        $query = Tournament_Request_Parser::tournament(
            [ 'tournament' => 'Summer Open', 'template' => 'view' ]
        );
        $this->assertSame( 'summer open', $query->tournament );
        $this->assertSame( 'view', $query->template );

        $query2 = Tournament_Request_Parser::tournament(
            [],
            [ 'tournament' => 'winter-cup' ]
        );
        $this->assertSame( 'winter cup', $query2->tournament );
    }

    // -------------------------------------------------------------------------
    // 2. Get_Tournament_Overview_Handler
    // -------------------------------------------------------------------------

    public function test_overview_handler_missing_id_returns_error(): void {
        $handler = new Get_Tournament_Overview_Handler( $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Overview_Query() );
        $vm      = $this->adapter->present_overview( $result );

        $this->assertTrue( $vm->is_error() );
    }

    public function test_overview_handler_success(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 10 );

        $overview = new \Racketmanager\Domain\DTO\Tournament\Tournament_Overview_DTO(
            [
                'id'              => 10,
                'name'            => 'Tournament 10',
                'venue_name'      => 'Main Club',
                'num_events'      => 2,
                'num_entries'     => 10,
                'phase'           => 'open',
                'date_open'       => '2026-01-01',
                'date_closing'    => '2026-02-01',
                'date_withdrawal' => '2026-02-05',
                'date_start'      => '2026-03-01',
                'date_end'        => '2026-03-10',
            ]
        );

        $this->tournament_service->method( 'get_tournament_overview' )
            ->willReturn( $overview );

        $handler = new Get_Tournament_Overview_Handler( $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Overview_Query( tournament_id: 10 ) );
        $vm      = $this->adapter->present_overview( $result );

        $this->assertSame( 'overview', $vm->template );
        $this->assertSame( 'tournament', $vm->template_type );
        $this->assertArrayHasKey( 'tournament_dates', $vm->vars );
        $this->assertInstanceOf( \Racketmanager\Presentation\View_Models\Tournament_Date_View_Model::class, $vm->vars['tournament_dates'] );
        $this->assertSame( $overview, $vm->vars['tournament'] );
    }

    public function test_overview_handler_not_found(): void {
        $this->tournament_service->method( 'get_tournament_overview' )
            ->willThrowException( new Tournament_Not_Found_Exception( 'Overview not found' ) );

        $handler = new Get_Tournament_Overview_Handler( $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Overview_Query( tournament_id: 99 ) );
        $vm      = $this->adapter->present_overview( $result );

        $this->assertTrue( $vm->is_error() );
        $this->assertSame( 'Overview not found', $vm->error_message );
    }

    // -------------------------------------------------------------------------
    // 3. Get_Tournament_Events_Handler
    // -------------------------------------------------------------------------

    public function test_events_handler_missing_id_returns_error(): void {
        $handler = new Get_Tournament_Events_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Events_Query() );
        $vm      = $this->adapter->present_events( $result );

        $this->assertTrue( $vm->is_error() );
    }

    public function test_events_handler_all_events(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 5 );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_with_details_for_tournament' )->willReturn( [] );

        $handler = new Get_Tournament_Events_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Events_Query( tournament_id: 5 ) );
        $vm      = $this->adapter->present_events( $result );

        $this->assertSame( 'events', $vm->template );
        $this->assertSame( 'tournament', $vm->template_type );
    }

    public function test_events_handler_single_event(): void {
        $competition = $this->createStub( Competition::class );
        $competition_service = $this->createStub( Competition_Service::class );
        $event_domain = $this->createStub( Event::class );

        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 5 );
        $tournament->method( 'get_competition_object' )->willReturn( $competition );
        $tournament->method( 'is_event_allowed' )->willReturn( true );

        $event = new Tournament_Event_DTO( id: 2, name: 'Mens Singles', entries: [], num_seeds: null );

        $competition_service->method( 'resolve_competition_event' )->willReturn( $event_domain );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_event_details_for_tournament' )->willReturn( $event );

        $adapter = new Tournament_Shortcode_Adapter(
            new Tournament_Presenter(),
            new Player_Presenter(),
            new Wp_Http_Request(),
            competition_service: $competition_service
        );
        $handler = new Get_Tournament_Events_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Events_Query( tournament_id: 5, event_id: 'Mens Singles' ) );
        $vm      = $adapter->present_events( $result );

        $this->assertSame( 'event', $vm->template );
        $this->assertSame( $event, $vm->vars['event'] );
    }

    public function test_events_handler_event_not_found(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 5 );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_event_details_for_tournament' )
            ->willThrowException( new Event_Not_Found_Exception( 'Event missing' ) );

        $handler = new Get_Tournament_Events_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Events_Query( tournament_id: 5, event_id: 'Bad' ) );
        $vm      = $this->adapter->present_events( $result );

        $this->assertTrue( $vm->is_error() );
        $this->assertSame( 'Event missing', $vm->error_message );
    }

    // -------------------------------------------------------------------------
    // 4. Get_Tournament_Draws_Handler
    // -------------------------------------------------------------------------

    public function test_draws_handler_missing_id_returns_error(): void {
        $handler = new Get_Tournament_Draws_Handler( $this->tournament_service, $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Draws_Query() );
        $vm      = $this->adapter->present_draws( $result );

        $this->assertTrue( $vm->is_error() );
    }

    public function test_draws_handler_all_draws(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 7 );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_events_with_details_for_tournament' )->willReturn( [] );

        $handler = new Get_Tournament_Draws_Handler( $this->tournament_service, $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Draws_Query( tournament_id: 7 ) );
        $vm      = $this->adapter->present_draws( $result );

        $this->assertSame( 'draws', $vm->template );
    }

    public function test_draws_handler_does_not_require_competition_or_venue_details(): void {
        $tournament = $this->createStub( Tournament::class );
        $service    = $this->createMock( Tournament_Service::class );
        $service->expects( $this->once() )
            ->method( 'get_tournament' )
            ->with( 7 )
            ->willReturn( $tournament );
        $service->expects( $this->never() )->method( 'get_tournament_with_details' );
        $service->expects( $this->once() )
            ->method( 'get_events_with_details_for_tournament' )
            ->with( 7 )
            ->willReturn( [] );

        $handler = new Get_Tournament_Draws_Handler( $service, $service, $service );
        $result  = $handler->handle( new Get_Tournament_Draws_Query( tournament_id: 7 ) );
        $vm      = $this->adapter->present_draws( $result );

        $this->assertFalse( $vm->is_error() );
        $this->assertSame( 'draws', $vm->template );
        $this->assertArrayNotHasKey( 'menu_options', $vm->vars );
        $this->assertArrayNotHasKey( 'tournament_seo_name', $vm->vars );
    }

    public function test_draws_handler_single_draw(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 7 );
        $tournament->method( 'is_event_allowed' )->willReturn( true );
        $draw = $this->createStub( Event::class );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_draw_details_for_tournament' )->willReturn( $draw );

        $handler = new Get_Tournament_Draws_Handler( $this->tournament_service, $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Draws_Query( tournament_id: 7, draw_id: 'Draw 1' ) );
        $vm      = $this->adapter->present_draws( $result );

        $this->assertSame( 'draw', $vm->template );
        $this->assertEquals( $draw, $vm->vars['draw'] );
    }

    // -------------------------------------------------------------------------
    // 5. Get_Tournament_Players_Handler & Slug Decoding
    // -------------------------------------------------------------------------

    public function test_players_query_decodes_seo_slug_from_query_vars_and_get(): void {
        $query1 = Tournament_Request_Parser::tournament_players(
            [ 'id' => '12' ],
            [ 'player' => 'john-smith' ]
        );
        $this->assertSame( 12, $query1->tournament_id );
        $this->assertSame( 'john smith', $query1->player_id );

        $query2 = Tournament_Request_Parser::tournament_players(
            [ 'id' => '12' ],
            [],
            [ 'player' => 'alice-cooper' ]
        );
        $this->assertSame( 'alice cooper', $query2->player_id );

        $query3 = Tournament_Request_Parser::tournament_players(
            [ 'id' => '12', 'players' => '345' ]
        );
        $this->assertSame( 345, $query3->player_id );
    }

    public function test_players_handler_missing_id_returns_error(): void {
        $handler = new Get_Tournament_Players_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Players_Query() );
        $vm      = $this->adapter->present_players( $result );

        $this->assertTrue( $vm->is_error() );
    }

    public function test_players_handler_all_players(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 3 );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_players_for_tournament' )->willReturn( [] );

        $handler = new Get_Tournament_Players_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Players_Query( tournament_id: 3 ) );
        $vm      = $this->adapter->present_players( $result );

        $this->assertSame( 'players', $vm->template );
        $this->assertSame( 'tournament', $vm->template_type );
    }

    public function test_players_handler_single_player(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 3 );
        $player = $this->createStub( Player::class );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_player_details_for_tournament' )
            ->willReturn( $player );

        $handler = new Get_Tournament_Players_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Players_Query( tournament_id: 3, player_id: 'john smith' ) );
        $vm      = $this->adapter->present_players( $result );

        $this->assertSame( 'player', $vm->template );
        $this->assertSame( $player, $vm->vars['tournament_player'] );
    }

    public function test_players_handler_single_player_replaces_matches_with_presented_cards(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 3 );
        $raw_match = (object) [ 'id' => 1 ];
        $cards     = [ 'card-1', 'card-2' ];
        $player    = Player_Test_Factory::create( id: 7, display_name: 'John Smith', overrides: [ 'matches' => [ $raw_match ] ] );

        $tournament_presenter = $this->createMock( Tournament_Presenter::class );
        $tournament_presenter->expects( $this->once() )
            ->method( 'present_match_cards' )
            ->with( [ $raw_match ], $tournament, $player )
            ->willReturn( $cards );
        $adapter = new Tournament_Shortcode_Adapter( $tournament_presenter, new Player_Presenter(), new Wp_Http_Request() );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_player_details_for_tournament' )->willReturn( $player );

        $handler = new Get_Tournament_Players_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Players_Query( tournament_id: 3, player_id: 7 ) );
        $vm      = $adapter->present_players( $result );

        $this->assertSame( 'player', $vm->template );
        $this->assertSame( $player, $vm->vars['tournament_player'] );
        $this->assertSame( $cards, $player->matches );
        $this->assertSame( $cards, $vm->vars['tournament_player']->matches );
    }

    public function test_players_handler_single_player_without_matches_skips_card_presentation(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 3 );
        $player = Player_Test_Factory::create( id: 7, display_name: 'John Smith' );

        $tournament_presenter = $this->createMock( Tournament_Presenter::class );
        $tournament_presenter->expects( $this->never() )->method( 'present_match_cards' );
        $adapter = new Tournament_Shortcode_Adapter( $tournament_presenter, new Player_Presenter(), new Wp_Http_Request() );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_player_details_for_tournament' )->willReturn( $player );

        $handler = new Get_Tournament_Players_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Players_Query( tournament_id: 3, player_id: 7 ) );
        $vm      = $adapter->present_players( $result );

        $this->assertSame( 'player', $vm->template );
        $this->assertSame( [], $player->matches );
    }

    public function test_players_handler_player_not_found(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 3 );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_player_details_for_tournament' )
            ->willThrowException( new Player_Not_Found_Exception( 'Player missing' ) );

        $handler = new Get_Tournament_Players_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Players_Query( tournament_id: 3, player_id: 99 ) );
        $vm      = $this->adapter->present_players( $result );

        $this->assertTrue( $vm->is_error() );
        $this->assertSame( 'Player missing', $vm->error_message );
    }

    // -------------------------------------------------------------------------
    // 6. Get_Tournament_Winners_Handler
    // -------------------------------------------------------------------------

    public function test_winners_handler_missing_id_returns_error(): void {
        $handler = new Get_Tournament_Winners_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Winners_Query() );
        $vm      = $this->adapter->present_winners( $result );

        $this->assertTrue( $vm->is_error() );
    }

    public function test_winners_handler_success(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 8 );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_winners_for_tournament' )->willReturn( [] );

        $handler = new Get_Tournament_Winners_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Winners_Query( tournament_id: '8' ) );
        $vm      = $this->adapter->present_winners( $result );

        $this->assertSame( 'winners', $vm->template );
    }

    // -------------------------------------------------------------------------
    // 7. Get_Tournament_Matches_Handler
    // -------------------------------------------------------------------------

    public function test_matches_handler_missing_id_returns_error(): void {
        $handler = new Get_Tournament_Matches_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Matches_Query() );
        $vm      = $this->adapter->present_matches( $result );

        $this->assertTrue( $vm->is_error() );
    }

    public function test_matches_handler_success(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 9 );

        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_fixtures_by_date_for_tournament' )->willReturn( [] );

        $handler = new Get_Tournament_Matches_Handler( $this->tournament_service, $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Matches_Query( tournament_id: 9 ) );
        $vm      = $this->adapter->present_matches( $result );

        $this->assertSame( 'matches', $vm->template );
    }

    // -------------------------------------------------------------------------
    // 8. Get_Tournament_Match_Handler
    // -------------------------------------------------------------------------

    public function test_match_handler_missing_id_returns_error(): void {
        $fixture_service = $this->createStub( Fixture_Service_Interface::class );
        $handler         = new Get_Tournament_Match_Handler( $this->tournament_service, $fixture_service );
        $result          = $handler->handle( new Get_Tournament_Match_Query() );
        $vm              = $this->adapter->present_match( $result );

        $this->assertTrue( $vm->is_error() );
    }

    public function test_match_handler_success(): void {
        $tournament = new Tournament();
        $tournament->set_season( '2026' );

        $competition = Competition_Test_Factory::create();
        $competition->set_age_group( 'seniors' );

        $club = $this->createStub( Club::class );
        $club->method( 'get_shortcode' )->willReturn( 'WTC' );

        $details = new Tournament_Details_DTO( $tournament, $competition, $club );

        $fixture = $this->createStub( Fixture::class );
        $fixture_details = new Fixture_Details_DTO(
            $fixture,
            $this->createStub( League::class ),
            $this->createStub( Event::class ),
            $competition
        );

        $fixture_service = $this->createStub( Fixture_Service_Interface::class );
        $fixture_service->method( 'get_tournament_fixture_with_details' )->willReturn( $fixture_details );
        $this->tournament_service->method( 'get_tournament_with_details_by_name' )->willReturn( $details );

        $handler = new Get_Tournament_Match_Handler( $this->tournament_service, $fixture_service );
        $result  = $handler->handle( new Get_Tournament_Match_Query( tournament: 'summer open', fixture_id: 100 ) );
        $vm      = $this->adapter->present_match( $result );

        $this->assertSame( 'match-tournament', $vm->template );
        $this->assertSame( $fixture_details, $vm->vars['fixture_details'] );
    }

    // -------------------------------------------------------------------------
    // 9. Get_Order_Of_Play_Handler
    // -------------------------------------------------------------------------

    public function test_order_of_play_handler_missing_args_returns_error(): void {
        $comp_repo   = $this->createStub( Competition_Repository::class );
        $handler     = new Get_Order_Of_Play_Handler(
            $this->tournament_service,
            $comp_repo,
            $this->createStub( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class ),
            new \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler(
                $this->createStub( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class ),
                $this->createStub( \Racketmanager\Application\Club\Ports\Team_Service_Interface::class ),
                $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class ),
                $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface::class ),
                $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface::class ),
                new \Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query( $this->createStub( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class ) )
            )
        );

        $result = $handler->handle( new Get_Order_Of_Play_Query() );
        $this->assertTrue( $result->is_error() );
    }

    // -------------------------------------------------------------------------
    // 10. Get_Latest_Tournament_Handler & URL Escaping
    // -------------------------------------------------------------------------

    public function test_latest_tournament_handler_active_tournament_and_escaping(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Open <2026>' );

        $this->tournament_service->method( 'get_active_tournament' )
            ->willReturn( $tournament );

        $handler = new Get_Latest_Tournament_Handler( $this->tournament_service );
        $result  = $handler->handle( new Get_Latest_Tournament_Query( age_group: 'seniors' ) );
        $vm      = $this->adapter->present_latest_tournament( $result );

        $this->assertTrue( $vm->is_raw_html() );
        $html = $vm->raw_html;
        $this->assertStringContainsString( 'location.href = "', $html );
        $this->assertStringNotContainsString( '<2026>', $html );
    }

    public function test_latest_tournament_handler_with_age_group_fallback(): void {
        $this->tournament_service->method( 'get_active_tournament' )->willReturn( null );

        $handler = new Get_Latest_Tournament_Handler( $this->tournament_service );
        $result  = $handler->handle( new Get_Latest_Tournament_Query( age_group: 'juniors' ) );
        $vm      = $this->adapter->present_latest_tournament( $result );

        $this->assertTrue( $vm->is_raw_html() );
        $this->assertStringContainsString( 'location.href = "/tournaments/juniors/"', $vm->raw_html );
    }

    // -------------------------------------------------------------------------
    // 11. Get_Tournament_Withdrawal_Handler
    // -------------------------------------------------------------------------

    public function test_withdrawal_handler_missing_id_returns_error(): void {
        $handler = new Get_Tournament_Withdrawal_Handler( $this->tournament_service );
        $result  = $handler->handle( new Get_Tournament_Withdrawal_Query() );
        $vm      = $this->adapter->present_withdrawal( $result );

        $this->assertTrue( $vm->is_error() );
        $this->assertSame( 'modal', $vm->error_variant );
    }

    public function test_withdrawal_handler_success(): void {
        $tournament = $this->createStub( Tournament::class );
        $this->tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $this->tournament_service->method( 'get_tournament_event_entry_details_for_player' )
            ->willReturn( [] );

        $handler = new Get_Tournament_Withdrawal_Handler( $this->tournament_service );
        $result  = $handler->handle(
            new Get_Tournament_Withdrawal_Query(
                tournament_id: '44',
                player_id: '77',
                modal: 'true'
            )
        );
        $vm = $this->adapter->present_withdrawal( $result );

        $this->assertSame( 'withdrawal-modal', $vm->template );
        $this->assertSame( 'tournament', $vm->template_type );
        $this->assertSame( '44', $vm->vars['tournament_id'] );
        $this->assertSame( '77', $vm->vars['player_id'] );
    }

    // -------------------------------------------------------------------------
    // 12. Real Presenter Render Test
    // -------------------------------------------------------------------------

    public function test_real_presenter_render_with_view_model(): void {
        $view_renderer = new class() implements View_Renderer_Interface {
            public function render( string $template_path, object|array $view_model, array $additional_vars = [] ): void {
            }

            public function render_to_string( string $template_path, object|array $view_model, array $additional_vars = [] ): string {
                return '<div class="real-rendered-modal">Modal HTML</div>';
            }

            public function template_exists( string $template_path ): bool {
                return true;
            }
        };

        $template_renderer = new Shortcode_Template_Renderer(
            $view_renderer,
            $this->createStub( Club_Presenter::class ),
            $this->createStub( Player_Presenter::class )
        );

        $presenter = new Shortcode_View_Presenter( $template_renderer );

        $vm     = Shortcode_View_Model::for_template( 'withdrawal-modal', [ 'foo' => 'bar' ], 'tournament' );
        $output = $presenter->render( $vm );

        $this->assertSame( '<div class="real-rendered-modal">Modal HTML</div>', $output );
    }
}
