<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Tournament\Championship;
use Racketmanager\Domain\Tournament\Championship_Settings;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Services\Championship_Manager;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Teams_Determined_Event;
use Racketmanager\Services\Result_Service;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use stdClass;

#[AllowMockObjectsWithoutExpectations]
class Championship_Manager_Test extends TestCase {

    private Fixture_Repository_Interface $fixture_repository;
    private Domain_Event_Dispatcher_Interface $notification_service;
    private Result_Service $result_service;
    private Championship_Manager $manager;

    protected function setUp(): void {
        parent::setUp();

        $this->fixture_repository   = $this->createMock( Fixture_Repository_Interface::class );
        $this->notification_service = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $this->result_service       = $this->createMock( Result_Service::class );

        $this->manager = new Championship_Manager(
            $this->result_service,
            $this->fixture_repository,
            $this->createStub( League_Service::class ),
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( League_Query_Service::class ),
            $this->notification_service,
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );
    }

    public function test_set_teams_updates_teams_saves_and_notifies(): void {
        $primary_raw = new stdClass();
        $primary_raw->id = 10;
        $primary_raw->home_team = '100';
        $primary_raw->away_team = null;
        $primary_raw->linked_match = 20;
        $primary_fixture = Fixture_Factory::from_object( $primary_raw );

        $linked_raw = new stdClass();
        $linked_raw->id = 20;
        $linked_raw->home_team = '100';
        $linked_raw->away_team = null;
        $linked_fixture = Fixture_Factory::from_object( $linked_raw );

        $this->fixture_repository->method( 'find_by_id' )
            ->willReturnMap(
                [
                    [ 10, $primary_fixture ],
                    [ 20, $linked_fixture ],
                ]
            );

        $this->fixture_repository->expects( $this->exactly( 2 ) )
            ->method( 'save' );

        $dispatched_ids = [];
        $this->notification_service->expects( $this->exactly( 2 ) )
            ->method( 'dispatch' )
            ->willReturnCallback(
                function ( $event ) use ( &$dispatched_ids ): void {
                    $this->assertInstanceOf( Fixture_Teams_Determined_Event::class, $event );
                    $dispatched_ids[] = $event->fixture_id;
                }
            );

        $this->manager->set_teams( (object) [ 'id' => 10 ], '101', '202' );

        $this->assertSame( '101', $primary_fixture->get_home_team() );
        $this->assertSame( '202', $primary_fixture->get_away_team() );
        $this->assertSame( '101', $linked_fixture->get_home_team() );
        $this->assertSame( '202', $linked_fixture->get_away_team() );
        $this->assertSame( [ 10, 20 ], $dispatched_ids );
    }

    public function test_set_teams_when_fixture_not_found_does_nothing(): void {
        $this->fixture_repository->expects( $this->once() )->method( 'find_by_id' )
            ->with( 999 )
            ->willReturn( null );

        $this->fixture_repository->expects( $this->never() )
            ->method( 'save' );
        $this->notification_service->expects( $this->never() )
            ->method( 'dispatch' );

        $this->manager->set_teams( 999, '100', '200' );
    }

    public function test_set_teams_with_non_numeric_teams_does_not_notify(): void {
        $primary_raw = new stdClass();
        $primary_raw->id = 10;
        $primary_raw->home_team = null;
        $primary_raw->away_team = null;
        $primary_fixture = Fixture_Factory::from_object( $primary_raw );

        $this->fixture_repository->expects( $this->once() )->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $primary_fixture );

