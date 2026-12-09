<?php
declare( strict_types=1 );

namespace {
    if ( ! defined( 'ABSPATH' ) ) {
        define( 'ABSPATH', 1 );
    }
}

namespace Racketmanager\Services\Fixture {
    function home_url( string $path = '' ): string {
        return 'https://example.com' . $path;
    }

    function __( string $text, string $domain = 'default' ): string {
        return $text;
    }
}

namespace Racketmanager\Tests\Unit\Services\Fixture {

    use Racketmanager\Tests\Helpers\League_Test_Factory;
    use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
    use PHPUnit\Framework\MockObject\MockObject;
    use PHPUnit\Framework\TestCase;
    use Racketmanager\Domain\Competition\Competition;
    use Racketmanager\Domain\Competition\Event;
    use Racketmanager\Domain\Competition\League;
    use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
    use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
    use Racketmanager\Domain\Fixture\Fixture;
    use Racketmanager\Domain\Fixture\Fixture_Factory;
    use Racketmanager\Domain\Fixture\Rubber;
    use Racketmanager\Domain\Scoring\Set_Score;
    use Racketmanager\Domain\Team\Team;
    use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
    use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
    use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
    use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
    use Racketmanager\Services\Competition_Service;
    use Racketmanager\Services\Fixture\Fixture_Detail_Service;
    use Racketmanager\Services\Fixture\Fixture_Link_Service;
    use Racketmanager\Services\Fixture\Fixture_Permission_Service;
    use Racketmanager\Services\Team_Service;

    #[AllowMockObjectsWithoutExpectations]
    class Fixture_Detail_Service_Test extends TestCase {

        private $fixture_repository;
        private $league_repository;
        private $team_repository;
        private Rubber_Repository_Interface|MockObject $rubber_repository;
        private $competition_service;
        private $team_service;
        private $tournament_service;
        private $permission_service;
        private Fixture_Link_Service|MockObject $link_service;
        private Fixture_Detail_Service $service;

        public function test_get_fixture_with_details_populates_new_fields(): void {
            $this->configure_default_team_service();
            $fixture_id = 1;
            $fixture    = $this->createStub( Fixture::class );
            $fixture->method( 'get_league_id' )->willReturn( 10 );
            $fixture->method( 'get_home_points' )->willReturn( "5" );
            $fixture->method( 'get_away_points' )->willReturn( "3" );
            $fixture->method( 'get_season' )->willReturn( '2026' );
            $fixture->method( 'is_walkover' )->willReturn( false );
            $fixture->method( 'is_retired' )->willReturn( true );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 9 );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            $league = $this->createStub( League::class );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $league->method( 'get_name' )->willReturn( 'Premier League' );
            $league->method( 'get_competition_type' )->willReturn( 'league' );

            $competition = $this->createStub( Competition::class );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

            $this->link_service->method( 'get_fixture_link' )->willReturn( 'https://example.com/league/10/premier-league/2026/' );

            $default_team = $this->createStub( Team::class );
            $default_team->method( 'get_name' )->willReturn( 'Unknown' );
            $this->team_service->method( 'get_team_details' )->willReturn( new Team_Details_DTO( $default_team, null, null ) );
            $this->team_service->method( 'derive_team_details' )->willReturn( new Team_Details_DTO( $default_team, null, null ) );

            $dto = $this->service->get_fixture_with_details( $fixture_id );

            $this->assertInstanceOf( Fixture_Details_DTO::class, $dto );
            $this->assertEquals( '5 - 3', $dto->score_display );
            $this->assertContains( 'retired', $dto->status_flags );
            $this->assertStringContainsString( 'premier-league', $dto->link );
            $this->assertStringContainsString( '2026', $dto->link );
        }

        public function test_get_fixture_with_details_loads_unfiltered_rubbers(): void {
            $fixture = $this->configure_rubber_loading_context( 2 );
            $rubber  = new Rubber();
            $this->rubber_repository->expects( $this->once() )
                ->method( 'find_by_fixture_id' )
                ->with( 42, null )
                ->willReturn( [ $rubber ] );

            $dto = $this->service->get_fixture_with_details( 42 );

            $this->assertSame( $fixture, $dto->fixture );
            $this->assertSame( [ $rubber ], $dto->fixture->get_rubbers() );
        }

