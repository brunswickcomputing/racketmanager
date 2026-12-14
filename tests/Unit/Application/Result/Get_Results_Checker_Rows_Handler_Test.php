<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Result;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\Result\Queries\Get_Results_Checker_Rows_Handler;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\DTO\Result\Results_Checker_Data;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Result\Results_Checker;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;

#[AllowMockObjectsWithoutExpectations]
final class Get_Results_Checker_Rows_Handler_Test extends TestCase {
    private Fixture_Repository_Interface $fixtures;
    private Player_Repository_Interface $players;
    private Team_Repository_Interface $teams;
    private League_Repository_Interface $leagues;
    private Fixture_Detail_Service_Interface $details;

    protected function setUp(): void {
        parent::setUp();
        $this->fixtures = $this->createStub( Fixture_Repository_Interface::class );
        $this->players  = $this->createStub( Player_Repository_Interface::class );
        $this->teams    = $this->createStub( Team_Repository_Interface::class );
        $this->leagues  = $this->createMock( League_Repository_Interface::class );
        $this->details  = $this->createStub( Fixture_Detail_Service_Interface::class );
    }

    private function handler(): Get_Results_Checker_Rows_Handler {
        return new Get_Results_Checker_Rows_Handler( $this->fixtures, $this->players, $this->teams, $this->leagues, $this->details );
    }

    private function checker( int $id, ?int $player_id = 5 ): Results_Checker {
        return new Results_Checker( new Results_Checker_Data( id: $id, league_id: 1, match_id: 9, team_id: 3, player_id: $player_id ) );
    }

    private function fixture(): Fixture {
        $fixture = new Fixture();
        $fixture->set_date( '2026-04-01' );
        $fixture->set_league_id( 1 );
        $fixture->set_home_team( '10' );
        $fixture->set_away_team( '20' );
        $fixture->set_season( '2026' );

        return $fixture;
    }

    public function test_missing_records_give_empty_row_and_no_lookups(): void {
        $players = $this->createMock( Player_Repository_Interface::class );
        $players->expects( $this->never() )->method( 'find' );
        $this->players = $players;
        $this->leagues->expects( $this->never() )->method( 'find_by_id' );

        $rows = $this->handler()->handle( array( 7 => $this->checker( 1, null ), 9 => $this->checker( 2, 0 ) ) );

        $this->assertSame( array( 0, 1 ), array_keys( $rows ) );
        $this->assertNull( $rows[0]->match_date );
        $this->assertSame( '', $rows[0]->match_link );
        $this->assertSame( '', $rows[0]->match_title );
        $this->assertNull( $rows[0]->player );
        $this->assertNull( $rows[0]->team );
    }

    public function test_fixture_without_league_id_has_empty_title(): void {
        $fixture = new Fixture();
        $this->fixtures = $this->createStub( Fixture_Repository_Interface::class );
        $this->fixtures->method( 'find_by_id' )->willReturn( $fixture );
        $this->leagues->expects( $this->never() )->method( 'find_by_id' );

        $rows = $this->handler()->handle( array( $this->checker( 1 ) ) );

        $this->assertSame( '', $rows[0]->match_title );
        $this->assertSame( 'result/', $rows[0]->match_link );
    }

    public function test_row_carries_link_date_and_title_from_details_service(): void {
        $fixture = $this->fixture();
        $this->fixtures->method( 'find_by_id' )->willReturn( $fixture );
        $league = $this->createStub( League::class );
        $this->leagues->method( 'find_by_id' )->willReturn( $league );
        $details = new Fixture_Details_DTO(
            $fixture,
            $league,
            $this->createStub( \Racketmanager\Domain\Competition\Event::class ),
            $this->createStub( \Racketmanager\Domain\Competition\Competition::class ),
            null,
            null,
            null,
            null,
            null,
            '/match/x/'
        );
        $this->details->method( 'get_fixture_with_details' )->willReturn( $details );
        $this->details->method( 'get_team_name_or_placeholder' )->willReturnOnConsecutiveCalls( 'Team 10', 'Team 20' );

        $rows = $this->handler()->handle( array( $this->checker( 1 ) ) );

        $this->assertSame( '2026-04-01', $rows[0]->match_date );
        $this->assertSame( '/match/x/result/', $rows[0]->match_link );
        $this->assertSame( 'Team 10 vs Team 20', $rows[0]->match_title );
    }
}