        $this->fixture_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $primary_fixture );

        $this->notification_service->expects( $this->never() )
            ->method( 'dispatch' );

        $this->manager->set_teams( 10, 'Winner Semi 1', 'Winner Semi 2' );

        $this->assertSame( 'Winner Semi 1', $primary_fixture->get_home_team() );
        $this->assertSame( 'Winner Semi 2', $primary_fixture->get_away_team() );
    }

    public function test_update_final_results_with_found_fixture_applies_results_and_proceeds(): void {
        $settings     = new Championship_Settings();
        $championship = new Championship(
            league_id: 10,
            is_consolation: false,
            settings: $settings,
            num_advance: 4,
            num_rounds: 2,
            num_teams: 4,
            num_teams_first_round: 4,
            num_seeds: 0,
            keys_by_round: array( 1 => 'semi', 2 => 'final' ),
            finals_by_key: array(
                'semi'  => array( 'key' => 'semi', 'name' => 'Semi Final' ),
                'final' => array( 'key' => 'final', 'name' => 'Final' ),
            ),
            final_teams_by_round: array(),
            current_final: 'semi'
        );

        $fixture_raw = new stdClass();
        $fixture_raw->id = 101;
        $fixture_raw->home_team = '1';
        $fixture_raw->away_team = '2';
        $fixture = Fixture_Factory::from_object( $fixture_raw );

        $this->fixture_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 101 )
            ->willReturn( $fixture );

        $this->result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->with(
                $fixture,
                $this->isInstanceOf( Result::class )
            );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 10 );
        $league->method( 'get_season' )->willReturn( '2026' );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( $this->once() )
            ->method( 'get_league' )
            ->with( 10 )
            ->willReturn( $league );

        $next_fixture_raw = new stdClass();
        $next_fixture_raw->id = 201;
        $next_fixture_raw->home_team = 'Winner Semi 1';
        $next_fixture_raw->away_team = 'Winner Semi 2';
        $next_fixture = Fixture_Factory::from_object( $next_fixture_raw );

        $this->fixture_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_league_and_final' )
            ->willReturnCallback(
                function ( $league_id, $season, $final_key ) use ( $next_fixture, $fixture ) {
                    if ( 'final' === $final_key ) {
                          return [ $next_fixture ];
                    }
                    if ( 'semi' === $final_key ) {
                        return [ $fixture ];
                    }
                    return [];
                }
            );

        $manager = new Championship_Manager(
            $this->result_service,
            $this->fixture_repository,
            $league_service,
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( League_Query_Service::class ),
            $this->notification_service,
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );

        $count = $manager->update_final_results(
            $championship,
            [ 101 ],
            [ 101 => 6 ],
            [ 101 => 3 ],
            [ 101 => [] ],
            1
        );

        $this->assertSame( 1, $count );
    }

    public function test_update_final_results_on_last_round_does_not_proceed(): void {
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
            keys_by_round: array( 1 => 'final' ),
            finals_by_key: array(
                'final' => array( 'key' => 'final', 'name' => 'Final' ),
            ),
            final_teams_by_round: array(),
            current_final: 'final'
        );

        $fixture_raw = new stdClass();
        $fixture_raw->id = 101;
        $fixture = Fixture_Factory::from_object( $fixture_raw );

        $this->fixture_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 101 )
            ->willReturn( $fixture );

        $this->result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->with( $fixture, $this->isInstanceOf( Result::class ) );

        $this->fixture_repository->expects( $this->never() )
            ->method( 'find_by_league_and_final' );

        $count = $this->manager->update_final_results(
            $championship,
            [ 101 ],
            [ 101 => 6 ],
            [ 101 => 3 ],
            [],
            1
        );

        $this->assertSame( 1, $count );
    }

    public function test_update_final_results_stops_on_database_operation_exception_calls_proceed_for_prior_successes_and_rethrows(): void {
        $settings     = new Championship_Settings();
        $championship = new Championship(
            league_id: 10,
            is_consolation: false,
            settings: $settings,
            num_advance: 4,
            num_rounds: 2,
            num_teams: 4,
            num_teams_first_round: 4,
            num_seeds: 0,
            keys_by_round: array( 1 => 'semi', 2 => 'final' ),
            finals_by_key: array(
                'semi'  => array( 'key' => 'semi', 'name' => 'Semi Final' ),
                'final' => array( 'key' => 'final', 'name' => 'Final' ),
            ),
            final_teams_by_round: array(),
            current_final: 'semi'
        );

        $fixture1 = Fixture_Factory::from_object( (object) [ 'id' => 101, 'home_team' => '1', 'away_team' => '2' ] );
        $fixture2 = Fixture_Factory::from_object( (object) [ 'id' => 102, 'home_team' => '3', 'away_team' => '4' ] );
        $fixture3 = Fixture_Factory::from_object( (object) [ 'id' => 103, 'home_team' => '5', 'away_team' => '6' ] );

        $this->fixture_repository->method( 'find_by_id' )
            ->willReturnMap(
                [
                    [ 101, $fixture1 ],
                    [ 102, $fixture2 ],
                    [ 103, $fixture3 ],
                ]
            );

        $this->result_service->expects( $this->exactly( 2 ) )
            ->method( 'apply_to_fixture' )
            ->willReturnCallback(
                function ( $fixture ) {
                    if ( 101 === $fixture->get_id() ) {
                          return;
                    }
                    throw new Database_Operation_Exception( 'DB failure on fixture 102' );
                }
            );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 10 );
        $league->method( 'get_season' )->willReturn( '2026' );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( $this->once() )
            ->method( 'get_league' )
            ->with( 10 )
            ->willReturn( $league );

        $next_fixture = Fixture_Factory::from_object( (object) [ 'id' => 201, 'home_team' => 'Winner Semi 1', 'away_team' => 'Winner Semi 2' ] );

        $this->fixture_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_league_and_final' )
            ->willReturnCallback(
                function ( $league_id, $season, $final_key ) use ( $next_fixture, $fixture1 ) {
                    if ( 'final' === $final_key ) {
                          return [ $next_fixture ];
                    }
                    if ( 'semi' === $final_key ) {
                        return [ $fixture1 ];
                    }
                    return [];
                }
            );

        $manager = new Championship_Manager(
            $this->result_service,
            $this->fixture_repository,
            $league_service,
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( League_Query_Service::class ),
            $this->notification_service,
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );

        try {
            $manager->update_final_results(
                $championship,
                [ 101, 102, 103 ],
                [ 101 => 6, 102 => 6, 103 => 6 ],
                [ 101 => 3, 102 => 3, 103 => 3 ],
                [],
                1
            );
            $this->fail( 'Expected Database_Operation_Exception was not thrown' );
        } catch ( Database_Operation_Exception $e ) {
            $this->assertSame( 'DB failure on fixture 102', $e->getMessage() );
            $this->assertSame( 1, $e->processed_count );
        }
    }

    public function test_proceed_uses_injected_league_service_and_find_by_league_and_final(): void {
        $settings     = new Championship_Settings();
        $championship = new Championship(
            league_id: 10,
            is_consolation: false,
            settings: $settings,
            num_advance: 4,
            num_rounds: 2,
            num_teams: 4,
            num_teams_first_round: 4,
            num_seeds: 0,
            keys_by_round: array( 1 => 'semi', 2 => 'final' ),
            finals_by_key: array(
                'semi'  => array( 'key' => 'semi', 'name' => 'Semi Final' ),
                'final' => array( 'key' => 'final', 'name' => 'Final' ),
            ),
            final_teams_by_round: array(),
            current_final: 'semi'
        );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 10 );
        $league->method( 'get_season' )->willReturn( '2026' );

        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( $this->once() )
            ->method( 'get_league' )
            ->with( 10 )
            ->willReturn( $league );

        $this->fixture_repository->expects( $this->once() )
            ->method( 'find_by_league_and_final' )
            ->with( 10, '2026', 'final', $this->anything() )
            ->willReturn( [] );

        $manager = new Championship_Manager(
            $this->result_service,
            $this->fixture_repository,
            $league_service,
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( League_Query_Service::class ),
            $this->notification_service,
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );

        $manager->proceed( $championship, 1 );
    }

    public function test_set_consolation_team_resolves_each_league_through_injected_services(): void {
        $event = $this->createMock( Event::class );
        $event_repository = $this->createMock( Event_Repository_Interface::class );
        $event_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 55 )
            ->willReturn( $event );
        $event_repository->expects( $this->once() )
            ->method( 'query_leagues' )
            ->with( 55, [ 'consolation' => true ] )
            ->willReturn( [ (object) [ 'id' => 31 ], (object) [ 'id' => 32 ] ] );

        $consolation_leagues = [
            31 => $this->createMock( League::class ),
            32 => $this->createMock( League::class ),
        ];
        foreach ( $consolation_leagues as $league_id => $consolation_league ) {
            League_Test_Factory::set_property( $consolation_league, 'id', $league_id );
        }
        $league_query_service = $this->createMock( League_Query_Service::class );
        $queried_leagues      = [];
        $league_query_service->expects( $this->exactly( 2 ) )
            ->method( 'get_league_teams' )
            ->willReturnCallback(
                function ( object $consolation_league, array $args ) use ( &$queried_leagues ): array {
                    $queried_leagues[] = [ $consolation_league->id, $args ];
                    return [];
                }
            );

        $resolved_ids = [];
        $league_service = $this->createMock( League_Service::class );
        $league_service->expects( $this->exactly( 2 ) )
            ->method( 'get_league' )
            ->willReturnCallback(
                function ( int $league_id ) use ( &$resolved_ids, $consolation_leagues ) {
                    $resolved_ids[] = $league_id;
                    return $consolation_leagues[ $league_id ];
                }
            );

        $manager = new Championship_Manager(
            $this->result_service,
            $this->fixture_repository,
            $league_service,
            $event_repository,
            $league_query_service,
            $this->notification_service,
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );
        $league = $this->createMock( League::class );
        $league->method( 'get_event_id' )->willReturn( 55 );
        $league->method( 'get_id' )->willReturn( 10 );
        $league->method( 'get_season' )->willReturn( '2026' );

        $method = new \ReflectionMethod( Championship_Manager::class, 'set_consolation_team' );
        $method->invoke( $manager, (object) [ 'loser_id' => 20, 'is_walkover' => true, 'id' => 101 ], 'semi', $league );

        $this->assertSame( [ 31, 32 ], $resolved_ids );
        $this->assertSame(
            [
                [ 31, [ 'team_name' => '2_semi_101', 'reset_query_args' => true ] ],
                [ 32, [ 'team_name' => '2_semi_101', 'reset_query_args' => true ] ],
            ],
            $queried_leagues
        );
    }

    public function test_set_consolation_team_retains_team_when_first_match_was_walkover(): void {
        $event = $this->createMock( Event::class );
        $event_repository = $this->createMock( Event_Repository_Interface::class );
        $event_repository->method( 'find_by_id' )->willReturn( $event );
        $event_repository->method( 'query_leagues' )->willReturn( [ (object) [ 'id' => 31 ] ] );

        $consolation_league = $this->createMock( League::class );
        League_Test_Factory::set_property( $consolation_league, 'id', 31 );
        League_Test_Factory::set_property( $consolation_league, 'current_season', [ 'name' => '2026' ] );

        $league_service = $this->createMock( League_Service::class );
        $league_service->method( 'get_league' )->willReturn( $consolation_league );

        // 2 prior matches: first was a walkover, second is the current match
        $first_match = $this->createMock( Fixture::class );
        $first_match->method( 'get_id' )->willReturn( 99 );
        $first_match->method( 'get_home_team' )->willReturn( '20' );
        $first_match->method( 'get_away_team' )->willReturn( '21' );
        $first_match->method( 'is_walkover' )->willReturn( true );

        $current_match_fixture = $this->createMock( Fixture::class );
        $current_match_fixture->method( 'get_id' )->willReturn( 101 );

        $this->fixture_repository->method( 'find_by_league_and_team' )
            ->willReturn( [ $first_match, $current_match_fixture ] );

        $added_team = null;
        $league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->method( 'get_league_teams' )
            ->willReturnCallback(
                function ( object $league, array $args ) {
                    if ( isset( $args['team_id'] ) ) {
                          return []; // Team not yet in consolation league
                    }
                    return [];
                }
            );
        $league_query_service->expects( $this->once() )
            ->method( 'add_team' )
            ->with( $consolation_league, 20, '2026' );

        $manager = new Championship_Manager(
            $this->result_service,
            $this->fixture_repository,
            $league_service,
            $event_repository,
            $league_query_service,
            $this->notification_service,
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );

        $league = $this->createMock( League::class );
        $league->method( 'get_event_id' )->willReturn( 55 );
        $league->method( 'get_id' )->willReturn( 10 );
        $league->method( 'get_season' )->willReturn( '2026' );

        $method = new \ReflectionMethod( Championship_Manager::class, 'set_consolation_team' );
        // Loser in match 101 was team 20, not a walkover in this match
        $method->invoke( $manager, (object) [ 'loser_id' => 20, 'is_walkover' => false, 'id' => 101 ], 'semi', $league );
    }
}
