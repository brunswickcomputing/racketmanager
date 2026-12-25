<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Admin\Controllers\Tournament_Draw_Admin_Controller;
use Racketmanager\Application\Admin\Ports\Championship_Finals_Presenter_Interface;
use Racketmanager\Application\Admin\DTO\Tournament_Draw_Page_View_Model;
use Racketmanager\Application\Tournament\Commands\Generate_Tournament_Bracket_Handler;
use Racketmanager\Domain\Tournament\Championship_Settings;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Championship\Draw_Action_Response_DTO;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Application\Tournament\DTO\Tournament_Draw_Data_DTO;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Services\Admin\Championship\Draw_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Draw_Action_Handler_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use ReflectionClass;
use ReflectionException;
use ReflectionObject;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Draw_Admin_Controller_Test extends TestCase {

    private function create_draw_action_dispatcher(
        Draw_Action_Handler_Interface $handler,
        Action_Guard_Interface $guard,
        ?Generate_Tournament_Bracket_Handler $bracket_handler = null,
    ): Draw_Action_Dispatcher {
        return new Draw_Action_Dispatcher(
            $handler,
            $guard,
            $bracket_handler ?? new Generate_Tournament_Bracket_Handler( $handler )
        );
    }

    private function passthrough_presenter(): Championship_Finals_Presenter_Interface {
        return new class() implements Championship_Finals_Presenter_Interface {
            public function present_finals( array $finals, ?object $tournament, object $league, string $season ): array {
                return $finals;
            }
        };
    }

    public function test_draw_page_passes_presented_finals_to_view_model(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $tournament = $this->create_tournament_instance( 1, 'Test Tournament', 2024 );
        $league     = $this->create_mock_league();
        $raw_finals = array( (object) array( 'key' => 'final', 'fixtures' => array( 'raw' ) ) );

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service->method( 'get_draw_data' )->willReturn(
            new Tournament_Draw_Data_DTO(
                tournament: $tournament,
                league: $league,
                tab: 'finals',
                season: '2024',
                matches: array(),
                teams: array(),
                finals: $raw_finals,
            )
        );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $guard      = $this->createMock( Action_Guard_Interface::class );
        $dispatcher = $this->create_draw_action_dispatcher( $this->createMock( Draw_Action_Handler_Interface::class ), $guard );

        $presenter = new class() implements Championship_Finals_Presenter_Interface {
            public array $calls = array();

            public function present_finals( array $finals, ?object $tournament, object $league, string $season ): array {
                $this->calls[] = array( $finals, $tournament, $league, $season );

                return array( 'presented-final' );
            }
        };

        $controller = new Tournament_Draw_Admin_Controller( $tournament_service, $tournament_service, $league_service, $dispatcher, $guard, $presenter, new Wp_Http_Request() );
        $result     = $controller->draw_page( array( 'tournament' => 1, 'league' => 10 ), array() );

        self::assertSame( array( 'presented-final' ), $result['view_model']->finals );
        self::assertCount( 1, $presenter->calls );
        self::assertSame( $raw_finals, $presenter->calls[0][0] );
        self::assertSame( $tournament, $presenter->calls[0][1] );
        self::assertSame( $league, $presenter->calls[0][2] );
        self::assertSame( '2024', $presenter->calls[0][3] );
        self::assertSame( 'finals', $result['redirect_tab'] );
    }

    private function create_mock_league( int $id = 10, int $event_id = 100 ): League {
        $league            = $this->createMock( League::class );
        $event             = $this->createMock( Event::class );
        $event->set_id( $event_id );
        League_Test_Factory::set_property( $league, 'id', $id );
        League_Test_Factory::set_property( $league, 'event', $event );

        return $league;
    }

    /**
     * @throws ReflectionException
     */
    public function test_draw_page_returns_view_model_on_get(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $tournament = $this->create_tournament_instance( 1, 'Test Tournament', 2024 );
        $league     = $this->create_mock_league();

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->expects( self::once() )
                           ->method( 'get_tournament' )
                           ->with( 1 )
                           ->willReturn( $tournament );

        $tournament_service->expects( self::once() )
                           ->method( 'get_draw_data' )
                        ->willReturn(
                            new Tournament_Draw_Data_DTO(
                                tournament: $tournament,
                                league: $league,
                                tab: 'fixtures',
                                season: '2024',
                                matches: array(),
                                teams: array(),
                                finals: array(),
                            )
                        );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( self::once() )
                       ->method( 'get_league' )
                       ->with( 10 )
                       ->willReturn( $league );

        $guard = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::once() )
              ->method( 'assert_capability' )
              ->with( 'edit_matches' );

        $dispatcher = $this->create_draw_action_dispatcher(
            $this->createMock( Draw_Action_Handler_Interface::class ),
            $guard
        );

        $controller = new Tournament_Draw_Admin_Controller(
            $tournament_service,
            $tournament_service,
            $league_service,
            $dispatcher,
            $guard,
            $this->passthrough_presenter(),
            new Wp_Http_Request()
        );

        $query = array(
            'tournament' => '1',
            'league'     => '10',
            'tab'        => 'fixtures',
        );
        $post  = array();

        $result = $controller->draw_page( $query, $post );

        self::assertArrayHasKey( 'view_model', $result );
        self::assertInstanceOf( Tournament_Draw_Page_View_Model::class, $result['view_model'] );
        self::assertSame( 'fixtures', $result['view_model']->tab );
        self::assertSame( '10', (string) $result['view_model']->league->id );
        self::assertSame( '2024', (string) $result['view_model']->season );
        self::assertIsArray( $result['view_model']->matches );
        self::assertIsArray( $result['view_model']->teams );
        self::assertIsArray( $result['view_model']->finals );
        self::assertSame( 'fixtures', $result['redirect_tab'] );
        self::assertArrayNotHasKey( 'redirect', $result );
    }

    /**
     * @throws ReflectionException
     */
    private function create_tournament_instance( int $id, string $name, int $season ): Tournament {
        $reflection = new ReflectionClass( Tournament::class );
        $tournament = $reflection->newInstanceWithoutConstructor();

        $this->set_property( $tournament, 'id', $id );
        $this->set_property( $tournament, 'name', $name );

        foreach ( array( 'season', 'current_season' ) as $prop ) {
            if ( $this->has_property( $tournament, $prop ) ) {
                $this->set_property( $tournament, $prop, $season );
                break;
            }
        }

        return $tournament;
    }

    private function set_property( object $object, string $property_name, mixed $value ): void { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.objectFound
        $reflection = new ReflectionObject( $object );
        while ( false !== $reflection ) {
            if ( $reflection->hasProperty( $property_name ) ) {
                $property = $reflection->getProperty( $property_name );
                $property->setValue( $object, $value );

                return;
            }
            $reflection = $reflection->getParentClass();
        }
        self::fail( sprintf( 'Property "%s" not found on %s', $property_name, $object::class ) );
    }

    private function has_property( object $object, string $property_name ): bool { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.objectFound
        $reflection = new ReflectionObject( $object );
        while ( false !== $reflection ) {
            if ( $reflection->hasProperty( $property_name ) ) {
                return true;
            }
            $reflection = $reflection->getParentClass();
        }

        return false;
    }

    /**
     * @throws ReflectionException
     */
    public function test_draw_page_returns_redirect_on_post(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $tournament = $this->create_tournament_instance( 1, 'Test Tournament', 2024 );
        $league     = $this->create_mock_league();

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service->method( 'get_draw_data' )
                        ->willReturn(
                            new Tournament_Draw_Data_DTO(
                                tournament: $tournament,
                                league: $league,
                                tab: 'finalResults',
                                season: '2025'
                            )
                        );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $guard = $this->createMock( Action_Guard_Interface::class );
        $guard->expects( self::once() )
              ->method( 'assert_capability' )
              ->with( 'edit_matches' );

        $handler = $this->createMock( Draw_Action_Handler_Interface::class );
        $handler->method( 'update_final_results' )
                ->willReturn( new Action_Result_DTO( tab_override: 'finalResults' ) );

        $dispatcher = $this->create_draw_action_dispatcher( $handler, $guard );

        $controller = new Tournament_Draw_Admin_Controller(
            $tournament_service,
            $tournament_service,
            $league_service,
            $dispatcher,
            $guard,
            $this->passthrough_presenter(),
            new Wp_Http_Request()
        );

        $query = array(
            'page'       => 'racketmanager-tournaments',
            'tournament' => '1',
            'league'     => '10',
        );
        $post  = array(
            'action' => 'updateFinalResults',
            'season' => '2025',
        );

        $result = $controller->draw_page( $query, $post );

        self::assertArrayHasKey( 'redirect', $result );
        // The Tournament_Redirect_Url_Builder::tournament_draw_view will be called.
        // Based on its implementation, it uses add_query_arg and admin_url.
        // Our wp-stubs.php should handle these.
        self::assertStringContainsString( 'page=racketmanager-tournaments', $result['redirect'] );
        self::assertStringContainsString( 'view=draw', $result['redirect'] );
        self::assertStringContainsString( 'tournament=1', $result['redirect'] );
        self::assertStringContainsString( 'league=10', $result['redirect'] );
        self::assertStringContainsString( 'tab=finalResults', $result['redirect'] );
        self::assertStringContainsString( 'season=2025', $result['redirect'] );
    }

    /**
     * @throws ReflectionException
     */
    public function test_draw_page_populates_matches_from_tournament_service(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $tournament = $this->create_tournament_instance( 1, 'Test Tournament', 2024 );
        $league     = $this->create_mock_league();

        // Mock championship
        $settings     = new Championship_Settings();
        $championship = new Championship(
            league_id: 10,
            is_consolation: false,
            settings: $settings,
            num_advance: 2,
            num_rounds: 1,
            num_teams: 2,
            num_teams_first_round: 2,
            num_seeds: 0,
            keys_by_round: array( 1 => 'final1' ),
            finals_by_key: array( 'final1' => array( 'key' => 'final1', 'name' => 'Final Round' ) ),
            final_teams_by_round: array(),
            current_final: 'final1'
        );
        League_Test_Factory::set_property( $league, 'championship', $championship );

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $mock_matches = array( 'final1' => array( (object) array( 'id' => 101 ) ) );

        $tournament_service->expects( self::once() )
                           ->method( 'get_draw_data' )
                        ->willReturn(
                            new Tournament_Draw_Data_DTO(
                                tournament: $tournament,
                                league: $league,
                                tab: 'finalResults',
                                season: '2024',
                                matches: $mock_matches
                            )
                        );

        $guard      = $this->createMock( Action_Guard_Interface::class );
        $dispatcher = $this->create_draw_action_dispatcher(
            $this->createMock( Draw_Action_Handler_Interface::class ),
            $guard
        );

        $controller = new Tournament_Draw_Admin_Controller(
            $tournament_service,
            $tournament_service,
            $league_service,
            $dispatcher,
            $guard,
            $this->passthrough_presenter(),
            new Wp_Http_Request()
        );

        $query = array(
            'tournament' => '1',
            'league'     => '10',
            'tab'        => 'finalResults',
        );

        $result = $controller->draw_page( $query, array() );

        self::assertSame( $mock_matches['final1'], $result['view_model']->matches['final1'] );
    }

    public function test_draw_page_throws_exception_on_invalid_tournament(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->expects( self::once() )
                           ->method( 'get_tournament' )
                           ->with( 999 )
                           ->willThrowException( new Tournament_Not_Found_Exception( 'Tournament not found' ) );

        $league_service = $this->createMock( League_Service::class );
        $guard          = $this->createMock( Action_Guard_Interface::class );
        $dispatcher     = $this->createMock( Draw_Action_Dispatcher::class );

        $controller = new Tournament_Draw_Admin_Controller(
            $tournament_service,
            $tournament_service,
            $league_service,
            $dispatcher,
            $guard,
            $this->passthrough_presenter(),
            new Wp_Http_Request()
        );

        $this->expectException( Tournament_Not_Found_Exception::class );
        $controller->draw_page( array( 'tournament' => 999 ), array() );
    }

    /**
     * @throws ReflectionException
     */
    public function test_draw_page_throws_exception_on_invalid_league(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $this->create_tournament_instance( 1, 'T', 2024 ) );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( null );

        $guard      = $this->createMock( Action_Guard_Interface::class );
        $dispatcher = $this->createMock( Draw_Action_Dispatcher::class );

        $controller = new Tournament_Draw_Admin_Controller(
            $tournament_service,
            $tournament_service,
            $league_service,
            $dispatcher,
            $guard,
            $this->passthrough_presenter(),
            new Wp_Http_Request()
        );

        $this->expectException( League_Not_Found_Exception::class );
        $this->expectExceptionMessage( 'League not found' );

        $controller->draw_page( array( 'tournament' => 1, 'league' => 999 ), array() );
    }

    /**
     * @throws ReflectionException
     */
    public function test_draw_page_resolves_league_with_precedence_and_fallbacks(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $tournament = $this->create_tournament_instance( 1, 'T', 2024 );
        $league1    = $this->create_mock_league( 10 );
        $league2    = $this->create_mock_league( 20 );
        $league3    = $this->create_mock_league( 30 );

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service->method( 'get_draw_data' )
                        ->willReturnCallback(
                            function ( $t, $l ) use ( $tournament ) {
                                return new Tournament_Draw_Data_DTO(
                                    tournament: $tournament,
                                    league: $l,
                                    tab: 'draw',
                                    season: '2024'
                                );
                            }
                        );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )
                    ->willReturnCallback(
                        function ( $id ) use ( $league1, $league2, $league3 ) {
                            return match ( (int) $id ) {
                                10 => $league1,
                                20 => $league2,
                                30 => $league3,
                                default => null,
                            };
                        }
                    );

        $guard      = $this->createMock( Action_Guard_Interface::class );
        $dispatcher = $this->create_draw_action_dispatcher(
            $this->createMock( Draw_Action_Handler_Interface::class ),
            $guard
        );

        $controller = new Tournament_Draw_Admin_Controller(
            $tournament_service,
            $tournament_service,
            $league_service,
            $dispatcher,
            $guard,
            $this->passthrough_presenter(),
            new Wp_Http_Request()
        );

        // 1. The league query value takes precedence over the league_id query and post values.
        $res1 = $controller->draw_page(
            array( 'tournament' => 1, 'league' => 10, 'league_id' => 20 ),
            array( 'league_id' => 30 )
        );
        self::assertSame( '10', (string) $res1['view_model']->league->id );

        // 2. $query['league_id'] is used when $query['league'] is absent.
        $res2 = $controller->draw_page(
            array( 'tournament' => 1, 'league_id' => 20 ),
            array( 'league_id' => 30 )
        );
        self::assertSame( '20', (string) $res2['view_model']->league->id );

        // 3. Use the submitted league ID when neither query value is present.
        $res3 = $controller->draw_page(
            array( 'tournament' => 1 ),
            array( 'league_id' => 30 )
        );
        self::assertSame( '30', (string) $res3['view_model']->league->id );
    }

    /**
     * @throws ReflectionException
     */
    public function test_draw_page_handles_null_event_details(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $tournament = $this->create_tournament_instance( 1, 'T', 2024 );
        $league     = $this->create_mock_league();

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service->method( 'get_draw_data' )
                        ->willReturn(
                            new Tournament_Draw_Data_DTO(
                                tournament: $tournament,
                                league: $league,
                                tab: 'draw',
                                season: '2024'
                            )
                        );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $guard      = $this->createMock( Action_Guard_Interface::class );
        $dispatcher = $this->create_draw_action_dispatcher(
            $this->createMock( Draw_Action_Handler_Interface::class ),
            $guard
        );

        $controller = new Tournament_Draw_Admin_Controller( $tournament_service, $tournament_service, $league_service, $dispatcher, $guard, $this->passthrough_presenter(), new Wp_Http_Request() );

        $result = $controller->draw_page( array( 'tournament' => 1, 'league' => 10 ), array() );

        self::assertEmpty( $result['view_model']->matches );
        self::assertEmpty( $result['view_model']->finals );
    }

    /**
     * @throws ReflectionException
     */
    public function test_extract_tab_priority(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $tournament = $this->create_tournament_instance( 1, 'T', 2024 );
        $league     = $this->create_mock_league();

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $guard = $this->createMock( Action_Guard_Interface::class );

        // 1. Test override from dispatcher
        $dispatcher = $this->createMock( Draw_Action_Dispatcher::class );
        $dispatcher->method( 'handle' )->willReturn( new Draw_Action_Response_DTO( tab_override: 'overrideTab' ) );

        $tournament_service->method( 'get_draw_data' )->willReturn(
            new Tournament_Draw_Data_DTO(
                tournament: $tournament,
                league: $league,
                tab: 'overrideTab',
                season: '2024'
            )
        );

        $controller = new Tournament_Draw_Admin_Controller( $tournament_service, $tournament_service, $league_service, $dispatcher, $guard, $this->passthrough_presenter(), new Wp_Http_Request() );

        $result = $controller->draw_page( array( 'tournament' => 1, 'league' => 10, 'tab' => 'queryTab' ), array() );
        self::assertSame( 'overrideTab', $result['view_model']->tab );

        // 2. Test query string (GET)
        $dispatcher2 = $this->createMock( Draw_Action_Dispatcher::class );
        $dispatcher2->method( 'handle' )->willReturn( new Draw_Action_Response_DTO() ); // No override

        $tournament_service2 = $this->createMock( Tournament_Service::class );
        $tournament_service2->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service2->method( 'get_draw_data' )->willReturn(
            new Tournament_Draw_Data_DTO(
                tournament: $tournament,
                league: $league,
                tab: 'queryTab',
                season: '2024'
            )
        );

        $controller2 = new Tournament_Draw_Admin_Controller( $tournament_service2, $tournament_service2, $league_service, $dispatcher2, $guard, $this->passthrough_presenter(), new Wp_Http_Request() );

        $result2 = $controller2->draw_page( array( 'tournament' => 1, 'league' => 10, 'tab' => 'queryTab' ), array() );
        self::assertSame( 'queryTab', $result2['view_model']->tab );

        // 3. Test default
        $tournament_service3 = $this->createMock( Tournament_Service::class );
        $tournament_service3->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service3->method( 'get_draw_data' )->willReturn(
            new Tournament_Draw_Data_DTO(
                tournament: $tournament,
                league: $league,
                tab: 'finalResults',
                season: '2024'
            )
        );
        $controller3 = new Tournament_Draw_Admin_Controller( $tournament_service3, $tournament_service3, $league_service, $dispatcher2, $guard, $this->passthrough_presenter(), new Wp_Http_Request() );

        $result3 = $controller3->draw_page( array( 'tournament' => 1, 'league' => 10 ), array() );
        self::assertSame( 'finalResults', $result3['view_model']->tab );
    }

    /**
     * @throws ReflectionException
     */
    public function test_extract_season_priority(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $tournament = $this->create_tournament_instance( 1, 'T', 2024 );
        $league     = $this->create_mock_league();

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $guard      = $this->createMock( Action_Guard_Interface::class );
        $dispatcher = $this->create_draw_action_dispatcher(
            $this->createMock( Draw_Action_Handler_Interface::class ),
            $guard
        );

        $controller = new Tournament_Draw_Admin_Controller( $tournament_service, $tournament_service, $league_service, $dispatcher, $guard, $this->passthrough_presenter(), new Wp_Http_Request() );

        // 1. POST season
        $tournament_service->method( 'get_draw_data' )->willReturn(
            new Tournament_Draw_Data_DTO(
                tournament: $tournament,
                league: $league,
                tab: 'draw',
                season: '2026'
            )
        );
        $result = $controller->draw_page( array( 'tournament' => 1, 'league' => 10 ), array( 'season' => '2026' ) );
        self::assertSame( '2026', (string) $result['view_model']->season );

        // 2. Query season
        $tournament_service_q = $this->createMock( Tournament_Service::class );
        $tournament_service_q->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service_q->method( 'get_draw_data' )->willReturn(
            new Tournament_Draw_Data_DTO(
                tournament: $tournament,
                league: $league,
                tab: 'draw',
                season: '2025'
            )
        );
        $controller_q = new Tournament_Draw_Admin_Controller( $tournament_service_q, $tournament_service_q, $league_service, $dispatcher, $guard, $this->passthrough_presenter(), new Wp_Http_Request() );
        $result2      = $controller_q->draw_page( array( 'tournament' => 1, 'league' => 10, 'season' => '2025' ), array() );
        self::assertSame( '2025', (string) $result2['view_model']->season );

        // 3. Fallback to tournament season
        $tournament_service_f = $this->createMock( Tournament_Service::class );
        $tournament_service_f->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service_f->method( 'get_draw_data' )->willReturn(
            new Tournament_Draw_Data_DTO(
                tournament: $tournament,
                league: $league,
                tab: 'draw',
                season: '2024'
            )
        );
        $controller_f = new Tournament_Draw_Admin_Controller( $tournament_service_f, $tournament_service_f, $league_service, $dispatcher, $guard, $this->passthrough_presenter(), new Wp_Http_Request() );
        $result3      = $controller_f->draw_page( array( 'tournament' => 1, 'league' => 10 ), array() );
        self::assertSame( '2024', (string) $result3['view_model']->season );
    }

    public function test_draw_page_sanitizes_and_passes_page_and_view_to_view_model(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $tournament = $this->create_tournament_instance( 1, 'Test Tournament', 2024 );
        $league     = $this->create_mock_league();

        $tournament_service = $this->createMock( Tournament_Service::class );
        $tournament_service->method( 'get_tournament' )->willReturn( $tournament );
        $tournament_service->method( 'get_draw_data' )->willReturn(
            new Tournament_Draw_Data_DTO(
                tournament: $tournament,
                league: $league,
                tab: 'draw',
                season: '2024'
            )
        );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $league );

        $guard      = $this->createMock( Action_Guard_Interface::class );
        $dispatcher = $this->create_draw_action_dispatcher(
            $this->createMock( Draw_Action_Handler_Interface::class ),
            $guard
        );

        $controller = new Tournament_Draw_Admin_Controller( $tournament_service, $tournament_service, $league_service, $dispatcher, $guard, $this->passthrough_presenter(), new Wp_Http_Request() );

        $result = $controller->draw_page(
            array(
                'tournament' => 1,
                'league'     => 10,
                'page'       => 'racketmanager-tournaments',
                'view'       => 'finals',
            ),
            array()
        );

        self::assertSame( 'racketmanager-tournaments', $result['view_model']->page );
        self::assertSame( 'finals', $result['view_model']->view );
    }

    protected function tearDown(): void {
        unset( $_SERVER['REQUEST_METHOD'] );
        parent::tearDown();
    }
}
