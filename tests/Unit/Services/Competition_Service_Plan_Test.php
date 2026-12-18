<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Season\Ports\Season_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Services\Competition_Service;

#[AllowMockObjectsWithoutExpectations]
class Competition_Service_Plan_Test extends TestCase {
    private Competition_Service $service;
    private $competition_repository;
    private $fixture_repository;

    protected function setUp(): void {
        parent::setUp();

        $this->competition_repository = $this->createMock( Competition_Repository_Interface::class );
        $this->fixture_repository     = $this->createMock( Fixture_Repository_Interface::class );

        $this->service = new Competition_Service(
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            $this->competition_repository,
            $this->createMock( Club_Repository_Interface::class ),
            $this->createMock( Event_Repository_Interface::class ),
            $this->createMock( League_Repository_Interface::class ),
            $this->createMock( League_Team_Repository_Interface::class ),
            $this->createMock( Season_Repository_Interface::class ),
            $this->createMock( Team_Repository_Interface::class ),
            $this->fixture_repository
        );
    }

    public function test_save_plan_updates_fixtures_and_competition_order_of_play(): void {
        $competition_id = 7;
        $season         = 2026;
        $courts         = array( 'Court 1', 'Court 2' );
        $start_times    = array( '10:00', '11:00' );
        $matches        = array(
            array( '101', '102' ),
            array( '103' ),
        );
        $match_times    = array(
            array( 0, 3600 ),
            array( 0 ),
        );

        $season_data = array(
            'date_start'  => '2026-06-01',
            'date_end'    => '2026-06-30',
            'orderofplay' => array(),
        );

        $competition = $this->createMock( Competition::class );
        $competition->expects( $this->atLeastOnce() )->method( 'get_season_by_name' )->with( '2026' )->willReturn( $season_data );
        $competition->method( 'get_seasons' )->willReturn(
            array(
                2026 => $season_data,
            )
        );

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( $competition_id )
            ->willReturn( $competition );

        $fixture_101 = $this->createMock( Fixture::class );
        $fixture_101->method( 'get_date' )->willReturn( '2026-06-15 00:00:00' );
        $fixture_101->expects( $this->once() )
            ->method( 'set_finals_data' )
            ->with( '2026-06-15 10:00', 'Court 1' );

        $fixture_102 = $this->createMock( Fixture::class );
        $fixture_102->method( 'get_date' )->willReturn( null );
        $fixture_102->expects( $this->once() )
            ->method( 'set_finals_data' )
            ->with( '2026-06-30 11:00', 'Court 1' );

        $fixture_103 = $this->createMock( Fixture::class );
        $fixture_103->method( 'get_date' )->willReturn( '0000-00-00 00:00:00' );
        $fixture_103->expects( $this->once() )
            ->method( 'set_finals_data' )
            ->with( '2026-06-30 11:00', 'Court 2' );

        $this->fixture_repository->expects( $this->exactly( 3 ) )
            ->method( 'find_by_id' )
            ->willReturnMap(
                array(
                    array( 101, $fixture_101 ),
                    array( 102, $fixture_102 ),
                    array( 103, $fixture_103 ),
                )
            );

        $this->fixture_repository->expects( $this->exactly( 3 ) )
            ->method( 'save' )
            ->willReturn( 1 );

        $competition->expects( $this->once() )
            ->method( 'set_seasons' )
            ->with(
                $this->callback(
                    function ( array $seasons ) use ( $season ): bool {
                        $orderofplay = $seasons[ $season ]['orderofplay'] ?? null;
                        return is_array( $orderofplay )
                            && count( $orderofplay ) === 2
                            && 'Court 1' === $orderofplay[0]['court']
                            && 'Court 2' === $orderofplay[1]['court'];
                    }
                )
            );

        $this->competition_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $competition )
            ->willReturn( 1 );

