<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Rest;

use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Finance\Commands\Update_Payment_Command;
use Racketmanager\Application\Finance\Commands\Update_Payment_Handler;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Command_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Payment_Service_Interface;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Team\Exceptions\Team_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Resources;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Season_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/../../wp-stubs.php';

class Rest_Resources_Test extends TestCase {
    private Simple_Container $container;
    private $competition_service;
    private $club_service;
    private $season_service;
    private $finance_service;
    private $adapter;
    private $rest_resources;

    protected function setUp(): void {
        parent::setUp();

                $this->competition_service = $this->createStub( Competition_Service::class );
        $this->club_service        = $this->createStub( Club_Service::class );
        $this->season_service      = $this->createStub( Season_Service::class );
        $this->finance_service     = $this->createStub( Finance_Service::class );

        $container = new Simple_Container();
        $container->set( Competition_Service::class, fn() => $this->competition_service );
        $container->set( Club_Service::class, fn() => $this->club_service );
        $container->set( Season_Service::class, fn() => $this->season_service );
        $container->set( Player_Service::class, fn() => $this->createStub( Player_Service::class ) );
        $container->set( Registration_Service_Interface::class, fn() => $this->createStub( Registration_Service::class ) );
        $container->set( Finance_Service::class, fn() => $this->finance_service );
        $container->alias( Invoice_Query_Service_Interface::class, Finance_Service::class );
        $container->alias( Invoice_Command_Service_Interface::class, Finance_Service::class );
        $container->alias( Charge_Service_Interface::class, Finance_Service::class );
        $container->alias( Payment_Service_Interface::class, Finance_Service::class );
        $container->set( Rest_Controller_Adapter::class, fn() => $this->adapter );
        $container->set(
            League_Query_Service::class,
            new League_Query_Service(
                $this->createStub( League_Repository_Interface::class ),
                $this->createStub( Fixture_Repository_Interface::class ),
                $this->createStub( Rubber_Repository_Interface::class )
            )
        );
        $container->set( League_Repository_Interface::class, fn() => $this->create_lookup_league_repository() );
        $container->set( Event_Repository_Interface::class, fn() => $this->create_lookup_event_repository() );
        $container->set( Option_Service::class, $this->createStub( Option_Service::class ) );

        $this->container = $container;
        $this->rest_resources = $this->create_rest_resources();
    }

    /**
     * League repository stub resolving ids/names from `$GLOBALS['wp_stubs_leagues']`
     * (mirrors the legacy `get_league()` helper stub the resource used to rely on).
     */
    private function create_lookup_league_repository(): League_Repository_Interface {
        $repository = $this->createStub( League_Repository_Interface::class );
        $repository->method( 'find_by_id' )->willReturnCallback(
            static fn( $id ): ?League => $GLOBALS['wp_stubs_leagues'][ $id ] ?? null
        );
        $repository->method( 'find_by_name' )->willReturnCallback(
            static fn( string $name ): ?League => $GLOBALS['wp_stubs_leagues'][ $name ] ?? null
        );
        return $repository;
    }

    /**
     * Event repository stub resolving ids/names from `$GLOBALS['wp_stubs_events']`.
     */
    private function create_lookup_event_repository(): Event_Repository_Interface {
        $repository = $this->createStub( Event_Repository_Interface::class );
        $repository->method( 'find_by_id' )->willReturnCallback(
            static fn( $id ): ?Event => $GLOBALS['wp_stubs_events'][ $id ] ?? null
        );
        $repository->method( 'find_by_name' )->willReturnCallback(
            static fn( string $name ): ?Event => $GLOBALS['wp_stubs_events'][ $name ] ?? null
        );
        return $repository;
    }

    /**
     * Query services are resolved from the container in the constructor, so tests that rebind
     * `league_query_service` must rebuild the resource afterwards.
     */
    private function create_rest_resources(): Rest_Resources {
        $container     = $this->container;
        $this->adapter = new Rest_Controller_Adapter(
            new Wp_Http_Request(),
            team_repository: $container->has_definition( Team_Repository_Interface::class ) ? $container->get( Team_Repository_Interface::class ) : null,
            competition_service: $this->competition_service
        );

        return new Rest_Resources(
            $this->container,
            $this->adapter,
            $this->competition_service,
            $this->club_service,
            $this->season_service
        );
    }

    private function bind_league_query_service( League_Repository_Interface $league_repository, Fixture_Repository_Interface $fixture_repository ): void {
        $this->container->set(
            League_Query_Service::class,
            new League_Query_Service(
                $league_repository,
                $fixture_repository,
                $this->createStub( Rubber_Repository_Interface::class )
            )
        );
        $this->rest_resources = $this->create_rest_resources();
    }

    private function configure_league_match_fixtures( array $fixtures, ?League_Repository_Interface $league_repository = null ): League_Repository_Interface {
        $league_repository ??= $this->createStub( League_Repository_Interface::class );
        $league_repository->method( 'query_matches' )->willReturn(
            array_map( static fn( Fixture $fixture ): object => (object) [ 'id' => $fixture->get_id() ], $fixtures )
        );

        $fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repository->method( 'find_by_id' )->willReturnCallback(
            static function ( int $id ) use ( $fixtures ): ?Fixture {
                foreach ( $fixtures as $fixture ) {
                    if ( $fixture->get_id() === $id ) {
                        return $fixture;
                    }
                }
                return null;
            }
        );

        $this->bind_league_query_service( $league_repository, $fixture_repository );

        return $league_repository;
    }