        public function test_get_fixture_with_details_loads_rubbers_filtered_by_player(): void {
            $fixture = $this->configure_rubber_loading_context( 2 );
            $rubber  = new Rubber();
            $this->rubber_repository->expects( $this->once() )
                ->method( 'find_by_fixture_id' )
                ->with( 42, 9 )
                ->willReturn( [ $rubber ] );

            $dto = $this->service->get_fixture_with_details( 42, false, 9 );

            $this->assertSame( $fixture, $dto->fixture );
            $this->assertSame( [ $rubber ], $dto->fixture->get_rubbers() );
        }

        public function test_get_fixture_with_no_rubbers_skips_rubber_repository(): void {
            $fixture = $this->configure_rubber_loading_context( 0 );
            $this->rubber_repository->expects( $this->never() )->method( 'find_by_fixture_id' );

            $dto = $this->service->get_fixture_with_details( 42 );

            $this->assertSame( $fixture, $dto->fixture );
            $this->assertSame( [], $dto->fixture->get_rubbers() );
        }

        private function configure_default_team_service(): void {
            $default_team = $this->createStub( Team::class );
            $default_team->method( 'get_name' )->willReturn( 'Unknown' );
            $default_dto = new Team_Details_DTO( $default_team, null, null );
            $this->team_service->method( 'get_team_details' )->willReturn( $default_dto );
            $this->team_service->method( 'derive_team_details' )->willReturn( $default_dto );
        }

        public function test_get_fixture_with_details_populates_withdrawn_status(): void {
            $fixture_id = 1;
            $fixture    = $this->createStub( Fixture::class );
            $fixture->method( 'get_league_id' )->willReturn( 10 );
            $fixture->method( 'get_season' )->willReturn( '2026' );
            $fixture->method( 'get_home_team' )->willReturn( '100' );
            $fixture->method( 'get_away_team' )->willReturn( '200' );

            $league = League_Test_Factory::from_object( (object) [
                'id'       => 10,
                'event_id' => 20,
                'name'     => 'Premier League',
            ] );

            $this->league_repository->method( 'get_status' )->willReturnMap( [
                [ 10, '2026', 100, 'W' ], // Home team withdrawn
                [ 10, '2026', 200, 'A' ], // Away team active
            ] );

            $event = $this->createStub( Event::class );
            $event->method( 'get_competition_id' )->willReturn( 30 );
            $competition = $this->createStub( Competition::class );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

            $home_team_obj = $this->createStub( Team::class );
            $home_team_dto = new Team_Details_DTO( $home_team_obj, null, null );
            $away_team_obj = $this->createStub( Team::class );
            $away_team_dto = new Team_Details_DTO( $away_team_obj, null, null );

            $this->team_service->method( 'get_team_details' )->willReturnMap( [
                [ 100, $home_team_dto ],
                [ 200, $away_team_dto ],
            ] );

            $dto = $this->service->get_fixture_with_details( $fixture_id );

            $this->assertTrue( $dto->home_team->is_withdrawn );
            $this->assertFalse( $dto->away_team->is_withdrawn );
        }

