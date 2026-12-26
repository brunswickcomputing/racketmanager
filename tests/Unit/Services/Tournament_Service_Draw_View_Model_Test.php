<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter;
use Racketmanager\Admin\Presenters\Admin_Date_Presenter;
use Racketmanager\Admin\View_Models\Admin_Championship_Final_Fixture_View_Model;
use Racketmanager\Application\Admin\DTO\Tournament_Draw_Page_View_Model;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Player_Stats_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Tournament_Service;

require_once dirname( __DIR__, 2 ) . '/wp-stubs.php';

final class Tournament_Service_Draw_View_Model_Test extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_stubs_options'] = array(
            'date_format'   => 'j M Y',
            'time_format'   => 'H:i',
            'racketmanager' => array(),
        );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_options'], $GLOBALS['wp_stubs_leagues'] );
        parent::tearDown();
    }

    public function test_get_draw_data_presents_championship_finals_with_enum_competition_data(): void {

        $tournament_repo     = $this->createMock( Tournament_Repository_Interface::class );
        $league_service      = $this->createMock( League_Service::class );
        $competition_service = $this->createMock( Competition_Service::class );
        $fixture_service     = $this->createMock( Fixture_Service::class );
        $league_repository   = $this->createMock( League_Repository_Interface::class );

        $service = new Tournament_Service(
            view_renderer: $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            tournament_repository: $tournament_repo,
            charge_repository: $this->createStub( Charge_Repository_Interface::class ),
            event_repository: $this->createStub( Event_Repository_Interface::class ),
            fixture_service: $fixture_service,
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            tournament_entry_repository: $this->createStub( Tournament_Entry_Repository_Interface::class ),
            competition_service: $competition_service,
            player_service: $this->createStub( Player_Service::class ),
            player_stats_service: $this->createStub( Player_Stats_Service::class ),
            club_service: $this->createStub( Club_Service::class ),
            finance_service: $this->createStub( Finance_Service::class ),
            league_service: $league_service,
            mailer: $this->createStub( Mailer_Interface::class ),
            option_service: $this->createStub( Option_Service::class ),
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            league_repository: $league_repository,
        );

        $tournament = new Tournament();
        $tournament->set_id( 99 );

        $championship = $this->createStub( Championship::class );
        $championship->method( 'get_finals' )->willReturn(
            array(
                array( 'key' => 'semi', 'name' => 'Semi Final' ),
                array( 'key' => 'final', 'name' => 'Championship Final' ),
            )
        );
        $league_entity = League_Test_Factory::from_object( (object) array( 'id' => 55, 'title' => 'Draw', 'event_id' => 12 ) );
        $league_entity->set_season_name( '2026' );
        $league_entity->set_finals_list( array() );
        $league_entity->set_championship( $championship );
        $league_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 55 )
            ->willReturn( $league_entity );

        $competition = Competition_Test_Factory::create(
            id: 1,
            type: Competition_Type::TOURNAMENT,
        );

        $fixture_league = $this->createStub( League::class );
        League_Test_Factory::set_property( $fixture_league, 'id', 55 );

        $raw_fixture = new Fixture();
        $raw_fixture->set_id( 101 );
        $raw_fixture->set_league_id( 55 );
        $raw_fixture->set_final( 'final' );
        $raw_fixture->set_season( '2026' );
        $raw_fixture->set_date( '2026-07-25 15:30:00' );
        $raw_fixture->set_location( 'Court 1' );

        $home_team = $this->createStub( Team::class );
        $home_team->method( 'get_name' )->willReturn( 'Carlos Alcaraz' );
        $away_team = $this->createStub( Team::class );
        $away_team->method( 'get_name' )->willReturn( 'Jannik Sinner' );

        $fixture_details = new Fixture_Details_DTO(
            $raw_fixture,
            $fixture_league,
            $this->createStub( Event::class ),
            $competition,
            new Team_Details_DTO( $home_team ),
            new Team_Details_DTO( $away_team ),
        );

        $event = new Event();
        $event->set_id( 12 );

        $tournament_repo->expects( $this->once() )
            ->method( 'find_event_for_tournament' )
            ->with( 99, 12 )
            ->willReturn( $event );
        $tournament_repo->expects( $this->once() )
            ->method( 'find_matches_by_event_for_tournament' )
            ->with( 99, 12 )
            ->willReturn( array( $raw_fixture ) );

        $competition_service->expects( $this->once() )
            ->method( 'get_leagues_for_event' )
            ->with( 12 )
            ->willReturn( array( (object) array( 'id' => 55 ) ) );

        $fixture_service->expects( $this->atLeastOnce() )
            ->method( 'get_tournament_fixture_with_details' )
            ->with( $raw_fixture )
            ->willReturn( $fixture_details );

        $league_service->expects( $this->once() )
            ->method( 'get_league_standings' )
            ->with( 55, '2026' )
            ->willReturn( array() );

        $data = $service->get_draw_data( $tournament, $league_entity, array( 'tab' => 'fixtures' ), array() );

        $presenter = new Admin_Championship_Finals_Presenter( new Admin_Date_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() ), new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Url_Resolver( new \Racketmanager\Infrastructure\Wordpress\Routing\Manage_Route_Mapper(), null, false ) );
        $vm        = new Tournament_Draw_Page_View_Model(
            tournament: $data->tournament,
            league: $data->league,
            tab: $data->tab,
            season: $data->season,
            matches: $data->matches,
            teams: $data->teams,
            finals: $presenter->present_finals( $data->finals, $tournament, $league_entity, $data->season )
        );

        $this->assertInstanceOf( Tournament_Draw_Page_View_Model::class, $vm );
        $this->assertSame( 'fixtures', $vm->tab );
        $this->assertSame( '2026', $vm->season );
        $this->assertCount( 1, $vm->finals );
        $this->assertArrayHasKey( 0, $vm->finals );

        $presented_final = $vm->finals[0];
        $this->assertSame( 'final', $presented_final->key );
        $this->assertCount( 1, $presented_final->fixtures );

        $presented_fixture = $presented_final->fixtures[0];
        $this->assertInstanceOf( Admin_Championship_Final_Fixture_View_Model::class, $presented_fixture );
        $this->assertSame( '25 Jul 2026', $presented_fixture->formatted_date );
        // Fixture entities carry no hour/minutes properties, so time is N/A (same as legacy behaviour).
        $this->assertSame( 'N/A', $presented_fixture->formatted_time );
        $this->assertSame( 'Court 1', $presented_fixture->formatted_location );
        $this->assertSame( 'Carlos Alcaraz - Jannik Sinner', $presented_fixture->teams_label );
        $this->assertSame(
            admin_url( 'admin.php?page=racketmanager-tournaments&view=fixture&tournament=99&league=55&edit=101&season=2026&final=final' ),
            $presented_fixture->match_link
        );
    }
}