    public function test_adapter_is_explicitly_injected_instead_of_resolved_from_container(): void {
        $league_repository = $this->createStub( League_Repository_Interface::class );
        $adapter           = new Rest_Controller_Adapter( new Wp_Http_Request(), $league_repository );

        $container = new Simple_Container();
        $container->set( Competition_Service::class, fn() => $this->competition_service );
        $container->set( Club_Service::class, fn() => $this->club_service );
        $container->set( Season_Service::class, fn() => $this->season_service );
        $container->set( League_Repository_Interface::class, fn() => $league_repository );
        $container->set( Rest_Controller_Adapter::class, fn() => $this->createStub( Rest_Controller_Adapter::class ) );

        $resources = new Rest_Resources( $container, $adapter );

        $resolved_adapter = ( new \ReflectionProperty( Rest_Resources::class, 'adapter' ) )->getValue( $resources );
        self::assertSame( $adapter, $resolved_adapter );
        self::assertSame(
            $league_repository,
            ( new \ReflectionProperty( Rest_Controller_Adapter::class, 'league_repository' ) )->getValue( $resolved_adapter )
        );
    }

    public function test_register_routes_registers_all_expected_endpoints(): void {
        $GLOBALS['wp_stubs_registered_rest_routes'] = array();

        $this->rest_resources->register_routes();

        $routes = $GLOBALS['wp_stubs_registered_rest_routes']['racketmanager/v1'] ?? array();
        self::assertArrayHasKey( '/stripe', $routes );
        self::assertArrayHasKey( '/standings', $routes );
        self::assertArrayHasKey( '/fixtures', $routes );
        self::assertArrayHasKey( '/results', $routes );
        self::assertArrayHasKey( '/results/schema', $routes );
    }

    public function test_get_item_permissions_check_allows_public_requests(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        self::assertTrue( $this->rest_resources->get_item_permissions_check( $request ) );
    }

    public function test_get_matches_uses_competition_service(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $request->set_param( 'competition', 'test-competition' );
        $request->set_param( 'season', '2024' );

        $competition = Competition_Test_Factory::create(
            id: 123,
            seasons: Competition_Test_Factory::season_map( '2024' ),
        );

        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::atLeastOnce() )
            ->method( 'get_competition' )
            ->with( 'test competition', 'name' )
            ->willReturn( $competition );

        $fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repository->expects( self::once() )
            ->method( 'find_all' )
            ->with(
                array(
                    'season'         => '2024',
                    'competition_id' => 123,
                )
            )
            ->willReturn( array() );

        $this->container->set( Competition_Service::class, fn() => $competition_service );
        $this->container->set( Fixture_Repository_Interface::class, fn() => $fixture_repository );

        $rest_resources = new Rest_Resources(
            $this->container,
            $this->adapter,
            $competition_service,
            $this->club_service,
            $this->season_service,
            null,
            null,
            null,
            null,
            $fixture_repository
        );

