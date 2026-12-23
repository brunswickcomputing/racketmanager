<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Result;

if ( ! function_exists( 'Racketmanager\Domain\maybe_unserialize' ) ) {
    // phpcs:ignore Squiz.PHP.Eval.Discouraged
    eval( 'namespace Racketmanager\Domain { function maybe_unserialize($data) { return $data; } }' );
}

use PHPUnit\Framework\Attributes\DataProvider;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Services\Validator\Player_Validation_Service;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Domain\Fixture\Rubber;
use Racketmanager\Domain\DTO\Rubber\Rubber_Update_Request;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Validation_Exception;
use Racketmanager\Services\Result\Rubber_Result_Manager;
use Racketmanager\Services\Validator\Score_Validation_Service;
use Racketmanager\Services\League_Service;
use stdClass;

#[AllowMockObjectsWithoutExpectations]
class Rubber_Result_Manager_Test extends TestCase {
    private $score_validator;
    private $league_service;
    private $player_validator;
    private $rubber_repository;
    private $manager;

    protected function setUp(): void {
        parent::setUp();
        $this->score_validator = $this->createMock( Score_Validation_Service::class );
        $this->league_service  = $this->createMock( League_Service::class );
        $this->rubber_repository = $this->createMock( Rubber_Repository_Interface::class );
        $this->player_validator = $this->createMock( Player_Validation_Service::class );
        $this->manager = new Rubber_Result_Manager(
            $this->score_validator,
            $this->league_service,
            $this->rubber_repository,
            $this->player_validator
        );
    }

    public function test_handle_rubber_update_validates_and_updates_rubber(): void {
        $fixture_data = new stdClass();
        $fixture_data->id = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1;
        $fixture_data->away_team = 2;
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 456 );
        $league->method( 'get_point_rule' )->willReturn( [ 'match_result' => 'sets' ] );
        League_Test_Factory::set_property( $league, 'num_sets_to_win', 2 );
        League_Test_Factory::set_property( $league, 'num_sets', 3 );
        $this->league_service->expects( $this->once() )->method( 'get_league' )->with( 456 )->willReturn( $league );

        $rubber_mock = $this->createMock( Rubber::class );
        $rubber_mock->method( 'get_id' )->willReturn( 10 );
        $rubber_mock->method( 'get_match_id' )->willReturn( 123 );
        $state = new \stdClass();
        $rubber_mock->method( 'apply_result_status' )->willReturnCallback(
            function ( $rs ) use ( $state ) {
                $state->status = $rs->code();
                $state->custom = $rs->apply_to_custom( $state->custom ?? array() );
            }
        );
        $rubber_mock->method( 'get_status' )->willReturnCallback( fn() => $state->status ?? null );
        $rubber_mock->method( 'get_custom' )->willReturnCallback( fn() => $state->custom ?? array() );
        $rubber_mock->expects( $this->once() )->method( 'calculate_result' )
            ->with( [ 'home' => [ 'team' => 1 ], 'away' => [ 'team' => 2 ] ], [ 'match_result' => 'sets' ], 3 )
            ->willReturn(
                new \Racketmanager\Domain\DTO\Fixture\Rubber_Calculated_Result_DTO(
                    home: 2.0,
                    away: 0.0,
                    winner: 1,
                    loser: 2
                )
            );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_id' )->with( 10 )->willReturn( $rubber_mock );

        $request = new Rubber_Update_Request(
            rubber_id: 10,
            rubber_type: 'S',
            rubber_number: 1,
            players: [ 'home' => [ 1 => 10 ], 'away' => [ 1 => 20 ] ],
            sets: [],
            rubber_status: 'none'
        );

        $this->score_validator->method( 'get_error' )->willReturn( false );
        $this->score_validator->method( 'get_sets' )->willReturn( [] );
        $this->score_validator->method( 'get_stats' )->willReturn( [] );
        $this->score_validator->method( 'get_points' )->willReturn( [] );

        $this->player_validator->method( 'apply_dummy_players' )->willReturn( $request->players );

