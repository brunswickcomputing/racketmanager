<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Standings;

use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Settings;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Standings\Standings_Service;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

final class Standings_Service_Test extends TestCase {
    use Manages_Wordpress_Globals;
    use \Racketmanager\Tests\Helpers\Creates_League_Query_Service;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function event( string $ranking ): Event {
        $competition = Competition_Test_Factory::create(
            id: 1,
            settings: [ 'team_ranking' => $ranking ],
        );
        $competition->set_standings( [] );
        $competition->set_is_player_entry( false );
        return Event::from_object( (object) [ 'name' => 'League', 'type' => 'singles', 'competition_id' => 1, 'seasons' => [] ], $competition );
    }

    public static function display_modes(): array {
        return [ 'all' => [ 'all', 'team_id' ], 'home' => [ 'home', 'home_team' ], 'away' => [ 'away', 'away_team' ] ];
    }

    #[DataProvider( 'display_modes' )]
    public function test_read_standings_filters_and_ranks_without_entity_standings_methods( string $mode, string $team_filter ): void {
        $league = League_Test_Factory::from_object( (object) [ 'title' => 'Division 1' ] );
        $league->set_id( 12 );
        $league->set_seasons( [ '2026' => [ 'name' => '2026' ] ] );
        $league->set_current_season( [ 'name' => '2026' ] );
        $league->set_match_query_arg( 'season', '2026' );
        $league->set_standings( [ 'status' => 1 ] );
        $league->set_point_rule( 'three' );
        $fixture = Fixture_Factory::from_array(
            [
                'id' => 70,
                'home_team' => '10',
                'away_team' => '20',
                'winner_id' => 10,
                'loser_id' => 20,
                'home_points' => '3',
                'away_points' => '1',
            ]
        );
        $league_repository = $this->createMock( League_Repository_Interface::class );
        $league_repository->expects( $this->once() )->method( 'query_matches' )->with(
            12,
            $this->callback(
                static fn( array $args ): bool =>
                10 === ( $args[ $team_filter ] ?? null )
                && 3 === $args['match_day']
                && true === $args['confirmed']
                && [ 'status_code' => 'Cancelled', 'compare' => 'not' ] === $args['status']
            ),
            false
        )->willReturn( [ (object) [ 'id' => 70 ] ] );
        $fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repository->expects( $this->once() )->method( 'find_by_id' )->with( 70 )->willReturn( $fixture );
        $team = League_Team::from_array(
            [
                'id'     => 10,
                'season' => '2026',
                'custom' => [],
            ]
        );
        $ranking = $this->createMock( League_Service::class );
        $ranking->expects( $this->once() )->method( 'rank_teams_by_points' )->with( [ $team ] )->willReturn( [ $team ] );
        $ranking->expects( $this->once() )->method( 'get_ranking' )->with( $league, [ $team ] )->willReturn( [ $team ] );

        $rows = ( new Standings_Service(
            league_repository: $this->createStub( League_Repository_Interface::class ),
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            league_service: $ranking,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $this->createStub( Rubber_Repository_Interface::class ),
            league_query_service: $this->league_query_service( $league_repository, null, $fixture_repository )
        ) )->get_standings( $league, [ $team ], 3, $mode );

        $this->assertSame( [ $team ], $rows );
        $this->assertSame( 1, $team->done_matches );
        $this->assertEquals( 3, $team->points_plus );
        $this->assertEquals( 1, $team->points_minus );
        $this->assertSame( 0, $league->standings['status'] );
        $this->assertSame( '0', $team->sets_shared );
        $this->assertSame( '0', $team->no_player );
        $this->assertSame( '0', $team->no_team );
    }

    public function test_manual_standings_persist_through_injected_repository(): void {
        $league = League::from_object( (object) [ 'title' => 'Division 1' ], $this->event( 'manual' ) );
        $league->set_id( 12 );
        $league->set_current_season( [ 'name' => '2026' ] );
        $repository = $this->createMock( League_Repository_Interface::class );
        $repository->expects( $this->once() )->method( 'update_standings_manually' )->with(
            12,
            '2026',
            41,
            [ 'points_plus' => 12, 'points_minus' => 3, 'add_points' => 0 ],
            [ 'num_done_matches' => 5, 'num_won_matches' => 4, 'num_draw_matches' => 0, 'num_lost_matches' => 1 ]
        );
        $ranking = $this->createMock( League_Service::class );
        $ranking->expects( $this->never() )->method( 'update_ranking' );

        ( new Standings_Service(
            league_repository: $repository,
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            league_service: $ranking,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $this->createStub( Rubber_Repository_Interface::class ),
            league_query_service: $this->league_query_service( $repository )
        ) )->save_standings_manually(
            $league,
            [ 41 => 10 ],
            [ 'points_plus' => [ 41 => 12 ], 'points_minus' => [ 41 => 3 ] ],
            [ 'num_done_matches' => [ 41 => 5 ], 'num_won_matches' => [ 41 => 4 ], 'num_lost_matches' => [ 41 => 1 ] ],
            []
        );
    }