        $response = $rest_resources->get_matches( $request );
        if ( $response instanceof WP_Error ) {
            $this->fail( 'REST request failed with WP_Error: ' . $response->get_error_message() );
        }
        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
    }

    public function test_get_matches_with_league_and_days_parameter(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/results' );
        $request->set_param( 'league', 'division-1' );
        $request->set_param( 'days', '10' );

        $league = League_Test_Factory::from_object( (object) array( 'id' => 3, 'title' => 'Division 1' ) );
        $match = new Fixture();
        $match->set_id( 31 );
        $match->set_league_id( 3 );
        $match->set_league( (object) array( 'title' => 'Division 1' ) );
        $match->set_teams(
            array(
                'home' => (object) array( 'title' => 'Team A' ),
                'away' => (object) array( 'title' => 'Team B' ),
            )
        );
        $match->set_date( '2026-05-10 14:00:00' );
        $match->set_start_time( '14:00' );
        $match->set_winner_id( 1 );
        $match->set_status( null );

        $league_repository = $this->createMock( League_Repository_Interface::class );
        $league_repository->expects( self::once() )
            ->method( 'query_matches' )
            ->with(
                3,
                self::callback(
                    function ( array $args ) {
                        return ( $args['time'] ?? null ) === 'latest'
                        && ( $args['days'] ?? null ) === 10;
                    }
                ),
                false
            )
            ->willReturn( array( (object) [ 'id' => $match->get_id() ] ) );

        $fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repository->method( 'find_by_id' )->willReturn( $match );
        $this->bind_league_query_service( $league_repository, $fixture_repository );

        $GLOBALS['wp_stubs_leagues']['division 1'] = $league;

        $response = $this->rest_resources->get_matches( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
        $data = $response->get_data();
        self::assertCount( 1, $data );
        self::assertSame( 'Division 1', $data[0]->league );

        unset( $GLOBALS['wp_stubs_leagues']['division 1'] );
    }

    public function test_get_matches_with_missing_grouping_returns_wp_error(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $request->set_param( 'season', '2024' );

        $response = $this->rest_resources->get_matches( $request );
        self::assertInstanceOf( WP_Error::class, $response );
        self::assertSame( 'rest_invalid_param', $response->get_error_code() );
        self::assertSame( 400, $response->get_error_data()['status'] );
    }

    public function test_get_matches_with_invalid_club_returns_wp_error(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $request->set_param( 'club', 'unknown-club' );

        $club_service = $this->createMock( Club_Service::class );
        $club_service->expects( self::once() )
            ->method( 'get_club_by_shortcode' )
            ->with( 'unknown club' )
            ->willThrowException( new Club_Not_Found_Exception( 'Club not found' ) );

        $rest_resources = new Rest_Resources(
            $this->container,
            $this->adapter,
            $this->competition_service,
            $club_service,
            $this->season_service
        );

        $response = $rest_resources->get_matches( $request );
        self::assertInstanceOf( WP_Error::class, $response );
        self::assertSame( 'rest_invalid_param', $response->get_error_code() );
        self::assertSame( 400, $response->get_error_data()['status'] );
    }

    public function test_get_matches_with_unknown_competition_returns_400(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $request->set_param( 'competition', 'unknown-competition' );
        $request->set_param( 'season', '2024' );

        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 'unknown competition', 'name' )
            ->willThrowException( new Competition_Not_Found_Exception( 'Competition not found' ) );

        $rest_resources = new Rest_Resources(
            $this->container,
            $this->adapter,
            $competition_service,
            $this->club_service,
            $this->season_service
        );

        $response = $rest_resources->get_matches( $request );
        self::assertInstanceOf( WP_Error::class, $response );
        self::assertSame( 'rest_invalid_param', $response->get_error_code() );
        self::assertSame( 400, $response->get_error_data()['status'] );
        self::assertSame( 'Competition not found', $response->get_error_message() );
    }

    public function test_get_matches_with_unknown_numeric_competition_returns_400(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $request->set_param( 'competition', '999' );
        $request->set_param( 'season', '2024' );

        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::once() )
            ->method( 'get_by_id' )
            ->with( 999 )
            ->willThrowException( new Competition_Not_Found_Exception( 'Competition not found' ) );

        $rest_resources = new Rest_Resources(
            $this->container,
            $this->adapter,
            $competition_service,
            $this->club_service,
            $this->season_service
        );

        $response = $rest_resources->get_matches( $request );
        self::assertInstanceOf( WP_Error::class, $response );
        self::assertSame( 'rest_invalid_param', $response->get_error_code() );
        self::assertSame( 400, $response->get_error_data()['status'] );
        self::assertSame( 'Competition not found', $response->get_error_message() );
    }

    public function test_get_matches_with_real_fixture_returns_populated_fields_and_score(): void {
        $home_team = $this->createStub( Team::class );
        $home_team->method( 'get_name' )->willReturn( 'Home Tennis Club' );

        $away_team = $this->createStub( Team::class );
        $away_team->method( 'get_name' )->willReturn( 'Away Tennis Club' );

        $team_repo = $this->createStub( Team_Repository_Interface::class );
        $team_repo->method( 'find_by_id' )->willReturnCallback(
            fn( int $id ) => 5 === $id ? $home_team : ( 6 === $id ? $away_team : null )
        );

        $league = League_Test_Factory::from_object( (object) array( 'id' => 3, 'title' => 'Premier "Division"' ) );
        $league->set_seasons( [ '2026' ] );
        $league_repo = $this->createStub( League_Repository_Interface::class );
        $league_repo->method( 'find_by_id' )->willReturn( $league );
        $this->competition_service->method( 'get_league_repository' )->willReturn( $league_repo );

        $container = $this->container;
        $container->set( Team_Repository_Interface::class, fn() => $team_repo );

        $fixture = new Fixture();
        $fixture->set_id( 42 );
        $fixture->set_league_id( 3 );
        $fixture->set_home_team( '5' );
        $fixture->set_away_team( '6' );
        $fixture->set_winner_id( 5 );
        $fixture->set_home_points( '6' );
        $fixture->set_away_points( '3' );
        $fixture->set_status( 0 );
        $fixture->set_date( '2026-05-01 19:30:00' );
        $fixture->set_start_time( '19:30' );

        $this->configure_league_match_fixtures( [ $fixture ], $league_repo );
        $GLOBALS['wp_stubs_leagues']['premier division'] = $league;

        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $request->set_param( 'league', 'premier-division' );
        $request->set_param( 'season', '2026' );

        $response = $this->rest_resources->get_matches( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );

        $data = $response->get_data();
        self::assertIsArray( $data );
        self::assertCount( 1, $data );

        $item = $data[0];
        self::assertSame( 'Premier Division', $item->league );
        self::assertSame( 'Home Tennis Club', $item->home_team );
        self::assertSame( 'Away Tennis Club', $item->away_team );
        self::assertSame( '2026-05-01', $item->match_date );
        self::assertSame( '19:30', $item->match_time );
        self::assertSame( '6 - 3', $item->score );
        self::assertSame( 'Complete', $item->status );

        unset( $GLOBALS['wp_stubs_leagues']['premier division'] );
    }

    public function test_get_matches_with_missing_team_or_club_continues_and_populates_other_rows(): void {
        $home_team = $this->createStub( Team::class );
        $home_team->method( 'get_name' )->willReturn( 'Active Team 5' );

        $away_team = $this->createStub( Team::class );
        $away_team->method( 'get_name' )->willReturn( 'Active Team 6' );

        $empty_title_team = new Team();
        $empty_title_team->set_title( '' );

        $team_repo = $this->createStub( Team_Repository_Interface::class );
        $team_repo->method( 'find_by_id' )->willReturnCallback(
            function ( int $id ) use ( $home_team, $away_team, $empty_title_team ) {
                if ( 5 === $id ) {
                      return $home_team;
                }
                if ( 6 === $id ) {
                    return $away_team;
                }
                if ( 777 === $id ) {
                    return $empty_title_team;
                }
                if ( 999 === $id ) {
                    return null;
                }
                if ( 888 === $id ) {
                    throw new Team_Not_Found_Exception( 'Missing team 888' );
                }
                return null;
            }
        );

        $league = League_Test_Factory::from_object( (object) array( 'id' => 3, 'title' => 'Division 1' ) );
        $league_repo = $this->createStub( League_Repository_Interface::class );
        $league_repo->method( 'find_by_id' )->willReturn( $league );
        $this->competition_service->method( 'get_league_repository' )->willReturn( $league_repo );

        $container = $this->container;
        $container->set( Team_Repository_Interface::class, fn() => $team_repo );

        $fixture1 = new Fixture();
        $fixture1->set_id( 1 );
        $fixture1->set_league_id( 3 );
        $fixture1->set_home_team( '5' );
        $fixture1->set_away_team( '6' );

        $fixture2 = new Fixture();
        $fixture2->set_id( 2 );
        $fixture2->set_league_id( 3 );
        $fixture2->set_home_team( '999' );
        $fixture2->set_away_team( '6' );

        $fixture3 = new Fixture();
        $fixture3->set_id( 3 );
        $fixture3->set_league_id( 3 );
        $fixture3->set_home_team( '888' );
        $fixture3->set_away_team( '5' );

        $fixture4 = new Fixture();
        $fixture4->set_id( 4 );
        $fixture4->set_league_id( 3 );
        $fixture4->set_home_team( '777' );
        $fixture4->set_away_team( 'Winner of Semi 1' );

        $this->configure_league_match_fixtures( [ $fixture1, $fixture2, $fixture3, $fixture4 ], $league_repo );
        $GLOBALS['wp_stubs_leagues']['division 1'] = $league;
        $league->set_seasons( [ '2026' ] );

        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $request->set_param( 'league', 'division-1' );
        $request->set_param( 'season', '2026' );

        $response = $this->rest_resources->get_matches( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
        $data = $response->get_data();
        self::assertCount( 4, $data );

        self::assertSame( 'Active Team 5', $data[0]->home_team );
        self::assertSame( 'Active Team 6', $data[0]->away_team );
        self::assertSame( '', $data[1]->home_team );
        self::assertSame( 'Active Team 6', $data[1]->away_team );
        self::assertSame( '', $data[2]->home_team );
        self::assertSame( 'Active Team 5', $data[2]->away_team );
        self::assertSame( '', $data[3]->home_team );
        self::assertSame( 'Winner of Semi 1', $data[3]->away_team );

        unset( $GLOBALS['wp_stubs_leagues']['division 1'] );
    }

    public function test_get_matches_memoizes_league_and_team_queries_across_collection(): void {
        $teams_data = array(
            10 => 'Park Tennis Club',
            20 => 'Grove Tennis Club',
            30 => 'Oak Tennis Club',
        );

        $team_lookup_count = array();
        $team_repo = $this->createStub( Team_Repository_Interface::class );
        $team_repo->method( 'find_by_id' )->willReturnCallback(
            function ( int $id ) use ( &$teams_data, &$team_lookup_count ) {
                $team_lookup_count[ $id ] = ( $team_lookup_count[ $id ] ?? 0 ) + 1;
                if ( isset( $teams_data[ $id ] ) ) {
                      $team = $this->createStub( Team::class );
                      $team->method( 'get_name' )->willReturn( $teams_data[ $id ] );
                      return $team;
                }
                return null;
            }
        );

        $league_lookup_count = 0;
        $league = League_Test_Factory::from_object( (object) array( 'id' => 100, 'title' => 'Memoized League' ) );
        $league->set_seasons( [ '2026' ] );
        $league_repo = $this->createStub( League_Repository_Interface::class );
        $league_repo->method( 'find_by_id' )->willReturnCallback(
            // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
            function ( int $id ) use ( $league, &$league_lookup_count ) {
                $league_lookup_count++;
                return $league;
            }
        );
        $this->competition_service->method( 'get_league_repository' )->willReturn( $league_repo );

        $container = $this->container;
        $container->set( Team_Repository_Interface::class, fn() => $team_repo );

        $fixtures = array();
        for ( $i = 1; $i <= 5; $i++ ) {
            $f = new Fixture();
            $f->set_id( $i );
            $f->set_league_id( 100 );
            $f->set_home_team( '10' );
            $f->set_away_team( '20' );
            $fixtures[] = $f;
        }

        $matches_to_return = $fixtures;
        $league_repo->method( 'query_matches' )->willReturnCallback(
            static function () use ( &$matches_to_return ): array {
                return array_map( static fn( Fixture $fixture ): object => (object) [ 'id' => $fixture->get_id() ], $matches_to_return );
            }
        );
        $fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repository->method( 'find_by_id' )->willReturnCallback(
            static function ( int $id ) use ( &$matches_to_return ): ?Fixture {
                foreach ( $matches_to_return as $fixture ) {
                    if ( $fixture->get_id() === $id ) {
                        return $fixture;
                    }
                }
                return null;
            }
        );
        $this->bind_league_query_service( $league_repo, $fixture_repository );
        $GLOBALS['wp_stubs_leagues']['memoized league'] = $league;

        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $request->set_param( 'league', 'memoized-league' );
        $request->set_param( 'season', '2026' );

        $response = $this->rest_resources->get_matches( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
        self::assertCount( 5, $response->get_data() );

        // Assert memoization: 1 lookup for league 100, 1 for team 10, 1 for team 20 across 5 fixtures
        self::assertSame( 1, $league_lookup_count );
        self::assertSame( 1, $team_lookup_count[10] ?? 0 );
        self::assertSame( 1, $team_lookup_count[20] ?? 0 );

        // Second call: update team name and set fixture with team 30 to verify per-call cache reset
        $teams_data[10]    = 'Park Tennis Club Renamed';
        $f_new = new Fixture();
        $f_new->set_id( 6 );
        $f_new->set_league_id( 100 );
        $f_new->set_home_team( '10' );
        $f_new->set_away_team( '30' );
        $matches_to_return = array( $f_new );

        $response2 = $this->rest_resources->get_matches( $request );
        self::assertSame( 200, $response2->get_status() );
        $data2 = $response2->get_data();
        self::assertCount( 1, $data2 );
        self::assertSame( 'Park Tennis Club Renamed', $data2[0]->home_team );
        self::assertSame( 'Oak Tennis Club', $data2[0]->away_team );

        // Verify lookups were triggered freshly for the second get_matches call
        self::assertSame( 2, $team_lookup_count[10] );
        self::assertSame( 1, $team_lookup_count[30] );

        unset( $GLOBALS['wp_stubs_leagues']['memoized league'] );
    }

    public function test_get_standings_with_league(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/standings' );
        $request->set_param( 'league', 'premier-league' );
        $request->set_param( 'season', '2026' );

        $event = new Event();
        $event->set_id( 50 );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 10, 'title' => 'Premier League', 'seasons' => [ '2026' => [ 'name' => '2026' ] ] ] );
        $league->set_current_season( [ 'name' => '2026' ] );
        $league->set_event( $event );

        $team_item = new \stdClass();
        $team_item->table_id = 1;
        $team_item->id = 1;
        $team_item->title = 'First Team';
        $team_item->season = '2026';
        $team_item->rank = 1;
        $team_item->status = 'active';
        $team_item->done_matches = 4;
        $team_item->won_matches = 4;
        $team_item->draw_matches = 0;
        $team_item->lost_matches = 0;
        $team_item->points_plus = 12;
        $team_item->points_minus = 0;
        $league_team = League_Team::from_object( $team_item );

        $league_repo = $this->createMock( League_Repository_Interface::class );
        $league_repo->expects( self::once() )
            ->method( 'query_league_teams' )
            ->with( 10, self::callback( fn( $args ) => '2026' === ( $args['season'] ?? null ) && 0 === ( $args['club'] ?? null ) ), false )
            ->willReturn( array( $team_item ) );
        $league_repo->expects( self::once() )->method( 'find_by_name' )->with( 'premier league' )->willReturn( $league );
        $league_repo->expects( self::once() )->method( 'find_by_id' )->with( 10 )->willReturn( $league );
        $league_team_repo = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface::class );
        $league_team_repo->expects( self::once() )->method( 'find_by_id' )->with( 1 )->willReturn( $league_team );
        $this->container->set( League_Repository_Interface::class, fn() => $league_repo );
        $this->container->set( League_Team_Repository_Interface::class, fn() => $league_team_repo );
        $this->container->set( League_Query_Service::class, fn() => new \Racketmanager\Services\Competition\League_Query_Service( $league_repo, league_team_repository: $league_team_repo ) );
        $this->rest_resources = $this->create_rest_resources();

        $GLOBALS['wp_stubs_leagues']['premier league'] = $league;
        $GLOBALS['wp_stubs_leagues'][10] = $league;
        $GLOBALS['wp_stubs_events'][50] = $event;

        $response = $this->rest_resources->get_standings( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
        $data = $response->get_data();
        self::assertCount( 1, $data );
        self::assertSame( 'Premier League', $data[0]->league );
        self::assertSame( 'First Team', $data[0]->team );
        self::assertSame( 12.0, $data[0]->points );

        unset( $GLOBALS['wp_stubs_leagues']['premier league'], $GLOBALS['wp_stubs_leagues'][10], $GLOBALS['wp_stubs_events'][50] );
    }

    public function test_league_and_event_repositories_are_resolved_from_container_and_used(): void {
        $league = League_Test_Factory::from_object( (object) array( 'id' => 7, 'title' => 'Container League' ) );
        $event  = $this->createStub( Event::class );
        $event->method( 'get_seasons' )->willReturn( array( '2026' => array( 'name' => '2026' ) ) );

        $league_repository = $this->createMock( League_Repository_Interface::class );
        $league_repository->expects( self::once() )->method( 'find_by_name' )->with( 'container league' )->willReturn( $league );
        $league_repository->method( 'query_matches' )->willReturn( array() );

        // Called by Rest_Resources::resolve_event().
        $event_repository = $this->createMock( Event_Repository_Interface::class );
        $event_repository->expects( self::once() )->method( 'find_by_name' )->with( 'container event' )->willReturn( $event );

        $event_query_service = $this->createStub( \Racketmanager\Services\Competition\Event_Query_Service::class );
        $event_query_service->method( 'get_matches' )->willReturn( array() );

        $this->container->set( League_Repository_Interface::class, fn() => $league_repository );
        $this->container->set( Event_Repository_Interface::class, fn() => $event_repository );
        $this->container->set( Event_Query_Service::class, fn() => $event_query_service );
        $this->bind_league_query_service( $league_repository, $this->createStub( Fixture_Repository_Interface::class ) );

        $league_request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $league_request->set_param( 'league', 'container-league' );
        $league_response = $this->rest_resources->get_matches( $league_request );
        self::assertInstanceOf( WP_REST_Response::class, $league_response );
        self::assertSame( 200, $league_response->get_status() );

        $event_request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $event_request->set_param( 'event', 'container-event' );
        $event_request->set_param( 'season', '2026' );
        $event_response = $this->rest_resources->get_matches( $event_request );
        self::assertInstanceOf( WP_REST_Response::class, $event_response );
        self::assertSame( 200, $event_response->get_status() );
    }

    public function test_constructor_repository_overrides_take_precedence_over_container(): void {
        $league = League_Test_Factory::from_object( (object) array( 'id' => 8, 'title' => 'Injected League' ) );

        $container_repository = $this->createMock( League_Repository_Interface::class );
        $container_repository->expects( self::never() )->method( 'find_by_name' );
        $this->container->set( League_Repository_Interface::class, fn() => $container_repository );

        $injected_repository = $this->createMock( League_Repository_Interface::class );
        $injected_repository->expects( self::once() )->method( 'find_by_name' )->with( 'injected league' )->willReturn( $league );
        $injected_repository->method( 'query_matches' )->willReturn( array() );

        $rest_resources = new Rest_Resources(
            $this->container,
            $this->adapter,
            $this->competition_service,
            $this->club_service,
            $this->season_service,
            new League_Query_Service( $injected_repository, $this->createStub( Fixture_Repository_Interface::class ), $this->createStub( Rubber_Repository_Interface::class ) ),
            null,
            $injected_repository
        );

        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/fixtures' );
        $request->set_param( 'league', 'injected-league' );
        $response = $rest_resources->get_matches( $request );
        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
    }

    public function test_get_standings_with_competition_and_season_casts_season_to_int(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/standings' );
        $request->set_param( 'competition', 'test-competition' );
        $request->set_param( 'season', '2024' );

        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::once() )
            ->method( 'get_events_for_competition' )
            ->with( 'test competition', 2024 )
            ->willReturn( array() );

        $rest_resources = new Rest_Resources(
            $this->container,
            $this->adapter,
            $competition_service,
            $this->club_service,
            $this->season_service
        );

        $response = $rest_resources->get_standings( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
    }

    public function test_get_standings_with_invalid_club_returns_wp_error(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/standings' );
        $request->set_param( 'club', 'non-existent' );

        $club_service = $this->createMock( Club_Service::class );
        $club_service->expects( self::once() )
            ->method( 'get_club_by_shortcode' )
            ->with( 'non existent' )
            ->willThrowException( new Club_Not_Found_Exception( 'Club not found' ) );

        $rest_resources = new Rest_Resources(
            $this->container,
            $this->adapter,
            $this->competition_service,
            $club_service,
            $this->season_service
        );

        $response = $rest_resources->get_standings( $request );
        self::assertInstanceOf( WP_Error::class, $response );
        self::assertSame( 'rest_invalid_param', $response->get_error_code() );
        self::assertSame( 400, $response->get_error_data()['status'] );
    }

    public function test_get_standings_missing_grouping_returns_wp_error(): void {
        $request = new WP_REST_Request( 'GET', '/racketmanager/v1/standings' );
        $request->set_param( 'season', '2026' );

        $response = $this->rest_resources->get_standings( $request );
        self::assertInstanceOf( WP_Error::class, $response );
        self::assertSame( 'rest_invalid_param', $response->get_error_code() );
        self::assertSame( 400, $response->get_error_data()['status'] );
    }

    public function test_get_public_item_schema_returns_valid_match_schema(): void {
        $schema = $this->rest_resources->get_public_item_schema();
        self::assertIsArray( $schema );
        self::assertSame( 'match', $schema['title'] ?? null );
        self::assertArrayHasKey( 'properties', $schema );
    }

    public function test_get_collection_params_returns_expected_structure(): void {
        $params = $this->rest_resources->get_collection_params();
        self::assertArrayHasKey( 'page', $params );
        self::assertArrayHasKey( 'per_page', $params );
        self::assertArrayHasKey( 'search', $params );
    }

    public function test_stripe_event_without_payload_returns_400_response(): void {
        $request = new WP_REST_Request( 'POST', '/racketmanager/v1/stripe' );
        $request->set_body( '' );

        ob_start();
        $response = $this->rest_resources->stripe_event( $request );
        ob_end_clean();

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 400, $response->get_status() );
    }

    private function stripe_payload( string $type = 'payment_intent.succeeded' ): string {
        return (string) json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
            array(
                'id'   => 'evt_test_1',
                'type' => $type,
                'data' => array(
                    'object' => array(
                        'id'     => 'pi_test_123',
                        'object' => 'payment_intent',
                    ),
                ),
            )
        );
    }

    public function test_stripe_event_with_payment_intent_succeeded_calls_update_payment(): void {
        $payment_handler = $this->createMock( Update_Payment_Handler::class );
        $container = new Simple_Container();
        $container->set( Competition_Service::class, fn() => $this->competition_service );
        $container->set( Club_Service::class, fn() => $this->club_service );
        $container->set( Season_Service::class, fn() => $this->season_service );
        $container->set( Update_Payment_Handler::class, fn() => $payment_handler );
        $container->set( Rest_Controller_Adapter::class, fn() => $this->adapter );

        $options = $this->createStub( Option_Service::class );
        $options->method( 'get_options' )->willReturn(
            array(
                'stripe_is_live'      => false,
                'api_secret_key_test' => 'sk_test_123',
            )
        );
        $container->set( Option_Service::class, $options );
        $resources = new Rest_Resources( $container, $this->adapter, $this->competition_service, $this->club_service, $this->season_service );

        $payment_handler->expects( self::once() )
            ->method( 'handle' )
            ->with(
                self::callback(
                    static fn( Update_Payment_Command $command ): bool =>
                    'pi_test_123' === $command->reference && 'paid' === $command->status
                )
            );

        $request = new WP_REST_Request( 'POST', '/racketmanager/v1/stripe' );
        $request->set_body( $this->stripe_payload() );

        $response = $resources->stripe_event( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
    }

    public function test_stripe_event_falls_back_to_finance_service_when_handler_not_in_container(): void {
        $finance_service = $this->createMock( Finance_Service::class );
        $container = new Simple_Container();
        $container->set( Competition_Service::class, fn() => $this->competition_service );
        $container->set( Club_Service::class, fn() => $this->club_service );
        $container->set( Season_Service::class, fn() => $this->season_service );
        $container->set( Finance_Service::class, fn() => $finance_service );
        $container->alias( Invoice_Query_Service_Interface::class, Finance_Service::class );
        $container->alias( Invoice_Command_Service_Interface::class, Finance_Service::class );
        $container->alias( Charge_Service_Interface::class, Finance_Service::class );
        $container->alias( Payment_Service_Interface::class, Finance_Service::class );
        $container->set( Rest_Controller_Adapter::class, fn() => $this->adapter );

        $options = $this->createStub( Option_Service::class );
        $options->method( 'get_options' )->willReturn(
            array(
                'stripe_is_live'      => false,
                'api_secret_key_test' => 'sk_test_123',
            )
        );
        $container->set( Option_Service::class, $options );
        $resources = new Rest_Resources( $container, $this->adapter, $this->competition_service, $this->club_service, $this->season_service );

        $finance_service->expects( self::once() )
            ->method( 'update_payment' )
            ->with( 'pi_test_123', 'paid' );

        $request = new WP_REST_Request( 'POST', '/racketmanager/v1/stripe' );
        $request->set_body( $this->stripe_payload() );

        $response = $resources->stripe_event( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
    }

    public function test_stripe_event_with_processing_dispatches_pending_status(): void {
        $payment_handler = $this->createMock( Update_Payment_Handler::class );
        $container = new Simple_Container();
        $container->set( Competition_Service::class, fn() => $this->competition_service );
        $container->set( Club_Service::class, fn() => $this->club_service );
        $container->set( Season_Service::class, fn() => $this->season_service );
        $container->set( Update_Payment_Handler::class, fn() => $payment_handler );
        $container->set( Rest_Controller_Adapter::class, fn() => $this->adapter );

        $options = $this->createStub( Option_Service::class );
        $options->method( 'get_options' )->willReturn(
            array(
                'stripe_is_live'      => false,
                'api_secret_key_test' => 'sk_test_123',
            )
        );
        $container->set( Option_Service::class, $options );
        $resources = new Rest_Resources( $container, $this->adapter, $this->competition_service, $this->club_service, $this->season_service );

        $payment_handler->expects( self::once() )
            ->method( 'handle' )
            ->with(
                self::callback(
                    static fn( Update_Payment_Command $command ): bool =>
                    'pi_test_123' === $command->reference && 'pending' === $command->status
                )
            );

        $request = new WP_REST_Request( 'POST', '/racketmanager/v1/stripe' );
        $request->set_body( $this->stripe_payload( 'payment_intent.processing' ) );

        $response = $resources->stripe_event( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
    }

    public function test_stripe_event_with_payment_failed_dispatches_failed_status(): void {
        $payment_handler = $this->createMock( Update_Payment_Handler::class );
        $container = new Simple_Container();
        $container->set( Competition_Service::class, fn() => $this->competition_service );
        $container->set( Club_Service::class, fn() => $this->club_service );
        $container->set( Season_Service::class, fn() => $this->season_service );
        $container->set( Update_Payment_Handler::class, fn() => $payment_handler );
        $container->set( Rest_Controller_Adapter::class, fn() => $this->adapter );

        $options = $this->createStub( Option_Service::class );
        $options->method( 'get_options' )->willReturn(
            array(
                'stripe_is_live'      => false,
                'api_secret_key_test' => 'sk_test_123',
            )
        );
        $container->set( Option_Service::class, $options );
        $resources = new Rest_Resources( $container, $this->adapter, $this->competition_service, $this->club_service, $this->season_service );

        $payment_handler->expects( self::once() )
            ->method( 'handle' )
            ->with(
                self::callback(
                    static fn( Update_Payment_Command $command ): bool =>
                    'pi_test_123' === $command->reference && 'failed' === $command->status
                )
            );

        $request = new WP_REST_Request( 'POST', '/racketmanager/v1/stripe' );
        $request->set_body( $this->stripe_payload( 'payment_intent.payment_failed' ) );

        $response = $resources->stripe_event( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 200, $response->get_status() );
    }

    public function test_stripe_event_with_invalid_signature_prevents_update(): void {
        $payment_handler = $this->createMock( Update_Payment_Handler::class );
        $finance_service = $this->createMock( Finance_Service::class );
        $container       = new Simple_Container();
        $container->set( Competition_Service::class, fn() => $this->competition_service );
        $container->set( Club_Service::class, fn() => $this->club_service );
        $container->set( Season_Service::class, fn() => $this->season_service );
        $container->set( Finance_Service::class, fn() => $finance_service );
        $container->alias( Invoice_Query_Service_Interface::class, Finance_Service::class );
        $container->alias( Invoice_Command_Service_Interface::class, Finance_Service::class );
        $container->alias( Charge_Service_Interface::class, Finance_Service::class );
        $container->alias( Payment_Service_Interface::class, Finance_Service::class );
        $container->set( Update_Payment_Handler::class, fn() => $payment_handler );
        $container->set( Rest_Controller_Adapter::class, fn() => $this->adapter );

        $options = $this->createStub( Option_Service::class );
        $options->method( 'get_options' )->willReturn(
            array(
                'stripe_is_live'        => false,
                'api_secret_key_test'   => 'sk_test_123',
                'api_endpoint_key_test' => 'whsec_test',
            )
        );
        $container->set( Option_Service::class, $options );
        $resources = new Rest_Resources( $container, $this->adapter, $this->competition_service, $this->club_service, $this->season_service );

        $payment_handler->expects( self::never() )->method( 'handle' );
        $finance_service->expects( self::never() )->method( 'update_payment' );

        $request = new WP_REST_Request( 'POST', '/racketmanager/v1/stripe' );
        $request->set_body( $this->stripe_payload() );
        $request->set_header( 'stripe_signature', 't=1,v1=bad' );

        ob_start();
        $response = $resources->stripe_event( $request );
        $output   = (string) ob_get_clean();

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 400, $response->get_status() );
        self::assertStringContainsString( 'validating signature', $output );
    }

    public function test_stripe_event_with_unresolvable_handler_returns_500(): void {
        $container = new Simple_Container();
        $container->set( Competition_Service::class, fn() => $this->competition_service );
        $container->set( Club_Service::class, fn() => $this->club_service );
        $container->set( Season_Service::class, fn() => $this->season_service );
        $container->set( Rest_Controller_Adapter::class, fn() => $this->adapter );

        $options = $this->createStub( Option_Service::class );
        $options->method( 'get_options' )->willReturn(
            array(
                'stripe_is_live'      => false,
                'api_secret_key_test' => 'sk_test_123',
            )
        );
        $container->set( Option_Service::class, $options );
        $resources = new Rest_Resources( $container, $this->adapter, $this->competition_service, $this->club_service, $this->season_service );

        $request = new WP_REST_Request( 'POST', '/racketmanager/v1/stripe' );
        $request->set_body( $this->stripe_payload( 'payment_intent.succeeded' ) );

        $response = $resources->stripe_event( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 500, $response->get_status() );
    }

    public function test_stripe_event_with_unhandled_event_type_returns_400(): void {
        $request = new WP_REST_Request( 'POST', '/racketmanager/v1/stripe' );
        $payload = json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
            array(
                'id'   => 'evt_test_unhandled',
                'type' => 'customer.created',
                'data' => array(
                    'object' => array(
                        'id' => 'cus_123',
                    ),
                ),
            )
        );
        $request->set_body( (string) $payload );

        $response = $this->rest_resources->stripe_event( $request );

        self::assertInstanceOf( WP_REST_Response::class, $response );
        self::assertSame( 400, $response->get_status() );
    }

    public function test_get_collection_params_populates_event_and_league_enums_from_repositories(): void {
        $event  = (object) array( 'name' => 'Men\'s Singles' );
        $league = (object) array( 'title' => 'Division 1' );

        $event_repository = $this->createMock( Event_Repository_Interface::class );
        $event_repository->expects( self::once() )->method( 'find_all' )->willReturn( array( $event ) );

        $league_repository = $this->createMock( League_Repository_Interface::class );
        $league_repository->expects( self::once() )->method( 'find_all' )->willReturn( array( $league ) );

        $rest_resources = new Rest_Resources(
            $this->container,
            $this->adapter,
            $this->competition_service,
            $this->club_service,
            $this->season_service,
            null,
            null,
            $league_repository,
            $event_repository
        );

        $params = $rest_resources->get_collection_params();

        $event_arg  = ( new \ReflectionMethod( $rest_resources, 'get_arg' ) )->invoke( $rest_resources, 'event' );
        $league_arg = ( new \ReflectionMethod( $rest_resources, 'get_arg' ) )->invoke( $rest_resources, 'league' );

        self::assertSame( array( 'mens-singles' ), $event_arg['enum'] );
        self::assertSame( array( 'division-1' ), $league_arg['enum'] );
    }
}
