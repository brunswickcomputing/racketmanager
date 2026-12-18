<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Competition;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Services\Competition\League_Schedule_Service;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;

#[AllowMockObjectsWithoutExpectations]
class League_Fixture_Creation_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private $fixture_repository;
    private $rubber_repository;
    private Fixture_Service $fixture_service;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $this->fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $this->rubber_repository  = $this->createMock( Rubber_Repository_Interface::class );

        $this->fixture_service = new Fixture_Service(
            fixture_repository: $this->fixture_repository,
            rubber_repository: $this->rubber_repository,
            event_dispatcher: $this->createStub( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class ),
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_league_create_match_schedule_invokes_fixture_service(): void {
        $league = new League();
        $league->set_id( 50 );
        $schedule_service = new League_Schedule_Service( $this->fixture_service );

        $rounds = [
            [
                'startDate' => '2026-05-01',
                'fixtures'  => [
                    [ 'home' => 1, 'away' => 2 ],
                ],
            ],
        ];

        $team1 = (object) [ 'id' => 10, 'match_day' => 'Monday', 'match_time' => '19:00', 'club' => (object) [ 'shortcode' => 'CLUB1' ] ];
        $team2 = (object) [ 'id' => 20, 'match_day' => 'Tuesday', 'match_time' => '19:00', 'club' => (object) [ 'shortcode' => 'CLUB2' ] ];
        $teams = [ $team1, $team2 ];
        $match_dates = [ '2026-05-01' ];

        $this->fixture_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $this->isInstanceOf( Fixture::class ) );

        $schedule_service->create_match_schedule( $league, $rounds, $teams, $match_dates, '2026', false );
    }

    public function test_championship_legs_created_when_home_away_enabled_and_not_final(): void {
        $competition = $this->createMock( \Racketmanager\Domain\Competition\Competition::class );
        $competition->method( 'get_season_by_name' )
            ->willReturn( [ 'home_away_diff' => 2 ] );

        $event = new Event();
        $event->set_current_season( [ 'home_away' => 1 ] );
        $event->set_competition( $competition );

        $league = new League();
        $league->set_id( 50 );
        $league->set_is_championship( true );
        $league->set_event( $event );

        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'        => 100,
                'league_id' => 50,
                'home_team' => '1',
                'away_team' => '2',
                'season'    => '2026',
                'date'      => '2026-06-01 10:00:00',
                'final'     => 'semi',
            ]
        );

        // Should save leg 1, then leg 2 fixture, then update leg 1 linked match
        $this->fixture_repository->expects( $this->atLeast( 2 ) )
            ->method( 'save' );

        $this->fixture_service->create_fixture( $fixture, $league );

        $this->assertEquals( 1, $fixture->get_leg() );
    }

    public function test_championship_legs_not_created_when_final_round(): void {
        $competition = $this->createMock( \Racketmanager\Domain\Competition\Competition::class );
        $event = new Event();
        $event->set_current_season( [ 'home_away' => 1 ] );
        $event->set_competition( $competition );

        $league = new League();
        $league->set_id( 50 );
        $league->set_is_championship( true );
        $league->set_event( $event );

        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'          => 100,
                'league_id'   => 50,
                'home_team'   => '1',
                'away_team'   => '2',
                'season'      => '2026',
                'date'        => '2026-06-01 10:00:00',
                'final_round' => 'final',
            ]
        );

        // Should only save once, no second leg
        $this->fixture_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $this->isInstanceOf( Fixture::class ) );

        $this->fixture_service->create_fixture( $fixture, $league );

        $this->assertNull( $fixture->get_leg() );
    }
}