    public function test_set_teams_rank_uses_current_season_and_ranks_each_group(): void {
        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'event', $this->event( 'auto' ) );
        League_Test_Factory::set_property( $league, 'current_season', [ 'name' => '2026' ] );
        League_Test_Factory::set_property( $league, 'groups', 'A;B' );
        League_Test_Factory::set_property( $league, 'id', 12 );
        $team = new League_Team();
        $groups = [];
        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( $this->exactly( 2 ) )->method( 'get_league_teams' )->willReturnCallback(
            function ( object $query_league, array $args ) use ( &$groups, $team, $league ): array {
                $this->assertSame( $league, $query_league );
                $this->assertSame( '2026', $args['season'] );
                $groups[] = $args['group'];
                return [ $team ];
            }
        );
        $ranking = $this->createMock( League_Service::class );
        $ranking->expects( $this->exactly( 2 ) )->method( 'rank_teams_by_points' )->with( [ $team ] )->willReturn( [ $team ] );
        $ranking->expects( $this->exactly( 2 ) )->method( 'get_ranking' )->with( $league, [ $team ] )->willReturn( [ $team ] );
        $ranking->expects( $this->exactly( 2 ) )->method( 'update_ranking' )->with( [ $team ] );

        ( new Standings_Service(
            league_repository: $this->createStub( League_Repository_Interface::class ),
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            league_service: $ranking,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $this->createStub( Rubber_Repository_Interface::class ),
            league_query_service: $league_query_service
        ) )->set_teams_rank( $league );