        public function test_generate_score_display_handles_walkover(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'is_walkover' )->willReturn( true );
            $fixture->method( 'get_home_points' )->willReturn( "10" );
            $fixture->method( 'get_away_points' )->willReturn( "0" );
            $fixture->method( 'get_season' )->willReturn( '2026' );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 10 );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            // Setup minimal context for get_fixture_with_details
            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_competition_type' )->willReturn( 'league' );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            $dto = $this->service->get_fixture_with_details( 1 );
            $this->assertEquals( 'Walkover', $dto->score_display );
        }

        public function test_generate_score_display_handles_set_scores(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'get_home_points' )->willReturn( "2" );
            $fixture->method( 'get_away_points' )->willReturn( "1" );
            $fixture->method( 'get_season' )->willReturn( '2026' );
            $fixture->method( 'get_custom' )->willReturn( [
                'sets' => [
                    new Set_Score( 6, 4 ),
                    new Set_Score( 3, 6 ),
                    new Set_Score( 6, 2 )
                ]
            ] );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 0 ); // Individual match
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_competition_type' )->willReturn( 'league' );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            $dto = $this->service->get_fixture_with_details( 1 );
            $this->assertEquals( '6-4 3-6 6-2', $dto->score_display );
        }

        public function test_generate_score_display_handles_incomplete_class_sets(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'get_home_points' )->willReturn( "2" );
            $fixture->method( 'get_away_points' )->willReturn( "1" );
            $fixture->method( 'get_home_team' )->willReturn( "10" );
            $fixture->method( 'get_away_team' )->willReturn( "20" );
            $fixture->method( 'get_season' )->willReturn( '2026' );

            $incomplete_set1 = unserialize( serialize( new Set_Score( 6, 4 ) ), [ 'allowed_classes' => false ] );
            $incomplete_set2 = unserialize( serialize( new Set_Score( 6, 7, null, 5 ) ), [ 'allowed_classes' => false ] );
            $incomplete_set3 = unserialize( serialize( new Set_Score( 10, 8 ) ), [ 'allowed_classes' => false ] );

            $fixture->method( 'get_custom' )->willReturn( [
                'sets' => [
                    $incomplete_set1,
                    $incomplete_set2,
                    $incomplete_set3,
                ],
            ] );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 0 );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_competition_type' )->willReturn( 'tournament' );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            $dto = $this->service->get_fixture_with_details( 1, true );
            $this->assertEquals( '6-4 6-7 10-8', $dto->score_display );
        }

        public function test_generate_score_display_handles_legacy_array_sets(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'get_home_points' )->willReturn( "2" );
            $fixture->method( 'get_away_points' )->willReturn( "1" );
            $fixture->method( 'get_home_team' )->willReturn( "10" );
            $fixture->method( 'get_away_team' )->willReturn( "20" );
            $fixture->method( 'get_season' )->willReturn( '2026' );

            $fixture->method( 'get_custom' )->willReturn( [
                'sets' => [
                    [ 'player1' => '6', 'player2' => '4' ],
                    [ 'player1' => '7', 'player2' => '6', 'tiebreak' => '5' ],
                ],
            ] );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 0 );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_competition_type' )->willReturn( 'tournament' );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            $dto = $this->service->get_fixture_with_details( 1, true );
            $this->assertEquals( '6-4 7-6', $dto->score_display );
        }

        public function test_generate_score_display_handles_unrelated_incomplete_class_without_warning(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'get_home_points' )->willReturn( "1" );
            $fixture->method( 'get_away_points' )->willReturn( "0" );
            $fixture->method( 'get_home_team' )->willReturn( "10" );
            $fixture->method( 'get_away_team' )->willReturn( "20" );
            $fixture->method( 'get_season' )->willReturn( '2026' );

            $unrelated_incomplete = unserialize( 'O:3:"Foo":0:{}' );
            $valid_set            = new Set_Score( 6, 2 );

            $fixture->method( 'get_custom' )->willReturn( [
                'sets' => [
                    $unrelated_incomplete,
                    $valid_set,
                ],
            ] );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 0 );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_competition_type' )->willReturn( 'tournament' );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            $dto = $this->service->get_fixture_with_details( 1, true );
            $this->assertEquals( '6-2', $dto->score_display );
        }

        public function test_generate_score_display_outputs_raw_games_excluding_tiebreaks_for_export_consistency(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'get_home_points' )->willReturn( "2" );
            $fixture->method( 'get_away_points' )->willReturn( "1" );
            $fixture->method( 'get_home_team' )->willReturn( "10" );
            $fixture->method( 'get_away_team' )->willReturn( "20" );
            $fixture->method( 'get_season' )->willReturn( '2026' );

            $fixture->method( 'get_custom' )->willReturn( [
                'sets' => [
                    new Set_Score( 7, 6, 7, 5 ),
                    new Set_Score( 3, 6 ),
                    new Set_Score( 7, 6, null, 8 ),
                ],
            ] );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 0 );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_competition_type' )->willReturn( 'tournament' );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            $dto = $this->service->get_fixture_with_details( 1, true );
            $this->assertEquals( '7-6 3-6 7-6', $dto->score_display );
        }

        public function test_generate_score_display_handles_stdclass_sets(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'get_home_points' )->willReturn( "1" );
            $fixture->method( 'get_away_points' )->willReturn( "0" );
            $fixture->method( 'get_home_team' )->willReturn( "10" );
            $fixture->method( 'get_away_team' )->willReturn( "20" );
            $fixture->method( 'get_season' )->willReturn( '2026' );

            $set1          = new \stdClass();
            $set1->player1 = '6';
            $set1->player2 = '2';

            $fixture->method( 'get_custom' )->willReturn( [
                'sets' => [ $set1 ],
            ] );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 0 );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_competition_type' )->willReturn( 'tournament' );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            $dto = $this->service->get_fixture_with_details( 1, true );
            $this->assertEquals( '6-2', $dto->score_display );
        }

        public function test_get_fixture_with_details_end_to_end_hydrates_serialized_incomplete_class_to_score_display(): void {
            $this->configure_default_team_service();

            $score1 = new Set_Score( 6, 4 );
            $score2 = new Set_Score( 7, 5 );

            $incomplete1 = unserialize( serialize( $score1 ), [ 'allowed_classes' => false ] );
            $incomplete2 = unserialize( serialize( $score2 ), [ 'allowed_classes' => false ] );

            $row = (object) [
                'id'          => 42,
                'league_id'   => 10,
                'season'      => 2026,
                'home_points' => 2,
                'away_points' => 0,
                'home_team'   => '10',
                'away_team'   => '20',
                'custom'      => wp_json_encode( [
                    'sets' => [
                        1 => [ 'player1' => '6', 'player2' => '4' ],
                        2 => [ 'player1' => '7', 'player2' => '5' ],
                    ],
                ] ),
            ];

            $fixture = Fixture_Factory::from_object( $row );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_competition_type' )->willReturn( 'tournament' );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 0 );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            set_error_handler( static function ( int $errno, string $errstr, string $errfile, int $errline ) {
                throw new \ErrorException( $errstr, 0, $errno, $errfile, $errline );
            } );

            try {
                $dto = $this->service->get_fixture_with_details( 42, true );
            } finally {
                restore_error_handler();
            }

            $this->assertSame( '6-4 7-5', $dto->score_display );
        }

        public function test_generate_score_display_handles_legacy_home_away_arrays_and_objects(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'get_home_points' )->willReturn( '3' );
            $fixture->method( 'get_away_points' )->willReturn( '0' );
            $fixture->method( 'get_home_team' )->willReturn( '10' );
            $fixture->method( 'get_away_team' )->willReturn( '20' );
            $fixture->method( 'get_season' )->willReturn( '2026' );

            $obj_home_away = new \stdClass();
            $obj_home_away->home = '7';
            $obj_home_away->away = '5';

            $obj_player = new \stdClass();
            $obj_player->player1 = '6';
            $obj_player->player2 = '1';

            $fixture->method( 'get_custom' )->willReturn( [
                'sets' => [
                    [ 'home' => 6, 'away' => 3 ],
                    $obj_home_away,
                    $obj_player,
                ],
            ] );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 0 );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_competition_type' )->willReturn( 'tournament' );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            set_error_handler( static function ( int $errno, string $errstr, string $errfile, int $errline ) {
                throw new \ErrorException( $errstr, 0, $errno, $errfile, $errline );
            } );

            try {
                $dto = $this->service->get_fixture_with_details( 1, true );
            } finally {
                restore_error_handler();
            }

            $this->assertSame( '6-3 7-5 6-1', $dto->score_display );
        }

        public function test_generate_score_display_handles_match_tiebreak_only_sets(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'get_home_points' )->willReturn( '2' );
            $fixture->method( 'get_away_points' )->willReturn( '1' );
            $fixture->method( 'get_home_team' )->willReturn( '10' );
            $fixture->method( 'get_away_team' )->willReturn( '20' );
            $fixture->method( 'get_season' )->willReturn( '2026' );

            $fixture->method( 'get_custom' )->willReturn( [
                'sets' => [
                    new Set_Score( 6, 4 ),
                    new Set_Score( 4, 6 ),
                    new Set_Score( null, null, 10, 8 ),
                ],
            ] );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 0 );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_competition_type' )->willReturn( 'tournament' );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            $dto = $this->service->get_fixture_with_details( 1, true );
            $this->assertSame( '6-4 4-6 [10-8]', $dto->score_display );
        }

        public function test_generate_score_display_handles_empty_walkover_and_malformed_sets_with_warning_trapping(): void {
            $this->configure_default_team_service();

            set_error_handler( static function ( int $errno, string $errstr, string $errfile, int $errline ) {
                throw new \ErrorException( $errstr, 0, $errno, $errfile, $errline );
            } );

            try {
                // Case 1: Walkover fixture with empty sets
                $walkover_fixture = $this->createStub( Fixture::class );
                $walkover_fixture->method( 'is_walkover' )->willReturn( true );
                $walkover_fixture->method( 'get_home_points' )->willReturn( '1' );
                $walkover_fixture->method( 'get_away_points' )->willReturn( '0' );
                $walkover_fixture->method( 'get_home_team' )->willReturn( '10' );
                $walkover_fixture->method( 'get_away_team' )->willReturn( '20' );
                $walkover_fixture->method( 'get_league_id' )->willReturn( 10 );
                $walkover_fixture->method( 'get_season' )->willReturn( '2026' );
                $walkover_fixture->method( 'get_custom' )->willReturn( [ 'sets' => [] ] );

                $event = $this->createStub( Event::class );
                $event->method( 'get_num_rubbers' )->willReturn( 0 );
                $event->method( 'get_id' )->willReturn( 20 );
                $event->method( 'get_competition_id' )->willReturn( 30 );

                $this->fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
                $this->fixture_repository->method( 'find_by_id' )->willReturn( $walkover_fixture );

                $this->service = new Fixture_Detail_Service(
                    $this->fixture_repository,
                    $this->league_repository,
                    $this->team_repository,
                    $this->rubber_repository,
                    $this->competition_service,
                    $this->team_service,
                    $this->permission_service,
                    $this->link_service
                );

                $league = $this->createStub( League::class );
                $league->method( 'get_competition_type' )->willReturn( 'tournament' );
                $league->method( 'get_id' )->willReturn( 10 );
                $league->method( 'get_event_id' )->willReturn( 20 );
                $this->league_repository->method( 'find_by_id' )->willReturn( $league );
                $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
                $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

                $dto1 = $this->service->get_fixture_with_details( 1, true );
                $this->assertSame( 'Walkover', $dto1->score_display );

                // Case 2: Walkover fixture with sets present (walkover takes precedence)
                $walkover_with_sets = $this->createStub( Fixture::class );
                $walkover_with_sets->method( 'is_walkover' )->willReturn( true );
                $walkover_with_sets->method( 'get_home_points' )->willReturn( '1' );
                $walkover_with_sets->method( 'get_away_points' )->willReturn( '0' );
                $walkover_with_sets->method( 'get_home_team' )->willReturn( '10' );
                $walkover_with_sets->method( 'get_away_team' )->willReturn( '20' );
                $walkover_with_sets->method( 'get_league_id' )->willReturn( 10 );
                $walkover_with_sets->method( 'get_season' )->willReturn( '2026' );
                $walkover_with_sets->method( 'get_custom' )->willReturn( [
                    'sets' => [
                        new Set_Score( 6, 2 ),
                    ],
                ] );

                $this->fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
                $this->fixture_repository->method( 'find_by_id' )->willReturn( $walkover_with_sets );

                $this->service = new Fixture_Detail_Service(
                    $this->fixture_repository,
                    $this->league_repository,
                    $this->team_repository,
                    $this->rubber_repository,
                    $this->competition_service,
                    $this->team_service,
                    $this->permission_service,
                    $this->link_service
                );

                $dto2 = $this->service->get_fixture_with_details( 1, true );
                $this->assertSame( 'Walkover', $dto2->score_display );

                // Case 3: Non-walkover fixture with empty sets falls back to home_points - away_points
                $no_sets_fixture = $this->createStub( Fixture::class );
                $no_sets_fixture->method( 'is_walkover' )->willReturn( false );
                $no_sets_fixture->method( 'get_home_points' )->willReturn( '5' );
                $no_sets_fixture->method( 'get_away_points' )->willReturn( '3' );
                $no_sets_fixture->method( 'get_home_team' )->willReturn( '10' );
                $no_sets_fixture->method( 'get_away_team' )->willReturn( '20' );
                $no_sets_fixture->method( 'get_league_id' )->willReturn( 10 );
                $no_sets_fixture->method( 'get_season' )->willReturn( '2026' );
                $no_sets_fixture->method( 'get_custom' )->willReturn( [ 'sets' => [] ] );

                $this->fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
                $this->fixture_repository->method( 'find_by_id' )->willReturn( $no_sets_fixture );

                $this->service = new Fixture_Detail_Service(
                    $this->fixture_repository,
                    $this->league_repository,
                    $this->team_repository,
                    $this->rubber_repository,
                    $this->competition_service,
                    $this->team_service,
                    $this->permission_service,
                    $this->link_service
                );

                $dto3 = $this->service->get_fixture_with_details( 1, true );
                $this->assertSame( '5 - 3', $dto3->score_display );

                // Case 4: Malformed items in sets alongside one valid set
                $malformed_incomplete = unserialize( 'O:8:"BadClass":1:{s:3:"foo";a:1:{i:0;i:1;}}' );
                $malformed_fixture    = $this->createStub( Fixture::class );
                $malformed_fixture->method( 'is_walkover' )->willReturn( false );
                $malformed_fixture->method( 'get_home_points' )->willReturn( '1' );
                $malformed_fixture->method( 'get_away_points' )->willReturn( '0' );
                $malformed_fixture->method( 'get_home_team' )->willReturn( '10' );
                $malformed_fixture->method( 'get_away_team' )->willReturn( '20' );
                $malformed_fixture->method( 'get_league_id' )->willReturn( 10 );
                $malformed_fixture->method( 'get_season' )->willReturn( '2026' );
                $malformed_fixture->method( 'get_custom' )->willReturn( [
                    'sets' => [
                        null,
                        [],
                        new \stdClass(),
                        $malformed_incomplete,
                        'not-a-score',
                        [ 'player1' => [ 1, 2 ], 'player2' => new \stdClass() ],
                        [ 'player1' => '6', 'player2' => '4' ],
                    ],
                ] );

                $this->fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
                $this->fixture_repository->method( 'find_by_id' )->willReturn( $malformed_fixture );

                $this->service = new Fixture_Detail_Service(
                    $this->fixture_repository,
                    $this->league_repository,
                    $this->team_repository,
                    $this->rubber_repository,
                    $this->competition_service,
                    $this->team_service,
                    $this->permission_service,
                    $this->link_service
                );

                $dto4 = $this->service->get_fixture_with_details( 1, true );
                $this->assertSame( '6-4', $dto4->score_display );
            } finally {
                restore_error_handler();
            }
        }

        public function test_generate_score_display_handles_implicit_walkover(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'is_walkover' )->willReturn( false );
            $fixture->method( 'get_home_points' )->willReturn( null );
            $fixture->method( 'get_away_points' )->willReturn( null );
            $fixture->method( 'get_winner_id' )->willReturn( 100 );
            $fixture->method( 'get_home_team' )->willReturn( "-1" ); // BYE/Walkover indicator
            $fixture->method( 'get_season' )->willReturn( '2026' );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 9 );
            $event->method( 'get_id' )->willReturn( 20 );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            $dto = $this->service->get_fixture_with_details( 1 );
            $this->assertEquals( 'Walkover', $dto->score_display );
        }

        public function test_collect_fixture_player_ids_from_team_entity_when_details_dto_players_are_empty(): void {
            $fixture = new Fixture();
            $fixture->set_id( 1 );
            $fixture->set_home_team( '10' );
            $fixture->set_away_team( '20' );

            $home = $this->create_team_details_with_players( [ (object) [ 'ID' => 10 ], (object) [ 'id' => 11 ] ] );
            $away = $this->create_team_details_with_players( [ (object) [ 'ID' => 20 ] ] );
            $this->assertSame( [], $home->players );

            $dto = new Fixture_Details_DTO(
                $fixture,
                $this->createStub( League::class ),
                $this->createStub( Event::class ),
                $this->createStub( Competition::class ),
                $home,
                $away
            );

            $this->assertSame( [ 10, 11, 20 ], $this->service->collect_fixture_player_ids( $dto ) );
        }

        public function test_collect_fixture_player_ids_walks_placeholder_ancestors(): void {
            $final = new Fixture();
            $final->set_id( 100 );
            $final->set_home_team( '1_semi_1' );
            $final->set_away_team( '10' );

            $semi = new Fixture();
            $semi->set_id( 50 );
            $semi->set_home_team( '11' );
            $semi->set_away_team( '12' );

            $home = $this->create_team_details_with_players( [ (object) [ 'ID' => 101 ] ] );
            $semi_dto = new Fixture_Details_DTO(
                $semi,
                $this->createStub( League::class ),
                $this->createStub( Event::class ),
                $this->createStub( Competition::class ),
                $home,
                $this->create_team_details_with_players( [] )
            );
            $final_dto = new Fixture_Details_DTO(
                $final,
                $this->createStub( League::class ),
                $this->createStub( Event::class ),
                $this->createStub( Competition::class )
            );

            $service = $this->getMockBuilder( Fixture_Detail_Service::class )
                ->setConstructorArgs( [
                    $this->fixture_repository,
                    $this->league_repository,
                    $this->team_repository,
                    $this->rubber_repository,
                    $this->competition_service,
                    $this->team_service,
                    $this->permission_service,
                    $this->link_service,
                ] )
                ->onlyMethods( [ 'get_fixture_with_details', 'get_previous_fixture' ] )
                ->getMock();

            $service->method( 'get_fixture_with_details' )->willReturnCallback( function ( $id ) use ( $final_dto, $semi_dto ) {
                $id = $id instanceof Fixture ? $id->get_id() : $id;
                return match ( (int) $id ) {
                    100 => $final_dto,
                    50 => $semi_dto,
                    default => null,
                };
            } );
            $service->method( 'get_previous_fixture' )->willReturnCallback( function ( $fixture, $ref ) use ( $semi ) {
                return '1_semi_1' === $ref ? $semi : null;
            } );

            $this->assertSame( [ 101 ], $service->collect_fixture_player_ids( 100 ) );
        }

        public function test_collect_fixture_player_ids_guards_against_cycles(): void {
            $fixture = new Fixture();
            $fixture->set_id( 7 );
            $fixture->set_home_team( '1_semi_1' );
            $fixture->set_away_team( '10' );

            $dto = new Fixture_Details_DTO(
                $fixture,
                $this->createStub( League::class ),
                $this->createStub( Event::class ),
                $this->createStub( Competition::class )
            );

            $service = $this->getMockBuilder( Fixture_Detail_Service::class )
                ->setConstructorArgs( [
                    $this->fixture_repository,
                    $this->league_repository,
                    $this->team_repository,
                    $this->rubber_repository,
                    $this->competition_service,
                    $this->team_service,
                    $this->permission_service,
                    $this->link_service,
                ] )
                ->onlyMethods( [ 'get_fixture_with_details', 'get_previous_fixture' ] )
                ->getMock();

            $service->method( 'get_fixture_with_details' )->willReturn( $dto );
            $service->method( 'get_previous_fixture' )->willReturn( $fixture );

            $this->assertSame( [], $service->collect_fixture_player_ids( 7 ) );
        }

        public function test_get_previous_fixture_swallows_repository_exceptions(): void {
            $repo = $this->createMock( Fixture_Repository_Interface::class );
            $repo->method( 'find_by_league_and_final' )->willThrowException( new \RuntimeException( 'db down' ) );

            $service = new Fixture_Detail_Service(
                $repo,
                $this->league_repository,
                $this->team_repository,
                $this->rubber_repository,
                $this->competition_service,
                $this->team_service,
                $this->permission_service,
                $this->link_service
            );

            $fixture = new Fixture();
            $fixture->set_league_id( 5 );
            $fixture->set_season( '2026' );
            $this->assertNull( $service->get_previous_fixture( $fixture, '1_semi_1' ) );
        }

        public function test_get_previous_fixture_uses_home_away_leg(): void {
            $prev = new Fixture();
            $prev->set_id( 50 );

            $league = $this->createStub( League::class );
            $league->method( 'get_seasons' )->willReturn( [ '2026' => [ 'home_away' => true ] ] );

            $league_repo = $this->createMock( League_Repository_Interface::class );
            $league_repo->expects( $this->once() )->method( 'find_by_id' )->with( 5 )->willReturn( $league );

            $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
            $fixture_repo->expects( $this->once() )
                ->method( 'find_by_league_and_final' )
                ->with( 5, '2026', 'semi', 2 )
                ->willReturn( [ $prev ] );

            $service = new Fixture_Detail_Service(
                $fixture_repo,
                $league_repo,
                $this->team_repository,
                $this->rubber_repository,
                $this->competition_service,
                $this->team_service,
                $this->permission_service,
                $this->link_service
            );

            $fixture = new Fixture();
            $fixture->set_league_id( 5 );
            $fixture->set_season( '2026' );
            $this->assertSame( $prev, $service->get_previous_fixture( $fixture, '1_semi_1' ) );
        }

        public function test_generate_score_display_handles_points_based_walkover(): void {
            $this->configure_default_team_service();
            $fixture = $this->createStub( Fixture::class );
            $fixture->method( 'is_walkover' )->willReturn( false );
            $fixture->method( 'get_home_points' )->willReturn( "10" );
            $fixture->method( 'get_away_points' )->willReturn( "0" );
            $fixture->method( 'get_home_team' )->willReturn( "-1" );
            $fixture->method( 'get_season' )->willReturn( '2026' );

            $event = $this->createStub( Event::class );
            $event->method( 'get_num_rubbers' )->willReturn( 9 );
            $event->method( 'get_id' )->willReturn( 20 );

            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );
            $league = $this->createStub( League::class );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

            $dto = $this->service->get_fixture_with_details( 1 );
            $this->assertEquals( 'Walkover', $dto->score_display );
        }

        protected function setUp(): void {
            $this->fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
            $this->league_repository  = $this->createStub( League_Repository_Interface::class );
            $this->team_repository    = $this->createStub( Team_Repository_Interface::class );
            $this->rubber_repository  = $this->createMock( Rubber_Repository_Interface::class );

            $this->competition_service = $this->createStub( Competition_Service::class );
            $this->team_service        = $this->createStub( Team_Service::class );
            $this->permission_service  = $this->createStub( Fixture_Permission_Service::class );
            $this->link_service        = $this->createStub( Fixture_Link_Service::class );

            $this->service = new Fixture_Detail_Service(
                $this->fixture_repository,
                $this->league_repository,
                $this->team_repository,
                $this->rubber_repository,
                $this->competition_service,
                $this->team_service,
                $this->permission_service,
                $this->link_service
            );
        }

        private function configure_rubber_loading_context( int $num_rubbers ): Fixture {
            $fixture = new Fixture();
            $fixture->set_id( 42 );
            $fixture->set_league_id( 10 );
            $fixture->set_season( '2026' );
            $this->fixture_repository->method( 'find_by_id' )->willReturn( $fixture );

            $league = $this->createStub( League::class );
            $league->method( 'get_id' )->willReturn( 10 );
            $league->method( 'get_event_id' )->willReturn( 20 );
            $league->method( 'get_name' )->willReturn( 'Premier League' );

            $event = $this->createStub( Event::class );
            $event->method( 'get_id' )->willReturn( 20 );
            $event->method( 'get_competition_id' )->willReturn( 30 );
            $event->method( 'get_num_rubbers' )->willReturn( $num_rubbers );

            $this->league_repository->method( 'find_by_id' )->willReturn( $league );
            $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );
            $this->competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );
            $this->link_service->method( 'get_fixture_link' )->willReturn( 'https://example.com/fixture/42/' );

            return $fixture;
        }

        private function create_team_details_with_players( array $players ): Team_Details_DTO {
            $team = new Team();
            $team->set_players( $players );

            return new Team_Details_DTO( $team );
        }
    }
}