        $this->rubber_repository->expects( $this->never() )->method( 'save' );
        $this->rubber_repository->expects( $this->never() )->method( 'save_players' );
        $rubber_mock->expects( $this->once() )->method( 'record_result' )
            ->with(
                2.0,
                0.0,
                1,
                2,
                Fixture_Status::COMPLETE->value,
                $this->callback(
                    function ( $custom ) {
                        return is_array( $custom )
                            && isset( $custom['sets'], $custom['stats'] )
                            && [] === $custom['sets']
                            && [] === $custom['stats'];
                    }
                )
            );
        $rubber_mock->expects( $this->once() )->method( 'assign_players' )->with( $request->players );

        $result = $this->manager->handle_rubber_update( $fixture, $request );

        $this->assertEquals( 10, $result->rubber_id );
        $this->assertEquals( 2.0, $result->home_points );
        $this->assertEquals( 0.0, $result->away_points );
        $this->assertEquals( 1, $result->winner_id );
        $this->assertSame( [], $fixture->get_rubbers() );
        $this->assertSame( [ $rubber_mock ], $fixture->get_dirty_rubbers() );
    }

    public function test_handle_rubber_update_with_walkover_status_maps_arguments_and_custom_flag(): void {
        $fixture_data            = new stdClass();
        $fixture_data->id        = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1;
        $fixture_data->away_team = 2;
        $fixture                 = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 456 );
        $league->method( 'get_point_rule' )->willReturn( [ 'match_result' => 'sets' ] );
        League_Test_Factory::set_property( $league, 'num_sets_to_win', 2 );
        League_Test_Factory::set_property( $league, 'num_sets', 3 );
        $this->league_service->expects( $this->once() )->method( 'get_league' )->with( 456 )->willReturn( $league );

        $rubber_mock = $this->createMock( Rubber::class );
        $rubber_mock->method( 'get_id' )->willReturn( 10 );
        $rubber_mock->method( 'get_match_id' )->willReturn( 123 );
        $state = new \stdClass();
        $rubber_mock->method( 'apply_result_status' )->willReturnCallback(
            function ( $rs ) use ( $state ) {
                $state->status = $rs->code();
                $state->custom = $rs->apply_to_custom( $state->custom ?? array() );
            }
        );
        $rubber_mock->method( 'get_status' )->willReturnCallback( fn() => $state->status ?? null );
        $rubber_mock->method( 'get_custom' )->willReturnCallback( fn() => $state->custom ?? array() );
        $rubber_mock->expects( $this->once() )->method( 'calculate_result' )
            ->with(
                [ 'home' => [ 'walkover' => 1, 'team' => '1' ], 'away' => [ 'team' => '2' ] ],
                [ 'match_result' => 'sets' ],
                3
            )
            ->willReturn(
                new \Racketmanager\Domain\DTO\Fixture\Rubber_Calculated_Result_DTO(
                    home: 0.0,
                    away: 2.0,
                    winner: 2,
                    loser: 1
                )
            );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_id' )->with( 10 )->willReturn( $rubber_mock );

        $request = new Rubber_Update_Request(
            rubber_id: 10,
            rubber_type: 'S',
            rubber_number: 1,
            players: [ 'home' => [ 1 => 10 ], 'away' => [ 1 => 20 ] ],
            sets: [],
            rubber_status: 'walkover_player1'
        );

        $this->score_validator->method( 'get_error' )->willReturn( false );
        $this->score_validator->method( 'get_sets' )->willReturn( [] );
        $this->score_validator->method( 'get_stats' )->willReturn( [] );
        $this->score_validator->method( 'get_points' )->willReturn( [ 'home' => [ 'walkover' => 1 ] ] );

        $this->player_validator->method( 'apply_dummy_players' )->willReturn( $request->players );

        $this->rubber_repository->expects( $this->never() )->method( 'save' );
        $this->rubber_repository->expects( $this->never() )->method( 'save_players' );
        $rubber_mock->expects( $this->once() )
            ->method( 'record_result' )
            ->with(
                0.0,
                2.0,
                2,
                1,
                null,
                $this->callback(
                    function ( $custom ) {
                        return is_array( $custom )
                            && isset( $custom['sets'], $custom['stats'] )
                            && ! isset( $custom['walkover'] );
                    }
                )
            );
        $rubber_mock->expects( $this->once() )
            ->method( 'apply_result_status' )
            ->with(
                $this->callback(
                    fn( $rs ) => Fixture_Status::WALKOVER->value === $rs->code() && 'home' === $rs->side
                )
            );
        $rubber_mock->expects( $this->once() )->method( 'assign_players' )->with( $request->players );

        $result = $this->manager->handle_rubber_update( $fixture, $request );

        $this->assertEquals( 10, $result->rubber_id );
        $this->assertEquals( 0.0, $result->home_points );
        $this->assertEquals( 2.0, $result->away_points );
        $this->assertEquals( 2, $result->winner_id );
        $this->assertEquals( Fixture_Status::WALKOVER->value, $result->status );
        $this->assertEquals( 'home', $result->custom['walkover'] );
    }

    public function test_rubber_share_text_stores_code_3(): void {
        $fixture_data            = new stdClass();
        $fixture_data->id        = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1;
        $fixture_data->away_team = 2;
        $fixture                 = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 456 );
        $league->method( 'get_point_rule' )->willReturn( [ 'match_result' => 'sets' ] );
        League_Test_Factory::set_property( $league, 'num_sets_to_win', 2 );
        League_Test_Factory::set_property( $league, 'num_sets', 3 );
        $this->league_service->expects( $this->once() )->method( 'get_league' )->with( 456 )->willReturn( $league );

        $rubber_mock = $this->createMock( Rubber::class );
        $rubber_mock->method( 'get_id' )->willReturn( 10 );
        $rubber_mock->method( 'get_match_id' )->willReturn( 123 );
        $state = new \stdClass();
        $rubber_mock->method( 'apply_result_status' )->willReturnCallback(
            function ( $rs ) use ( $state ) {
                $state->status = $rs->code();
                $state->custom = $rs->apply_to_custom( $state->custom ?? array() );
            }
        );
        $rubber_mock->method( 'get_status' )->willReturnCallback( fn() => $state->status ?? null );
        $rubber_mock->method( 'get_custom' )->willReturnCallback( fn() => $state->custom ?? array() );
        $rubber_mock->expects( $this->once() )->method( 'calculate_result' )
            ->willReturn(
                new \Racketmanager\Domain\DTO\Fixture\Rubber_Calculated_Result_DTO(
                    home: 0.0,
                    away: 2.0,
                    winner: 2,
                    loser: 1
                )
            );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_id' )->with( 10 )->willReturn( $rubber_mock );

        $request = new Rubber_Update_Request(
            rubber_id: 10,
            rubber_type: 'S',
            rubber_number: 1,
            players: [ 'home' => [ 1 => 10 ], 'away' => [ 1 => 20 ] ],
            sets: [],
            rubber_status: 'share'
        );

        $this->score_validator->method( 'get_error' )->willReturn( false );
        $this->score_validator->method( 'get_sets' )->willReturn( [] );
        $this->score_validator->method( 'get_stats' )->willReturn( [] );
        $this->score_validator->method( 'get_points' )->willReturn( [ 'home' => [ 'walkover' => 1 ] ] );

        $this->player_validator->method( 'apply_dummy_players' )->willReturn( $request->players );

        $this->rubber_repository->expects( $this->never() )->method( 'save' );
        $this->rubber_repository->expects( $this->never() )->method( 'save_players' );
        $rubber_mock->expects( $this->once() )
            ->method( 'record_result' )
            ->with(
                0.0,
                2.0,
                2,
                1,
                null,
                $this->callback(
                    function ( $custom ) {
                        return is_array( $custom )
                            && isset( $custom['sets'], $custom['stats'] )
                            && ! isset( $custom['share'] );
                    }
                )
            );
        $rubber_mock->expects( $this->once() )
            ->method( 'apply_result_status' )
            ->with(
                $this->callback(
                    fn( $rs ) => 3 === $rs->code() && $rs->is_shared()
                )
            );
        $rubber_mock->expects( $this->once() )->method( 'assign_players' )->with( $request->players );

        $result = $this->manager->handle_rubber_update( $fixture, $request );

        $this->assertEquals( 10, $result->rubber_id );
        $this->assertEquals( 0.0, $result->home_points );
        $this->assertEquals( 2.0, $result->away_points );
        $this->assertEquals( 2, $result->winner_id );
        $this->assertEquals( 3, $result->status );
        $this->assertEquals( 'true', $result->custom['share'] );
    }

    public function test_rubber_share_numeric_stores_code_3(): void {
        $fixture_data            = new stdClass();
        $fixture_data->id        = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1;
        $fixture_data->away_team = 2;
        $fixture                 = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 456 );
        $league->method( 'get_point_rule' )->willReturn( [ 'match_result' => 'sets' ] );
        League_Test_Factory::set_property( $league, 'num_sets_to_win', 2 );
        League_Test_Factory::set_property( $league, 'num_sets', 3 );
        $this->league_service->expects( $this->once() )->method( 'get_league' )->with( 456 )->willReturn( $league );

        $rubber_mock = $this->createMock( Rubber::class );
        $rubber_mock->method( 'get_id' )->willReturn( 10 );
        $rubber_mock->method( 'get_match_id' )->willReturn( 123 );
        $state = new \stdClass();
        $rubber_mock->method( 'apply_result_status' )->willReturnCallback(
            function ( $rs ) use ( $state ) {
                $state->status = $rs->code();
                $state->custom = $rs->apply_to_custom( $state->custom ?? array() );
            }
        );
        $rubber_mock->method( 'get_status' )->willReturnCallback( fn() => $state->status ?? null );
        $rubber_mock->method( 'get_custom' )->willReturnCallback( fn() => $state->custom ?? array() );
        $rubber_mock->expects( $this->once() )->method( 'calculate_result' )
            ->willReturn(
                new \Racketmanager\Domain\DTO\Fixture\Rubber_Calculated_Result_DTO(
                    home: 0.0,
                    away: 2.0,
                    winner: 2,
                    loser: 1
                )
            );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_id' )->with( 10 )->willReturn( $rubber_mock );

        $request = new Rubber_Update_Request(
            rubber_id: 10,
            rubber_type: 'S',
            rubber_number: 1,
            players: [ 'home' => [ 1 => 10 ], 'away' => [ 1 => 20 ] ],
            sets: [],
            rubber_status: '3'
        );

        $this->score_validator->method( 'get_error' )->willReturn( false );
        $this->score_validator->method( 'get_sets' )->willReturn( [] );
        $this->score_validator->method( 'get_stats' )->willReturn( [] );
        $this->score_validator->method( 'get_points' )->willReturn( [ 'home' => [ 'walkover' => 1 ] ] );

        $this->player_validator->method( 'apply_dummy_players' )->willReturn( $request->players );

        $this->rubber_repository->expects( $this->never() )->method( 'save' );
        $this->rubber_repository->expects( $this->never() )->method( 'save_players' );
        $rubber_mock->expects( $this->once() )
            ->method( 'record_result' )
            ->with(
                0.0,
                2.0,
                2,
                1,
                null,
                $this->callback(
                    function ( $custom ) {
                        return is_array( $custom )
                            && isset( $custom['sets'], $custom['stats'] )
                            && ! isset( $custom['share'] );
                    }
                )
            );
        $rubber_mock->expects( $this->once() )
            ->method( 'apply_result_status' )
            ->with(
                $this->callback(
                    fn( $rs ) => 3 === $rs->code() && $rs->is_shared()
                )
            );
        $rubber_mock->expects( $this->once() )->method( 'assign_players' )->with( $request->players );

        $result = $this->manager->handle_rubber_update( $fixture, $request );

        $this->assertEquals( 10, $result->rubber_id );
        $this->assertEquals( 0.0, $result->home_points );
        $this->assertEquals( 2.0, $result->away_points );
        $this->assertEquals( 2, $result->winner_id );
        $this->assertEquals( 3, $result->status );
        $this->assertEquals( 'true', $result->custom['share'] );
    }

    public static function retired_away_status_cases(): array {
        return [
            'raw status'            => [ 'retired_player2', null ],
            'typed overrides share' => [ 'share', Fixture_Result_Status::from_form_value( 'retired_player2' ) ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'retired_away_status_cases' )]
    public function test_rubber_retired_away_stores_code_2( string $raw_status, ?Fixture_Result_Status $typed_status ): void {
        $fixture_data            = new stdClass();
        $fixture_data->id        = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1;
        $fixture_data->away_team = 2;
        $fixture                 = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 456 );
        $league->method( 'get_point_rule' )->willReturn( [ 'match_result' => 'sets' ] );
        League_Test_Factory::set_property( $league, 'num_sets_to_win', 2 );
        League_Test_Factory::set_property( $league, 'num_sets', 3 );
        $this->league_service->expects( $this->once() )->method( 'get_league' )->with( 456 )->willReturn( $league );

        $rubber_mock = $this->createMock( Rubber::class );
        $rubber_mock->method( 'get_id' )->willReturn( 10 );
        $rubber_mock->method( 'get_match_id' )->willReturn( 123 );
        $state = new \stdClass();
        $rubber_mock->method( 'apply_result_status' )->willReturnCallback(
            function ( $rs ) use ( $state ) {
                $state->status = $rs->code();
                $state->custom = $rs->apply_to_custom( $state->custom ?? array() );
            }
        );
        $rubber_mock->method( 'get_status' )->willReturnCallback( fn() => $state->status ?? null );
        $rubber_mock->method( 'get_custom' )->willReturnCallback( fn() => $state->custom ?? array() );
        $rubber_mock->expects( $this->once() )->method( 'calculate_result' )
            ->willReturn(
                new \Racketmanager\Domain\DTO\Fixture\Rubber_Calculated_Result_DTO(
                    home: 0.0,
                    away: 2.0,
                    winner: 2,
                    loser: 1
                )
            );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_id' )->with( 10 )->willReturn( $rubber_mock );

        $request = new Rubber_Update_Request(
            rubber_id: 10,
            rubber_type: 'S',
            rubber_number: 1,
            players: [ 'home' => [ 1 => 10 ], 'away' => [ 1 => 20 ] ],
            sets: [],
            rubber_status: $raw_status,
            result_status: $typed_status
        );

        $this->score_validator->method( 'get_error' )->willReturn( false );
        $this->score_validator->method( 'get_sets' )->willReturn( [] );
        $this->score_validator->method( 'get_stats' )->willReturn( [] );
        $this->score_validator->method( 'get_points' )->willReturn( [ 'home' => [ 'walkover' => 1 ] ] );

        $this->player_validator->method( 'apply_dummy_players' )->willReturn( $request->players );

        $this->rubber_repository->expects( $this->never() )->method( 'save' );
        $this->rubber_repository->expects( $this->never() )->method( 'save_players' );
        $rubber_mock->expects( $this->once() )
            ->method( 'record_result' )
            ->with(
                0.0,
                2.0,
                2,
                1,
                null,
                $this->callback(
                    function ( $custom ) {
                        return is_array( $custom )
                            && isset( $custom['sets'], $custom['stats'] )
                            && ! isset( $custom['retired'] );
                    }
                )
            );
        $rubber_mock->expects( $this->once() )
            ->method( 'apply_result_status' )
            ->with(
                $this->callback(
                    fn( $rs ) => 2 === $rs->code() && 'away' === $rs->side
                )
            );
        $rubber_mock->expects( $this->once() )->method( 'assign_players' )->with( $request->players );

        $result = $this->manager->handle_rubber_update( $fixture, $request );

        $this->assertEquals( 10, $result->rubber_id );
        $this->assertEquals( 0.0, $result->home_points );
        $this->assertEquals( 2.0, $result->away_points );
        $this->assertEquals( 2, $result->winner_id );
        $this->assertEquals( 2, $result->status );
        $this->assertEquals( 'away', $result->custom['retired'] );
    }

    public function test_handle_rubber_update_passes_rubber_and_league_type_to_validator(): void {
        $manager = new Rubber_Result_Manager(
            $this->score_validator,
            $this->league_service,
            $this->rubber_repository,
            $this->player_validator
        );

        $fixture_data = new stdClass();
        $fixture_data->id = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1;
        $fixture_data->away_team = 2;
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 456 );
        $league->method( 'get_point_rule' )->willReturn( [ 'match_result' => 'sets' ] );
        League_Test_Factory::set_property( $league, 'num_sets_to_win', 2 );
        League_Test_Factory::set_property( $league, 'num_sets', 3 );
        League_Test_Factory::set_property( $league, 'type', 'MT' );
        $this->league_service->expects( $this->once() )->method( 'get_league' )->with( 456 )->willReturn( $league );

        $request = new Rubber_Update_Request(
            rubber_id: 10,
            rubber_type: 'MS',
            rubber_number: 1,
            players: [ 'home' => [ 1 => 10 ], 'away' => [ 1 => 20 ] ],
            sets: [],
            rubber_status: 'none'
        );

        $rubber_mock = $this->createMock( Rubber::class );
        $rubber_mock->method( 'get_id' )->willReturn( 10 );
        $rubber_mock->method( 'get_match_id' )->willReturn( 123 );
        $state = new \stdClass();
        $rubber_mock->method( 'apply_result_status' )->willReturnCallback(
            function ( $rs ) use ( $state ) {
                $state->status = $rs->code();
                $state->custom = $rs->apply_to_custom( $state->custom ?? array() );
            }
        );
        $rubber_mock->method( 'get_status' )->willReturnCallback( fn() => $state->status ?? null );
        $rubber_mock->method( 'get_custom' )->willReturnCallback( fn() => $state->custom ?? array() );
        $rubber_mock->expects( $this->once() )->method( 'calculate_result' )
            ->with( [ 'home' => [ 'team' => 1 ], 'away' => [ 'team' => 2 ] ], [ 'match_result' => 'sets' ], 3 )
            ->willReturn(
                new \Racketmanager\Domain\DTO\Fixture\Rubber_Calculated_Result_DTO(
                    home: 2.0,
                    away: 0.0,
                    winner: 1,
                    loser: 2
                )
            );
        $this->rubber_repository->expects( $this->once() )->method( 'find_by_id' )->with( 10 )->willReturn( $rubber_mock );
        $this->rubber_repository->expects( $this->never() )->method( 'save' );
        $this->rubber_repository->expects( $this->never() )->method( 'save_players' );

        $this->score_validator->method( 'get_error' )->willReturn( false );
        $this->score_validator->method( 'get_sets' )->willReturn( [] );
        $this->score_validator->method( 'get_stats' )->willReturn( [] );
        $this->score_validator->method( 'get_points' )->willReturn( [] );
        $this->player_validator->method( 'apply_dummy_players' )->willReturn( $request->players );

        $this->player_validator->expects( $this->once() )
            ->method( 'validate_players_involved' )
            ->with(
                [ 1 => $request->players ],
                [ 1 ],
                1,
                false,
                false,
                'MS',
                'MT'
            );

        $result = $manager->handle_rubber_update( $fixture, $request );
        $this->assertEquals( 10, $result->rubber_id );
    }

    public function test_handle_rubber_update_throws_and_aborts_when_rubber_belongs_to_different_fixture(): void {
        $fixture_data            = new stdClass();
        $fixture_data->id        = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1;
        $fixture_data->away_team = 2;
        $fixture                 = Fixture_Factory::from_object( $fixture_data );

        $rubber_mock = $this->createMock( Rubber::class );
        $rubber_mock->method( 'get_id' )->willReturn( 10 );
        // Mismatched match_id: rubber belongs to fixture 999, not 123
        $rubber_mock->method( 'get_match_id' )->willReturn( 999 );

        $this->rubber_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $rubber_mock );

        // Critical security assertions: absolutely no persistence or mutation when cross-fixture rubber supplied
        $this->rubber_repository->expects( $this->never() )->method( 'save' );
        $this->rubber_repository->expects( $this->never() )->method( 'save_players' );
        $rubber_mock->expects( $this->never() )->method( 'record_result' );
        $rubber_mock->expects( $this->never() )->method( 'assign_players' );
        $rubber_mock->expects( $this->never() )->method( 'calculate_result' );

        $request = new Rubber_Update_Request(
            rubber_id: 10,
            rubber_type: 'S',
            rubber_number: 1,
            players: [ 'home' => [ 1 => 10 ], 'away' => [ 1 => 20 ] ],
            sets: [],
            rubber_status: 'none'
        );

        $this->expectException( Fixture_Validation_Exception::class );
        $this->expectExceptionMessage( 'Rubber does not belong to this fixture' );

        $this->manager->handle_rubber_update( $fixture, $request );
    }
    public static function player_validation_provider(): array {
        return [
            'share status'       => [ 'share', false, false, 0, null ],
            'cancelled status'   => [ 'cancelled', false, false, 0, null ],
            'withdrawn flag'     => [ 'none', true, false, 0, null ],
            'cancelled flag'     => [ 'none', false, true, 0, null ],
            'walkover player1'   => [ 'walkover_player1', false, false, 1, true ],
            'walkover player2'   => [ 'walkover_player2', false, false, 1, true ],
            'normal played'      => [ 'none', false, false, 1, false ],
        ];
    }

    #[DataProvider( 'player_validation_provider' )]
    #[\PHPUnit\Framework\Attributes\DataProvider( 'player_validation_provider' )]
    public function test_player_validation_depends_on_status( string $status, bool $withdrawn, bool $cancelled, int $calls, ?bool $skip_empty ): void {
        $fixture_data            = new stdClass();
        $fixture_data->id        = 123;
        $fixture_data->league_id = 456;
        $fixture_data->home_team = 1;
        $fixture_data->away_team = 2;
        $fixture                 = Fixture_Factory::from_object( $fixture_data );

        $league = $this->createMock( League::class );
        $league->method( 'get_point_rule' )->willReturn( [ 'match_result' => 'sets' ] );
        League_Test_Factory::set_property( $league, 'num_sets_to_win', 2 );
        League_Test_Factory::set_property( $league, 'num_sets', 3 );
        $this->league_service->method( 'get_league' )->willReturn( $league );

        $rubber = $this->createMock( Rubber::class );
        $rubber->method( 'get_id' )->willReturn( 10 );
        $rubber->method( 'get_match_id' )->willReturn( 123 );
        $rubber->method( 'calculate_result' )->willReturn(
            new \Racketmanager\Domain\DTO\Fixture\Rubber_Calculated_Result_DTO( home: 2.0, away: 0.0, winner: 1, loser: 2 )
        );
        $this->rubber_repository->method( 'find_by_id' )->willReturn( $rubber );
        $this->score_validator->method( 'get_error' )->willReturn( false );
        $this->score_validator->method( 'get_sets' )->willReturn( [] );
        $this->score_validator->method( 'get_stats' )->willReturn( [] );
        $this->score_validator->method( 'get_points' )->willReturn( [] );

        $request = new Rubber_Update_Request( 10, 'S', 1, [ 'home' => [ 1 => 0 ], 'away' => [ 1 => 0 ] ], [], $status, false, $withdrawn, $cancelled );
        $applied = [ 'home' => [ 1 => 101 ], 'away' => [ 1 => 201 ] ];
        $this->player_validator->method( 'apply_dummy_players' )->willReturn( $applied );

        $expectation = $this->player_validator->expects( $this->exactly( $calls ) )->method( 'validate_players_involved' );
        if ( null !== $skip_empty ) {
            $expectation->with( [ 1 => $applied ], [ 1 ], 1, false, false, 'S', $this->anything(), $skip_empty );
        }

        $this->manager->handle_rubber_update( $fixture, $request );
    }
}