        $this->assertSame( [ 'A', 'B' ], $groups );
    }

    public function test_update_standings_saves_calculated_stats_and_refreshes_ranking(): void {
        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'id', 12 );
        League_Test_Factory::set_property( $league, 'event', $this->event( 'auto' ) );
        League_Test_Factory::set_property( $league, 'point_rule', 'three' );
        $league->method( 'get_season' )->willReturn( '2026' );
        $league->method( 'get_point_rule' )->willReturn( [] );
        $count_queries = [];
        $team = League_Team::from_array(
            [
                'id'        => 10,
                'league_id' => 12,
                'season'    => '2026',
                'custom'    => [],
            ]
        );
        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->expects( $this->exactly( 2 ) )->method( 'get_league_teams' )->willReturnCallback(
            function ( object $query_league, array $args ) use ( $team, $league ): array {
                $this->assertSame( $league, $query_league );
                $this->assertSame( '2026', $args['season'] );
                return [ $team ];
            }
        );
        $league_query_service->method( 'get_matches' )->willReturnCallback(
            static function ( object $query_league, array $args ) use ( &$count_queries ): array|int {
                if ( $args['count'] ?? false ) {
                    $count_queries[] = $args;
                    return 0;
                }
                return [];
            }
        );
        $repository = $this->createMock( League_Repository_Interface::class );
        $repository->expects( $this->once() )->method( 'update_team_standings' )->with(
            12,
            '2026',
            10,
            $this->callback(
                static fn( array $data ): bool =>
                0 === $data['points_plus'] && 0 === $data['points_minus'] && 0 === $data['custom']['sets_won']
            )
        );
        $ranking = $this->createMock( League_Service::class );
        $ranking->expects( $this->once() )->method( 'rank_teams_by_points' )->with( [ $team ] )->willReturn( [ $team ] );
        $ranking->expects( $this->once() )->method( 'get_ranking' )->with( $league, [ $team ] )->willReturn( [ $team ] );
        $ranking->expects( $this->once() )->method( 'update_ranking' )->with( [ $team ] );

        ( new Standings_Service(
            league_repository: $repository,
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            league_service: $ranking,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $this->createStub( Rubber_Repository_Interface::class ),
            league_query_service: $league_query_service
        ) )->update_standings( $league, '2026' );
        $this->assertCount( 4, $count_queries );
        $this->assertSame( 10, $count_queries[0]['team_id'] );
        $this->assertSame( 10, $count_queries[1]['winner_id'] );
        $this->assertSame( -1, $count_queries[2]['winner_id'] );
        $this->assertSame( 10, $count_queries[3]['loser_id'] );
    }

    public function test_save_standings_invalidates_league_team_entity_cache_so_ranking_uses_fresh_stats(): void {
        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'id', 2 );
        League_Test_Factory::set_property( $league, 'point_rule', 'tennis' );
        $league->method( 'get_season' )->willReturn( '2026' );
        $league->method( 'get_point_rule' )->willReturn( [] );
        $team = League_Team::from_array( [ 'id' => 18, 'league_id' => 2, 'season' => '2026', 'custom' => [] ] );
        $team->set_table_id( 7673 );
        $league_query_service = $this->createStub( League_Query_Service::class );
        $league_query_service->method( 'get_matches' )->willReturnCallback(
            static fn( object $l, array $args ): array|int => ( $args['count'] ?? false ) ? 0 : []
        );
        $GLOBALS['wp_stubs_cache_deleted'] = [];

        ( new Standings_Service(
            league_repository: $this->createStub( League_Repository_Interface::class ),
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            league_service: null,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $this->createStub( Rubber_Repository_Interface::class ),
            league_query_service: $league_query_service
        ) )->save_standings( $league, $team );

        $this->assertContains( [ 7673, 'league-teams' ], $GLOBALS['wp_stubs_cache_deleted'] );
    }

    public function test_update_standings_ranking_persists_fresh_stats_not_stale_cached_entity(): void {
        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'id', 2 );
        League_Test_Factory::set_property( $league, 'point_rule', 'tennis' );
        League_Test_Factory::set_property( $league, 'event', $this->event( 'auto' ) );
        $league->method( 'get_season' )->willReturn( '2026' );
        $league->method( 'get_point_rule' )->willReturn( [] );

        $store      = [ 'done_matches' => 2, 'won_matches' => 2, 'custom' => [ 'sets_won' => 7 ] ];
        $make_team  = static function () use ( &$store ): League_Team {
            $team = League_Team::from_array( [ 'id' => 18, 'league_id' => 2, 'season' => '2026', 'custom' => $store['custom'] ] );
            $team->set_table_id( 7673 );
            $team->set_match_counts( (int) $store['done_matches'], (int) $store['won_matches'], 0, 0 );
            return $team;
        };
        wp_cache_set( 7673, $make_team(), 'league-teams' );

        $league_query_service = $this->createStub( League_Query_Service::class );
        $league_query_service->method( 'get_matches' )->willReturnCallback(
            static fn( object $l, array $args ): array|int => ( $args['count'] ?? false ) ? 3 : []
        );
        $league_query_service->method( 'get_league_teams' )->willReturnCallback(
            static function () use ( $make_team ): array {
                $cached = wp_cache_get( 7673, 'league-teams' );
                if ( false === $cached ) {
                    $cached = $make_team();
                    wp_cache_set( 7673, $cached, 'league-teams' );
                }
                return [ $cached ];
            }
        );
        $league_repository = $this->createStub( League_Repository_Interface::class );
        $league_repository->method( 'update_team_standings' )->willReturnCallback(
            static function ( int $league_id, string $season, int $team_id, array $data ) use ( &$store ): bool {
                $store = array_merge( $store, array_intersect_key( $data, $store ) );
                return true;
            }
        );
        $saved                  = [];
        $league_team_repository = $this->createStub( League_Team_Repository_Interface::class );
        $league_team_repository->method( 'save' )->willReturnCallback(
            static function ( League_Team $team ) use ( &$saved ) {
                $saved[] = clone $team;
                return true;
            }
        );
        $league_service = new League_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            $league_repository,
            $this->createStub( \Racketmanager\Domain\Competition\Ports\Event_Repository_Interface::class ),
            $league_team_repository,
            $this->createStub( \Racketmanager\Domain\Team\Ports\Team_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-12-21 10:00:00' )
        );

        ( new Standings_Service(
            league_repository: $league_repository,
            league_team_repository: $league_team_repository,
            league_service: $league_service,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $this->createStub( Rubber_Repository_Interface::class ),
            league_query_service: $league_query_service
        ) )->update_standings( $league, '2026' );

        $this->assertCount( 1, $saved );
        $this->assertSame( 3, (int) $saved[0]->done_matches );
        $this->assertSame( $store['custom'], $saved[0]->custom );
        $this->assertSame( 0, $saved[0]->custom['sets_won'] );
        $this->assertSame( 1, (int) $saved[0]->get_rank() );
    }

    public function test_standings_data_reuses_loaded_rubbers_without_repository_query(): void {
        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'num_rubbers', 2 );
        League_Test_Factory::set_property( $league, 'num_sets', 3 );
        League_Test_Factory::set_property( $league, 'num_sets_to_win', 2 );
        $league->method( 'get_season' )->willReturn( '2026' );
        $fixture = Fixture_Factory::from_array(
            [ 'id' => 165395, 'home_team' => '12', 'away_team' => '18', 'winner_id' => 18, 'loser_id' => 12, 'home_points' => '1', 'away_points' => '5' ]
        );
        $rubber = (object) [
            'sets'      => [ 1 => [ 'player1' => '1', 'player2' => '6' ], 2 => [ 'player1' => '0', 'player2' => '6' ] ],
            'winner_id' => 18,
            'loser_id'  => 12,
        ];
        $fixture->set_rubbers( [ $rubber, clone $rubber ] );
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( $this->never() )->method( 'find_by_fixture_id' );

        $data = ( new Standings_Service(
            league_repository: $this->createStub( League_Repository_Interface::class ),
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            league_service: null,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $rubbers
        ) )->get_standings_data( $league, 18, [], [ $fixture ] );

        $this->assertSame( 4, $data['sets_won'] );
        $this->assertSame( 24, $data['games_won'] );
    }

    public function test_standings_data_does_not_query_rubbers_when_league_has_none(): void {
        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'num_rubbers', 0 );
        $league->method( 'get_season' )->willReturn( '2026' );
        $fixture = Fixture_Factory::from_array(
            [ 'id' => 165395, 'home_team' => '12', 'away_team' => '18', 'winner_id' => 18, 'loser_id' => 12, 'home_points' => '1', 'away_points' => '5' ]
        );
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( $this->never() )->method( 'find_by_fixture_id' );

        ( new Standings_Service(
            league_repository: $this->createStub( League_Repository_Interface::class ),
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            league_service: null,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $rubbers
        ) )->get_standings_data( $league, 18, [], [ $fixture ] );
    }

    public function test_standings_data_hydrates_unloaded_rubbers_for_tie_break_stats(): void {
        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'num_rubbers', 2 );
        League_Test_Factory::set_property( $league, 'num_sets', 3 );
        League_Test_Factory::set_property( $league, 'num_sets_to_win', 2 );
        $league->method( 'get_season' )->willReturn( '2026' );
        $fixture = Fixture_Factory::from_array(
            [ 'id' => 165395, 'home_team' => '12', 'away_team' => '18', 'winner_id' => 18, 'loser_id' => 12, 'home_points' => '1', 'away_points' => '5' ]
        );
        $rubber = (object) [
            'sets'      => [ 1 => [ 'player1' => '1', 'player2' => '6' ], 2 => [ 'player1' => '0', 'player2' => '6' ] ],
            'winner_id' => 18,
            'loser_id'  => 12,
        ];
        $rubbers = $this->createMock( Rubber_Repository_Interface::class );
        $rubbers->expects( $this->once() )->method( 'find_by_fixture_id' )->with( 165395 )->willReturn( [ $rubber, clone $rubber ] );

        $data = ( new Standings_Service(
            league_repository: $this->createStub( League_Repository_Interface::class ),
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            league_service: null,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $rubbers
        ) )->get_standings_data( $league, 18, [], [ $fixture ] );

        $this->assertSame( 4, $data['sets_won'] );
        $this->assertSame( 0, $data['sets_allowed'] );
        $this->assertSame( 24, $data['games_won'] );
        $this->assertSame( 2, $data['games_allowed'] );
    }

    public function test_save_standings_does_not_overwrite_manual_points(): void {
        $league = League_Test_Factory::from_object( (object) [ 'title' => 'Division 1' ] );
        $league->set_point_rule( 'manual' );
        $repository = $this->createMock( League_Repository_Interface::class );
        $repository->expects( $this->never() )->method( 'update_team_standings' );

        ( new Standings_Service(
            league_repository: $repository,
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            league_service: null,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $this->createStub( Rubber_Repository_Interface::class )
        ) )->save_standings( $league, new League_Team() );
    }

    public function test_tie_requires_all_ranking_criteria_to_match(): void {
        $service = new Standings_Service(
            league_repository: $this->createStub( League_Repository_Interface::class ),
            league_team_repository: $this->createStub( League_Team_Repository_Interface::class ),
            league_service: null,
            fixture_repository: $this->createStub( Fixture_Repository_Interface::class ),
            rubber_repository: $this->createStub( Rubber_Repository_Interface::class )
        );
        $team = (object) [ 'points' => [ 'plus' => 10 ], 'sets_won' => 5, 'sets_allowed' => 2, 'games_won' => 30, 'games_allowed' => 20 ];
        $this->assertTrue( $service->is_tie( $team, clone $team ) );
        foreach ( [ 'points' => [ 'plus' => 9 ], 'sets_won' => 4, 'sets_allowed' => 3, 'games_won' => 29, 'games_allowed' => 21 ] as $field => $value ) {
            $other = clone $team;
            $other->$field = $value;
            $this->assertFalse( $service->is_tie( $team, $other ), $field );
        }
    }
}