        $result = $this->service->save_plan( $competition_id, $season, $courts, $start_times, $matches, $match_times );
        $this->assertSame( 1, $result );
    }

    public function test_reset_plan_flattens_multidimensional_matches_and_resets_fixtures(): void {
        $competition_id = 7;
        $season         = 2026;
        $matches        = array(
            array( '101', '102' ),
            array( 103, '' ),
        );

        $season_data = array(
            'date_start'  => '2026-06-01',
            'date_end'    => '2026-06-25',
            'orderofplay' => array( 'court' => 'Court 1' ),
        );

        $competition = $this->createMock( Competition::class );
        $competition->expects( $this->atLeastOnce() )->method( 'get_season_by_name' )->with( '2026' )->willReturn( $season_data );
        $competition->method( 'get_seasons' )->willReturn(
            array(
                2026 => $season_data,
            )
        );

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( $competition_id )
            ->willReturn( $competition );

        $fixture_101 = $this->createMock( Fixture::class );
        $fixture_101->method( 'get_date' )->willReturn( '2026-06-20 12:30:00' );
        $fixture_101->expects( $this->once() )
            ->method( 'reset_finals_data' )
            ->with( '2026-06-20 00:00' );

        $fixture_102 = $this->createMock( Fixture::class );
        $fixture_102->method( 'get_date' )->willReturn( null );
        $fixture_102->expects( $this->once() )
            ->method( 'reset_finals_data' )
            ->with( '2026-06-25 00:00' );

        $fixture_103 = $this->createMock( Fixture::class );
        $fixture_103->method( 'get_date' )->willReturn( '' );
        $fixture_103->expects( $this->once() )
            ->method( 'reset_finals_data' )
            ->with( '2026-06-25 00:00' );

        $this->fixture_repository->expects( $this->exactly( 3 ) )
            ->method( 'find_by_id' )
            ->willReturnMap(
                array(
                    array( 101, $fixture_101 ),
                    array( 102, $fixture_102 ),
                    array( 103, $fixture_103 ),
                )
            );

        $this->fixture_repository->expects( $this->exactly( 3 ) )
            ->method( 'save' )
            ->willReturn( 1 );

        $competition->expects( $this->once() )
            ->method( 'set_seasons' )
            ->with(
                $this->callback(
                    function ( array $seasons ) use ( $season ): bool {
                        return isset( $seasons[ $season ]['orderofplay'] ) && empty( $seasons[ $season ]['orderofplay'] );
                    }
                )
            );

        $this->competition_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $competition )
            ->willReturn( 1 );

        $result = $this->service->reset_plan( $competition_id, $season, $matches );
        $this->assertSame( 1, $result );
    }

    public function test_reset_plan_clears_orderofplay_even_if_matches_empty_when_orderofplay_set(): void {
        $competition_id = 7;
        $season         = 2026;
        $matches        = array();

        $season_data = array(
            'date_start'  => '2026-06-01',
            'date_end'    => '2026-06-25',
            'orderofplay' => array( array( 'court' => 'Court 1' ) ),
        );

        $competition = $this->createMock( Competition::class );
        $competition->expects( $this->atLeastOnce() )->method( 'get_season_by_name' )->with( '2026' )->willReturn( $season_data );
        $competition->method( 'get_seasons' )->willReturn(
            array(
                2026 => $season_data,
            )
        );

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( $competition_id )
            ->willReturn( $competition );

        $this->fixture_repository->expects( $this->never() )
            ->method( 'find_by_id' );

        $competition->expects( $this->once() )
            ->method( 'set_seasons' )
            ->with(
                $this->callback(
                    function ( array $seasons ) use ( $season ): bool {
                        return isset( $seasons[ $season ]['orderofplay'] ) && empty( $seasons[ $season ]['orderofplay'] );
                    }
                )
            );

        $this->competition_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $competition )
            ->willReturn( 1 );

        $result = $this->service->reset_plan( $competition_id, $season, $matches );
        $this->assertSame( 1, $result );
    }

    public function test_reset_plan_does_not_save_when_no_matches_and_empty_orderofplay(): void {
        $competition_id = 7;
        $season         = 2026;
        $matches        = array();

        $season_data = array(
            'date_start'  => '2026-06-01',
            'date_end'    => '2026-06-25',
            'orderofplay' => array(),
        );

        $competition = $this->createMock( Competition::class );
        $competition->expects( $this->atLeastOnce() )->method( 'get_season_by_name' )->with( '2026' )->willReturn( $season_data );
        $competition->method( 'get_seasons' )->willReturn(
            array(
                2026 => $season_data,
            )
        );

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( $competition_id )
            ->willReturn( $competition );

        $this->competition_repository->expects( $this->never() )
            ->method( 'save' );

        $result = $this->service->reset_plan( $competition_id, $season, $matches );
        $this->assertSame( 0, $result );
    }

    public function test_reset_plan_throws_when_competition_not_found(): void {
        $this->competition_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 999 )
            ->willReturn( null );

        $this->expectException( Competition_Not_Found_Exception::class );
        $this->service->reset_plan( 999, 2026, array() );
    }

    public function test_reset_plan_throws_when_season_not_found(): void {
        $competition = $this->createMock( Competition::class );
        $competition->method( 'get_seasons' )->willReturn( array( 2025 => array() ) );

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 7 )
            ->willReturn( $competition );

        $this->expectException( Season_Not_Found_Exception::class );
        $this->service->reset_plan( 7, 2026, array() );
    }
}
