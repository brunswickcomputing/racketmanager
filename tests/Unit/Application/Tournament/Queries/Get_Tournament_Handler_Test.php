<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Queries;

use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Finder_Interface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Handler;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Query;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\DTO\Tournament\Tournament_Details_DTO;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Infrastructure\Wordpress\Request\Request_Context;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

#[AllowMockObjectsWithoutExpectations]
final class Get_Tournament_Handler_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET = [];
        Request_Context::set_query_vars( null );
    }

    protected function tearDown(): void {
        Request_Context::set_query_vars( null );
        $this->restore_globals();
        parent::tearDown();
    }
    public function test_handle_sets_season_query_var_via_interface(): void {
        $tournament_service = $this->createMockForIntersectionOfInterfaces( array( Tournament_Finder_Interface::class, Tournament_Lookup_Interface::class ) );
        $query_vars         = $this->createMock( Query_Vars_Interface::class );

        $tournament = $this->createMock( Tournament::class );
        $tournament->method( 'get_season' )->willReturn( 2026 );
        $tournament->method( 'get_end_date' )->willReturn( '2026-08-01' );

        $competition = Competition_Test_Factory::create();
        $competition->set_age_group( 'Open' );

        $details = $this->createMock( Tournament_Details_DTO::class );
        $details->tournament  = $tournament;
        $details->competition = $competition;

        $tournament_service->expects( $this->once() )
            ->method( 'get_tournament_with_details' )
            ->with( 42 )
            ->willReturn( $details );

        $tournament_service->method( 'get_tournaments' )
            ->willReturn( [] );

        $query_vars->expects( $this->once() )
            ->method( 'set' )
            ->with( 'season', '2026' );

        $handler = new Get_Tournament_Handler(
            tournament_finder: $tournament_service,
            tournament_lookup: $tournament_service,
            query_vars: $query_vars
        );

        $query = new Get_Tournament_Query( tournament: 42 );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( $tournament, $result->tournament );
    }

    public function test_handle_gracefully_handles_null_query_vars(): void {
        $tournament_service = $this->createMockForIntersectionOfInterfaces( array( Tournament_Finder_Interface::class, Tournament_Lookup_Interface::class ) );

        $tournament = $this->createMock( Tournament::class );
        $tournament->method( 'get_season' )->willReturn( 2026 );
        $tournament->method( 'get_end_date' )->willReturn( '2026-08-01' );

        $competition = Competition_Test_Factory::create();
        $competition->set_age_group( 'Open' );

        $details = $this->createMock( Tournament_Details_DTO::class );
        $details->tournament  = $tournament;
        $details->competition = $competition;

        $tournament_service->method( 'get_tournament_with_details' )
            ->willReturn( $details );
        $tournament_service->method( 'get_tournaments' )
            ->willReturn( [] );

        $handler = new Get_Tournament_Handler(
            tournament_finder: $tournament_service,
            tournament_lookup: $tournament_service,
            query_vars: null
        );

        $query = new Get_Tournament_Query( tournament: 42 );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
    }

    public function test_handle_resolves_tab_from_query_vars_via_request_context(): void {
        $tournament_service = $this->createMockForIntersectionOfInterfaces( array( Tournament_Finder_Interface::class, Tournament_Lookup_Interface::class ) );
        $query_vars         = $this->createMock( Query_Vars_Interface::class );

        $tournament = $this->createMock( Tournament::class );
        $tournament->method( 'get_season' )->willReturn( 2026 );
        $tournament->method( 'get_end_date' )->willReturn( '2026-08-01' );

        $competition = Competition_Test_Factory::create();
        $competition->set_age_group( 'Open' );

        $details = $this->createMock( Tournament_Details_DTO::class );
        $details->tournament  = $tournament;
        $details->competition = $competition;

        $tournament_service->method( 'get_tournament_with_details' )
            ->willReturn( $details );
        $tournament_service->method( 'get_tournaments' )
            ->willReturn( [] );

        $query_vars->method( 'has' )
            ->willReturnCallback( fn( string $key ) => 'tab' === $key );
        $query_vars->method( 'get' )
            ->willReturnCallback(
                function ( string $key, mixed $fallback = null ): mixed {
                    return 'tab' === $key ? 'draws' : $fallback;
                }
            );

        $handler = new Get_Tournament_Handler(
            tournament_finder: $tournament_service,
            tournament_lookup: $tournament_service,
            query_vars: $query_vars
        );

        $query  = new Get_Tournament_Query( tournament: 42 );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( 'draws', $result->tab );
    }

    public function test_handle_defaults_tab_to_overview(): void {
        $tournament_service = $this->createMockForIntersectionOfInterfaces( array( Tournament_Finder_Interface::class, Tournament_Lookup_Interface::class ) );

        $tournament = $this->createMock( Tournament::class );
        $tournament->method( 'get_season' )->willReturn( 2026 );
        $tournament->method( 'get_end_date' )->willReturn( '2026-08-01' );

        $competition = Competition_Test_Factory::create();
        $competition->set_age_group( 'Open' );

        $details = $this->createMock( Tournament_Details_DTO::class );
        $details->tournament  = $tournament;
        $details->competition = $competition;

        $tournament_service->method( 'get_tournament_with_details' )
            ->willReturn( $details );
        $tournament_service->method( 'get_tournaments' )
            ->willReturn( [] );

        $handler = new Get_Tournament_Handler(
            tournament_finder: $tournament_service,
            tournament_lookup: $tournament_service,
            query_vars: null
        );

        $query  = new Get_Tournament_Query( tournament: 42 );
        $result = $handler->handle( $query );

        $this->assertFalse( $result->is_error() );
        $this->assertSame( 'overview', $result->tab );
    }
}
