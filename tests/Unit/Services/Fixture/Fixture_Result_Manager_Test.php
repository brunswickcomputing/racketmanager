<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Fixture;

use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Notification\Ports\Notification_Presenter_Interface;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Fixture\Fixture_Update_Response;
use Racketmanager\Domain\DTO\Rubber\Rubber_Update_Result;
use Racketmanager\Application\Fixture\DTO\Fixture_Result_Update_Request;
use Racketmanager\Application\Fixture\DTO\Team_Result_Confirmation_Request;
use Racketmanager\Application\Fixture\DTO\Team_Result_Update_Request;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Validation_Exception;
use Racketmanager\Domain\Enums\Fixture\Fixture_Update_Status;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;
use Racketmanager\Domain\Fixture\Result_Entry_Permission;
use Racketmanager\Domain\Fixture\Rubber;
use Racketmanager\Domain\Fixture\Rubber_Factory;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Presentation\Presenters\Notification_Presenter;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Communication\Ports\Results_Report_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition\Knockout_Progression_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Services\Fixture\Fixture_Finalization_Service;
use Racketmanager\Services\Fixture\Fixture_Maintenance_Service;
use Racketmanager\Services\Fixture\Fixture_Permission_Service;
use Racketmanager\Services\Fixture\Fixture_Result_Manager;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Result\Result_Reporting_Service;
use Racketmanager\Services\Result\Rubber_Result_Manager;
use Racketmanager\Services\Result_Service;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Services\Standings\Standings_Service;
use Racketmanager\Services\Validator\Player_Validation_Service;
use Racketmanager\Services\Validator\Score_Validation_Service;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Throwable;

#[AllowMockObjectsWithoutExpectations]
class Fixture_Result_Manager_Test extends TestCase {

    private Fixture_Maintenance_Service|MockObject $fixture_maintenance_service;
    private Fixture_Finalization_Service|MockObject $finalization_service;
    private League_Repository_Interface|MockObject $league_repository;
    private League_Service|MockObject $league_service;
    private Result_Reporting_Service|MockObject $result_reporting_service;
    private Fixture_Permission_Service|MockObject $permission_service;
    private Score_Validation_Service|MockObject $score_validator;
    private Result_Service|MockObject $result_service;
    private Knockout_Progression_Service|MockObject $progression_service;
    private Rubber_Repository_Interface|MockObject $rubber_repository;
    private Fixture_Repository_Interface|MockObject $fixture_repository;
    private Results_Report_Repository_Interface|MockObject $results_report_repository;
    private Team_Repository_Interface|MockObject $team_repository;
    private League_Team_Repository_Interface|MockObject $league_team_repository;
    private Results_Checker_Repository_Interface|MockObject $results_checker_repository;
    private Settings_Service|MockObject $settings_service;
    private Registration_Service|MockObject $registration_service;
    private Player_Validation_Service|MockObject $player_validator;
    private Domain_Event_Dispatcher_Interface|MockObject $event_dispatcher;
    private Rubber_Result_Manager|MockObject $rubber_manager;
    private \Racketmanager\Application\League\Ports\Standings_Service_Interface|MockObject $standings_service;
    private Fixture_Result_Manager $manager;

    public function test_reset_result_clears_rubbers(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );

        $rubber1 = $this->createMock( Rubber::class );
        $rubber1->method( 'get_id' )->willReturn( 10 );
        $rubber1->method( 'get_match_id' )->willReturn( 123 );
        $rubber2 = $this->createMock( Rubber::class );
        $rubber2->method( 'get_id' )->willReturn( 20 );
        $rubber2->method( 'get_match_id' )->willReturn( 123 );

        $this->rubber_repository->expects( $this->once() )
            ->method( 'find_by_fixture_id' )
            ->with( 123 )
            ->willReturn( [ $rubber1, $rubber2 ] );

        $rubber1->expects( $this->once() )->method( 'reset_result' );
        $rubber2->expects( $this->once() )->method( 'reset_result' );

        $this->rubber_repository->expects( $this->never() )->method( 'reset_result' );

        $this->result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->with(
                $this->callback(
                    function ( $reset_fixture ) use ( $rubber1, $rubber2 ) {
                        if ( ! $reset_fixture instanceof Fixture ) {
                            return false;
                        }
                        $dirty = $reset_fixture->get_dirty_rubbers();
                        return 2 === count( $dirty )
                            && in_array( $rubber1, $dirty, true )
                            && in_array( $rubber2, $dirty, true );
                    }
                ),
                $this->callback(
                    static function ( $result ) {
                        return $result instanceof Result && $result->is_reset();
                    }
                )
            );

        $this->manager->reset_result( $fixture );
    }

    public function test_update_result_triggers_league_standings_update(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );
        $fixture->method( 'get_season' )->willReturn( '2026' );
        $fixture->method( 'get_confirmed' )->willReturn( 'Y' );

        $result = $this->createMock( Result::class );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 1 );
        $league->method( 'get_name' )->willReturn( 'Test League' );
        $league->method( 'get_event_id' )->willReturn( 10 );
        League_Test_Factory::set_property( $league, 'is_championship', false );

        $this->league_repository->expects( $this->once() )->method( 'find_by_id' )->with( 1 )->willReturn( $league );

        $this->result_service->expects( $this->once() )->method( 'apply_to_fixture' )->with( $fixture, $result, 'Y' );

        $this->finalization_service->expects( $this->once() )->method( 'finalize' )
            ->with( $fixture, $league, $result, true )
            ->willReturn( [ Fixture_Update_Status::TABLE_UPDATED ] );

        $response = $this->manager->update_result( $fixture, $result, 'Y' );

        $this->assertContains( Fixture_Update_Status::SAVED, $response->outcomes );
        $this->assertContains( Fixture_Update_Status::TABLE_UPDATED, $response->outcomes );
    }

    public function test_update_result_triggers_championship_progression(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );
        $fixture->method( 'get_confirmed' )->willReturn( 'Y' );

        $result = $this->createMock( Result::class );

        $league = $this->createMock( League::class );
        $league->method( 'get_id' )->willReturn( 1 );
        $league->method( 'get_name' )->willReturn( 'Test Championship' );
        $league->method( 'get_event_id' )->willReturn( 10 );
        League_Test_Factory::set_property( $league, 'is_championship', true );

        $this->league_repository->expects( $this->once() )->method( 'find_by_id' )->with( 1 )->willReturn( $league );

        $this->result_service->expects( $this->once() )->method( 'apply_to_fixture' )->with( $fixture, $result, 'Y' );

        $this->finalization_service->expects( $this->once() )->method( 'finalize' )
            ->with( $fixture, $league, $result, true )
            ->willReturn( [ Fixture_Update_Status::PROGRESSED ] );

        $response = $this->manager->update_result( $fixture, $result, 'Y' );

        $this->assertContains( Fixture_Update_Status::SAVED, $response->outcomes );
        $this->assertContains( Fixture_Update_Status::PROGRESSED, $response->outcomes );
    }

    public function test_handle_fixture_result_update_assigns_home_captain(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );
        $fixture->method( 'get_home_approver' )->willReturn( null );

        $league = $this->createStub( League::class );
        $this->league_service->method( 'get_league' )->willReturn( $league );

        $this->permission_service->method( 'is_update_allowed' )->willReturn(
            (object) [
                'user_can_update' => true,
                'user_team'       => 'home',
                'user_type'       => 'admin',
            ]
        );

        // The global function get_current_user_id from wp-stubs.php returns 1
        $fixture->expects( $this->once() )->method( 'set_home_approver' )->with( '1' );

        $request = new Fixture_Result_Update_Request( fixture_id: 1, sets: [], match_status: 'played', confirmed: 'N' );

        $this->score_validator->method( 'get_err_msgs' )->willReturn( [] );

        $this->manager->handle_fixture_result_update( $fixture, $request );
    }

    public function test_confirm_result_supplies_site_local_confirmation_timestamp(): void {
        $GLOBALS['racketmanager_test_current_time'] = '2026-11-17 10:30:00';
        try {
            $fixture = $this->createMock( Fixture::class );
            $fixture->method( 'get_id' )->willReturn( 100 );
            $fixture->method( 'get_confirmed' )->willReturn( 'Y' );
            $fixture->expects( $this->once() )->method( 'confirm_result' )->with( 'Y', '2026-11-17 10:30:00' );

            $this->result_reporting_service->method( 'report_result' )->willReturn( (object) [ 'some' => 'data' ] );

            $this->manager->confirm_result( $fixture, 'admin' );
        } finally {
            unset( $GLOBALS['racketmanager_test_current_time'] );
        }
    }

    public function test_confirm_result_manages_results_report(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 100 );
        $fixture->method( 'get_confirmed' )->willReturn( 'Y' );

        $this->fixture_maintenance_service->expects( $this->once() )->method( 'delete_result_report' )->with( 100 );

        $this->result_reporting_service->expects( $this->once() )->method( 'report_result' )->with( $fixture )->willReturn( (object) [ 'some' => 'data' ] );

        $this->fixture_maintenance_service->expects( $this->once() )->method( 'save_result_report' )->with( 100, (object) [ 'some' => 'data' ] );

        $this->manager->confirm_result( $fixture, 'admin' );
    }

    protected function setUp(): void {
        $this->fixture_repository         = $this->createMock( Fixture_Repository_Interface::class );
        $this->results_report_repository  = $this->createMock( Results_Report_Repository_Interface::class );
        $this->rubber_repository          = $this->createMock( Rubber_Repository_Interface::class );
        $this->league_repository          = $this->createMock( League_Repository_Interface::class );
        $this->team_repository            = $this->createStub( Team_Repository_Interface::class );
        $this->league_team_repository     = $this->createStub( League_Team_Repository_Interface::class );
        $this->results_checker_repository = $this->createStub( Results_Checker_Repository_Interface::class );

        $this->league_service              = $this->createMock( League_Service::class );
        $this->result_reporting_service    = $this->createMock( Result_Reporting_Service::class );
        $this->permission_service          = $this->createMock( Fixture_Permission_Service::class );
        $this->permission_service->method( 'can_player_enter_result' )->willReturn( Result_Entry_Permission::permitted() );
        $this->score_validator             = $this->createMock( Score_Validation_Service::class );
        $this->result_service              = $this->createMock( Result_Service::class );
        $this->progression_service         = $this->createMock( Knockout_Progression_Service::class );
        $this->finalization_service        = $this->createMock( Fixture_Finalization_Service::class );
        $this->fixture_maintenance_service = $this->createMock( Fixture_Maintenance_Service::class );
        $this->settings_service            = $this->createStub( Settings_Service::class );
        $this->registration_service        = $this->createStub( Registration_Service::class );
        $this->player_validator            = $this->createStub( Player_Validation_Service::class );
        $this->event_dispatcher        = $this->createStub( Domain_Event_Dispatcher_Interface::class );
        $this->rubber_manager              = $this->createMock( Rubber_Result_Manager::class );
        $this->standings_service           = $this->createMock( \Racketmanager\Application\League\Ports\Standings_Service_Interface::class );

        $this->manager = $this->create_manager();
    }

    private function create_manager( array $overrides = [] ): Fixture_Result_Manager {
        $defaults = [
            'result_reporting_service'   => $this->result_reporting_service,
            'result_service'             => $this->result_service,
            'progression_service'        => $this->progression_service,
            'finalization_service'       => $this->finalization_service,
            'league_service'             => $this->league_service,
            'score_validator'            => $this->score_validator,
            'settings_service'           => $this->settings_service,
            'registration_service'       => $this->registration_service,
            'player_validator'           => $this->player_validator,
            'event_dispatcher'        => $this->event_dispatcher,
            'team_repository'            => $this->team_repository,
            'league_team_repository'     => $this->league_team_repository,
            'league_repository'          => $this->league_repository,
            'rubber_repository'          => $this->rubber_repository,
            'results_checker_repository' => $this->results_checker_repository,
            'fixture_repository'         => $this->fixture_repository,
            'rubber_manager'             => $this->rubber_manager,
            'permission_service'         => $this->permission_service,
            'standings_service'          => $this->standings_service,
            'fixture_maintenance_service' => $this->fixture_maintenance_service,
        ];
        $args = array_merge( $defaults, $overrides );

        return new Fixture_Result_Manager(
            result_reporting_service: $args['result_reporting_service'],
            result_service: $args['result_service'],
            progression_service: $args['progression_service'],
            finalization_service: $args['finalization_service'],
            league_service: $args['league_service'],
            score_validator: $args['score_validator'],
            settings_service: $args['settings_service'],
            registration_service: $args['registration_service'],
            player_validator: $args['player_validator'],
            event_dispatcher: $args['event_dispatcher'],
            team_repository: $args['team_repository'],
            league_team_repository: $args['league_team_repository'],
            league_repository: $args['league_repository'],
            rubber_repository: $args['rubber_repository'],
            results_checker_repository: $args['results_checker_repository'],
            fixture_repository: $args['fixture_repository'],
            rubber_manager: $args['rubber_manager'],
            permission_service: $args['permission_service'],
            standings_service: $args['standings_service'],
            fixture_maintenance_service: $args['fixture_maintenance_service'],
            clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );
    }

    public function test_construct_happy_path_with_all_injected_services(): void {
        $manager = $this->create_manager();
        $this->assertInstanceOf( Fixture_Result_Manager::class, $manager );
        $this->assertSame( $this->fixture_maintenance_service, $manager->get_fixture_maintenance_service() );
    }

    public function test_construct_has_no_bag_parameters(): void {
        $reflection = new \ReflectionClass( Fixture_Result_Manager::class );
        $constructor = $reflection->getConstructor();
        $this->assertNotNull( $constructor );
        foreach ( $constructor->getParameters() as $param ) {
            $type = $param->getType();
            $type_name = $type instanceof \ReflectionNamedType ? $type->getName() : '';
            $this->assertNotSame( 'Racketmanager\Repositories\Interfaces\Repository_Provider_Interface', $type_name );
            $this->assertNotSame( 'Racketmanager\Services\Fixture\Service_Provider', $type_name );
        }
    }

    public function test_set_fixture_maintenance_service_sets_instance(): void {
        $manager = $this->create_manager( [ 'fixture_maintenance_service' => null ] );
        $this->assertNull( $manager->get_fixture_maintenance_service() );

        $maintenance_service = $this->createMock( Fixture_Maintenance_Service::class );
        $manager->set_fixture_maintenance_service( $maintenance_service );

        $this->assertSame( $maintenance_service, $manager->get_fixture_maintenance_service() );

        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_confirmed' )->willReturn( 'Y' );

        $report_data = (object) [ 'data' => true ];
        $this->result_reporting_service->expects( $this->once() )->method( 'report_result' )->with( $fixture )->willReturn( $report_data );

        $maintenance_service->expects( $this->once() )->method( 'delete_result_report' )->with( 123 );
        $maintenance_service->expects( $this->once() )->method( 'save_result_report' )->with( 123, $report_data );

        $manager->confirm_result( $fixture, 'admin' );
    }

    public function test_confirm_result_throws_when_maintenance_service_not_set(): void {
        $manager = $this->create_manager( [ 'fixture_maintenance_service' => null ] );

        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_confirmed' )->willReturn( 'Y' );

        $this->expectException( LogicException::class );
        $this->expectExceptionMessageIsOrContains( 'Fixture_Maintenance_Service has not been set.' );

        $manager->confirm_result( $fixture, 'admin' );
    }

    public static function batch_result_cases(): array {
        return [
            'confirmed league' => [ 'Y', false ],
            'pending league' => [ 'N', false ],
            'confirmed final' => [ 'Y', 'Final' ],
            'pending final' => [ 'N', 'Final' ],
        ];
    }

    #[DataProvider( 'batch_result_cases' )]
    public function test_batch_results_refresh_standings_only_for_non_finals( string $confirmed, false|string $final ): void { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.finalFound
        $fixture = Fixture_Factory::from_array( [ 'id' => 70, 'home_team' => '10', 'away_team' => '20', 'status' => 1 ] );
        $repository = $this->createMock( Fixture_Repository_Interface::class );
        $repository->expects( $this->exactly( 2 ) )->method( 'find_by_id' )->willReturnMap( [ [ 70, $fixture ], [ 71, null ] ] );
        $standings = $this->createMock( Standings_Service::class );
        $league = League_Test_Factory::from_object( (object) [ 'title' => 'Division 1' ] );
        $standings->expects( $final ? $this->never() : $this->once() )->method( 'update_standings' )->with( $league, '2026' );
        $manager = $this->getMockBuilder( Fixture_Result_Manager::class )
            ->setConstructorArgs(
                [
                    $this->result_reporting_service,
                    $this->result_service,
                    $this->progression_service,
                    $this->finalization_service,
                    $this->league_service,
                    $this->score_validator,
                    $this->settings_service,
                    $this->registration_service,
                    $this->player_validator,
                    $this->event_dispatcher,
                    $this->team_repository,
                    $this->league_team_repository,
                    $this->league_repository,
                    $this->rubber_repository,
                    $this->results_checker_repository,
                    $repository,
                    $this->rubber_manager,
                    $this->permission_service,
                    $standings,
                    new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' ),
                    $this->fixture_maintenance_service,
                ]
            )
            ->onlyMethods( [ 'confirm_result', 'update_result' ] )->getMock();
        $expected_result = $this->callback(
            static fn( Result $result ): bool =>
            3.0 === $result->get_home_points() && 1.0 === $result->get_away_points()
            && 'score entered' === $result->get_custom()['notes']
        );
        if ( 'Y' === $confirmed ) {
            $manager->expects( $this->once() )->method( 'confirm_result' )->with( $fixture, '', null, $expected_result );
            $manager->expects( $this->never() )->method( 'update_result' );
        } else {
            $manager->expects( $this->once() )->method( 'update_result' )->with( $fixture, $expected_result, 'N' );
            $manager->expects( $this->never() )->method( 'confirm_result' );
        }

        $this->assertSame( 1, $manager->update_match_results( $league, [ 70, 71 ], [ 70 => '3' ], [ 70 => '1' ], [ 70 => [ 'notes' => 'score entered' ] ], '2026', $final, $confirmed ) );
    }

    public function test_empty_batch_does_not_require_standings_or_query_repository(): void {
        $league = League_Test_Factory::from_object( (object) [ 'title' => 'Division 1' ] );
        $this->fixture_repository->expects( $this->never() )->method( 'find_by_id' );
        $this->standings_service->expects( $this->never() )->method( 'update_standings' );

        $this->assertSame( 0, $this->manager->update_match_results( $league, [], [], [], [], '2026' ) );
    }

    public function test_batch_results_uses_injected_fixture_repository_and_updates_standings(): void {
        $fixture = Fixture_Factory::from_array( [ 'id' => 70, 'home_team' => '10', 'away_team' => '20', 'status' => 1 ] );
        $this->fixture_repository->expects( $this->once() )->method( 'find_by_id' )->with( 70 )->willReturn( $fixture );
        $league = League_Test_Factory::from_object( (object) [ 'title' => 'Division 1' ] );

        $this->standings_service->expects( $this->once() )->method( 'update_standings' )->with( $league, '2026' );

        $manager = $this->getMockBuilder( Fixture_Result_Manager::class )
            ->setConstructorArgs(
                [
                    $this->result_reporting_service,
                    $this->result_service,
                    $this->progression_service,
                    $this->finalization_service,
                    $this->league_service,
                    $this->score_validator,
                    $this->settings_service,
                    $this->registration_service,
                    $this->player_validator,
                    $this->event_dispatcher,
                    $this->team_repository,
                    $this->league_team_repository,
                    $this->league_repository,
                    $this->rubber_repository,
                    $this->results_checker_repository,
                    $this->fixture_repository,
                    $this->rubber_manager,
                    $this->permission_service,
                    $this->standings_service,
                    new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' ),
                    $this->fixture_maintenance_service,
                ]
            )
            ->onlyMethods( [ 'confirm_result', 'update_result' ] )->getMock();

        $manager->expects( $this->once() )->method( 'confirm_result' );

        $count = $manager->update_match_results( $league, [ 70 ], [ 70 => '3' ], [ 70 => '1' ], [ 70 => [] ], '2026', false, 'Y' );
        $this->assertSame( 1, $count );
    }

    public function test_handle_team_result_update_aborts_and_does_not_persist_when_rubber_fails_validation(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_league_id' )->willReturn( 456 );

        $league = $this->createStub( League::class );
        $this->league_service->method( 'get_league' )->willReturn( $league );

        $this->permission_service->method( 'is_update_allowed' )->willReturn(
            (object) [
                'user_can_update' => true,
                'user_team'       => 'home',
                'user_type'       => 'admin',
            ]
        );

        $request = new Team_Result_Update_Request(
            match_id: 123,
            match_status: 'played',
            rubber_statuses: [ 'none', 'none' ],
            rubber_ids: [ 10, 20 ],
            rubber_types: [ 'S', 'S' ],
            players: [
                1 => [ 'home' => [ 1 => 101 ], 'away' => [ 1 => 201 ] ],
                2 => [ 'home' => [ 1 => 102 ], 'away' => [ 1 => 202 ] ],
            ],
            sets: [
                1 => [ [ 'home' => 6, 'away' => 4 ] ],
                2 => [ [ 'home' => 3, 'away' => 6 ] ],
            ]
        );

        $valid_result = new Rubber_Update_Result(
            rubber_id: 10,
            home_points: 2.0,
            away_points: 0.0,
            winner_id: 1,
            players: [ 'home' => [ 1 => 101 ], 'away' => [ 1 => 201 ] ],
            sets: [ [ 'home' => 6, 'away' => 4 ] ],
            status: 1,
            custom: [],
            stats: []
        );

        // Rubber 1 succeeds, rubber 2 throws validation exception
        $this->rubber_manager->expects( $this->exactly( 2 ) )
            ->method( 'handle_rubber_update' )
            ->willReturnCallback(
                function ( $fix, $req ) use ( $valid_result ) {
                    if ( 10 === $req->rubber_id ) {
                          return $valid_result;
                    }
                    throw new Fixture_Validation_Exception( [ 'Invalid set score on rubber 2' ], [ 'set_2_1' ] );
                }
            );

        // Absolute requirement: zero persistence calls when any rubber fails validation
        $this->result_service->expects( $this->never() )->method( 'apply_to_fixture' );
        $this->fixture_repository->expects( $this->never() )->method( 'save' );
        $this->fixture_repository->expects( $this->never() )->method( 'save_with_rubbers' );
        $this->rubber_repository->expects( $this->never() )->method( 'save' );
        $this->rubber_repository->expects( $this->never() )->method( 'save_players' );

        $response = $this->manager->handle_team_result_update( $fixture, $request );

        $this->assertSame( 400, $response->status );
        $this->assertContains( 'Invalid set score on rubber 2', $response->err_msgs );
        $this->assertContains( 'set_2_1', $response->err_flds );
    }

    public function test_handle_team_result_update_records_dirty_rubber_when_fixture_collection_is_null(): void {
        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'        => 123,
                'league_id' => 456,
                'home_team' => 11,
                'away_team' => 12,
            ]
        );
        $this->assertNull( $fixture->rubbers );

        $league = League_Test_Factory::from_object(
            (object) [
                'id'          => 456,
                'title'       => 'Division 1',
                'num_rubbers' => 1,
            ]
        );
        $this->league_service->method( 'get_league' )->willReturn( $league );

        $this->permission_service->method( 'is_update_allowed' )->willReturn(
            (object) [
                'user_can_update' => true,
                'user_team'       => 'home',
                'user_type'       => 'admin',
            ]
        );

        $rubber = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $this->rubber_manager->method( 'handle_rubber_update' )
            ->willReturnCallback(
                static function ( Fixture $fix ) use ( $rubber ) {
                    $fix->record_rubber_result( $rubber, 2.0, 0.0, 11, 12, 0, [], [] );
                    return new Rubber_Update_Result(
                        rubber_id: 10,
                        home_points: 2.0,
                        away_points: 0.0,
                        winner_id: 11,
                        players: [],
                        sets: [],
                        status: 1,
                        custom: [],
                        stats: []
                    );
                }
            );

        $this->result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->with(
                $this->callback(
                    static function ( Fixture $fix ) use ( $rubber ): bool {
                        $dirty = $fix->get_dirty_rubbers();
                        return [] === $fix->get_rubbers()
                            && 1 === count( $dirty )
                            && $rubber === $dirty[0];
                    }
                )
            );

        $request = new Team_Result_Update_Request(
            match_id: 123,
            match_status: 'played',
            rubber_statuses: [ 'none' ],
            rubber_ids: [ 10 ],
            rubber_types: [ 'S' ],
            players: [
                1 => [ 'home' => [ 1 => 101 ], 'away' => [ 1 => 201 ] ],
            ],
            sets: [
                1 => [ [ 'home' => 6, 'away' => 4 ] ],
            ]
        );

        $response = $this->manager->handle_team_result_update( $fixture, $request );

        $this->assertFalse( $response->error );
        $this->assertSame( 'success', $response->status );
    }

    public function test_handle_team_result_update_returns_error_and_skips_notifications_when_save_fails(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_league_id' )->willReturn( 456 );
        $fixture->method( 'get_home_team' )->willReturn( '11' );
        $fixture->method( 'get_away_team' )->willReturn( '12' );

        $league = League_Test_Factory::from_object(
            (object) [
                'id'          => 456,
                'title'       => 'Division 1',
                'num_rubbers' => 1,
            ]
        );
        $this->league_service->method( 'get_league' )->willReturn( $league );

        $this->permission_service->method( 'is_update_allowed' )->willReturn(
            (object) [
                'user_can_update' => true,
                'user_team'       => 'home',
                'user_type'       => 'admin',
            ]
        );

        $this->rubber_manager->method( 'handle_rubber_update' )
            ->willReturn(
                new Rubber_Update_Result(
                    rubber_id: 10,
                    home_points: 2.0,
                    away_points: 0.0,
                    winner_id: 11,
                    players: [],
                    sets: [],
                    status: 1,
                    custom: [],
                    stats: []
                )
            );

        $this->result_service->method( 'apply_to_fixture' )
            ->willThrowException( new Database_Operation_Exception( 'Unable to save result' ) );
        $this->finalization_service->expects( $this->never() )->method( 'finalize' );

        $notification = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $notification->expects( $this->never() )->method( 'dispatch' );
        $this->manager = $this->create_manager( [ 'event_dispatcher' => $notification ] );

        $request = new Team_Result_Update_Request(
            match_id: 123,
            match_status: 'played',
            rubber_statuses: [ 'none' ],
            rubber_ids: [ 10 ],
            rubber_types: [ 'S' ],
            players: [
                1 => [ 'home' => [ 1 => 101 ], 'away' => [ 1 => 201 ] ],
            ],
            sets: [
                1 => [ [ 'home' => 6, 'away' => 4 ] ],
            ]
        );

        $response = $this->manager->handle_team_result_update( $fixture, $request );

        $this->assertTrue( $response->error );
        $this->assertSame( 500, $response->status );
        $this->assertSame( 'Unable to save result', $response->msg );
    }

    public function test_update_result_does_not_finalize_when_save_fails(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );
        $result  = $this->createMock( Result::class );

        $this->result_service->method( 'apply_to_fixture' )
            ->willThrowException( new Database_Operation_Exception( 'Unable to save result' ) );
        $this->finalization_service->expects( $this->never() )->method( 'finalize' );
        $this->league_repository->expects( $this->never() )->method( 'find_by_id' );

        $this->expectException( Database_Operation_Exception::class );
        $this->manager->update_result( $fixture, $result, 'Y' );
    }

    public function test_handle_team_result_confirmation_returns_error_and_skips_notifications_when_save_fails(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 123 );
        $fixture->method( 'get_league_id' )->willReturn( 456 );
        $fixture->method( 'get_home_points' )->willReturn( '3' );
        $fixture->method( 'get_away_points' )->willReturn( '1' );
        $fixture->method( 'get_status' )->willReturn( 1 );
        $fixture->method( 'get_custom' )->willReturn( [] );

        $league = League_Test_Factory::from_object(
            (object) [
                'id'               => 456,
                'title'            => 'Division 1',
                'competition_type' => 'league',
            ]
        );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->settings_service->method( 'get_option' )->willReturn( 'manual' );

        $this->result_service->method( 'apply_to_fixture' )
            ->willThrowException( new Database_Operation_Exception( 'Unable to save confirmation' ) );

        $notification = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $notification->expects( $this->never() )->method( 'dispatch' );
        $this->manager = $this->create_manager( [ 'event_dispatcher' => $notification ] );

        $request = new Team_Result_Confirmation_Request(
            match_id: 123,
            result_confirm: 'A',
            confirm_comments: 'Good match',
            result_home: true
        );

        $response = $this->manager->handle_team_result_confirmation( $fixture, $request );

        $this->assertTrue( $response->error );
        $this->assertSame( 500, $response->status );
        $this->assertSame( 'Unable to save confirmation', $response->msg );
    }

    public function test_update_match_results_stops_on_failure_and_updates_standings_for_prior_successes(): void {
        $fixture1 = Fixture_Factory::from_object( (object) [ 'id' => 70, 'home_team' => '1', 'away_team' => '2' ] );
        $fixture2 = Fixture_Factory::from_object( (object) [ 'id' => 71, 'home_team' => '3', 'away_team' => '4' ] );
        $fixture3 = Fixture_Factory::from_object( (object) [ 'id' => 72, 'home_team' => '5', 'away_team' => '6' ] );

        $repo = $this->createMock( Fixture_Repository_Interface::class );
        $repo->method( 'find_by_id' )->willReturnMap(
            [
                [ 70, $fixture1 ],
                [ 71, $fixture2 ],
                [ 72, $fixture3 ],
            ]
        );

        $standings = $this->createMock( Standings_Service::class );
        $standings->expects( $this->once() )->method( 'update_standings' );

        $manager = $this->getMockBuilder( Fixture_Result_Manager::class )
            ->setConstructorArgs(
                [
                    $this->result_reporting_service,
                    $this->result_service,
                    $this->progression_service,
                    $this->finalization_service,
                    $this->league_service,
                    $this->score_validator,
                    $this->settings_service,
                    $this->registration_service,
                    $this->player_validator,
                    $this->event_dispatcher,
                    $this->team_repository,
                    $this->league_team_repository,
                    $this->league_repository,
                    $this->rubber_repository,
                    $this->results_checker_repository,
                    $repo,
                    $this->rubber_manager,
                    $this->permission_service,
                    $standings,
                    new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' ),
                    $this->fixture_maintenance_service,
                ]
            )
            ->onlyMethods( [ 'confirm_result', 'update_result' ] )->getMock();

        $manager->expects( $this->exactly( 2 ) )
            ->method( 'confirm_result' )
            ->willReturnCallback(
                function ( $fixture ) {
                    if ( 70 === $fixture->get_id() ) {
                          return new Fixture_Update_Response( [ Fixture_Update_Status::SAVED ] );
                    }
                    throw new Database_Operation_Exception( 'DB write failed for fixture 71' );
                }
            );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 1, 'title' => 'Division 1' ] );

        $this->expectException( Database_Operation_Exception::class );
        $this->expectExceptionMessage( 'DB write failed for fixture 71' );

        $manager->update_match_results(
            $league,
            [ 70, 71, 72 ],
            [ 70 => '3', 71 => '3', 72 => '3' ],
            [ 70 => '1', 71 => '1', 72 => '1' ],
            [],
            '2026',
            false,
            'Y'
        );
    }

    public function test_injected_dependencies_are_typed_as_interfaces(): void {
        $reflection  = new \ReflectionClass( Fixture_Result_Manager::class );
        $constructor = $reflection->getConstructor();
        $this->assertNotNull( $constructor );

        $params = [];
        foreach ( $constructor->getParameters() as $param ) {
            $type = $param->getType();
            if ( $type instanceof \ReflectionNamedType ) {
                $params[ $param->getName() ] = $type->getName();
            }
        }

        $this->assertSame( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class, $params['league_repository'] ?? null );
        $this->assertSame( \Racketmanager\Application\League\Ports\League_Service_Interface::class, $params['league_service'] ?? null );
        $this->assertSame( \Racketmanager\Application\League\Ports\Standings_Service_Interface::class, $params['standings_service'] ?? null );
        $this->assertSame( \Racketmanager\Application\Ports\Settings_Service_Interface::class, $params['settings_service'] ?? null );
        $this->assertSame( \Racketmanager\Application\Player\Ports\Registration_Service_Interface::class, $params['registration_service'] ?? null );
        $this->assertSame( \Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface::class, $params['permission_service'] ?? null );
    }

    public function test_reset_result_uses_injected_standings_service_interface(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_season' )->willReturn( '2026' );
        $fixture->method( 'get_id' )->willReturn( 55 );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 10, 'title' => 'Division 1' ] );
        $this->league_service->expects( $this->once() )->method( 'get_league' )->with( 10 )->willReturn( $league );

        $this->standings_service->expects( $this->once() )->method( 'update_standings' )->with( $league, '2026' );

        $this->rubber_repository->expects( $this->once() )->method( 'find_by_fixture_id' )->with( 55 )->willReturn( [] );

        $response = $this->manager->reset_result( $fixture );

        $this->assertSame( 55, $response->fixture_id );
        $this->assertSame( \Racketmanager\Domain\Enums\Fixture_Reset_Status::SUCCESS_DIVISION_RESET, $response->status );
    }

    public function test_update_result_uses_injected_league_repository_and_finalizes(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 20 );
        $fixture->method( 'get_confirmed' )->willReturn( 'Y' );
        $result = $this->createMock( Result::class );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 20, 'title' => 'Division 2' ] );
        $this->league_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 20 )
            ->willReturn( $league );

        $this->result_service->expects( $this->once() )->method( 'apply_to_fixture' )->with( $fixture, $result, 'Y' );
        $this->finalization_service->expects( $this->once() )
            ->method( 'finalize' )
            ->with( $fixture, $league, $result, true )
            ->willReturn( [ Fixture_Update_Status::TABLE_UPDATED ] );

        $response = $this->manager->update_result( $fixture, $result, 'Y' );
        $this->assertContains( Fixture_Update_Status::SAVED, $response->outcomes );
        $this->assertContains( Fixture_Update_Status::TABLE_UPDATED, $response->outcomes );
    }

    public static function persisted_confirmation_cases(): array {
        return [
            'admin promotion P to Y'   => [ null, 'P', 'Y', true ],
            'already confirmed resave' => [ 'Y', null, 'Y', true ],
            'pending stays pending'    => [ null, 'P', 'P', false ],
            'reset to null'            => [ 'Y', null, null, false ],
        ];
    }

    #[DataProvider( 'persisted_confirmation_cases' )]
    public function test_update_result_finalizes_based_on_persisted_confirmed_status( ?string $initial, ?string $requested, ?string $persisted, bool $should_finalize ): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 300, 'league_id' => 30, 'home_team' => '1', 'away_team' => '2', 'confirmed' => $initial ] );
        $fixture->set_confirmed( $initial );
        $result  = $this->createMock( Result::class );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 30, 'title' => 'Division 3' ] );
        $this->league_repository->expects( $this->once() )->method( 'find_by_id' )->with( 30 )->willReturn( $league );

        $this->result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->with( $fixture, $result, $requested )
            ->willReturnCallback(
                static function ( Fixture $fix ) use ( $persisted ): void {
                    $fix->set_confirmed( $persisted );
                }
            );

        if ( $should_finalize ) {
            $this->finalization_service->expects( $this->once() )
                ->method( 'finalize' )
                ->with( $fixture, $league, $result, true )
                ->willReturn( [ Fixture_Update_Status::TABLE_UPDATED ] );
        } else {
            $this->finalization_service->expects( $this->never() )->method( 'finalize' );
        }

        $response = $this->manager->update_result( $fixture, $result, $requested );

        $this->assertSame( $persisted, $fixture->get_confirmed() );
        $this->assertContains( Fixture_Update_Status::SAVED, $response->outcomes );
        if ( $should_finalize ) {
            $this->assertContains( Fixture_Update_Status::TABLE_UPDATED, $response->outcomes );
        } else {
            $this->assertNotContains( Fixture_Update_Status::TABLE_UPDATED, $response->outcomes );
        }
    }

    public function test_handle_team_result_update_resolves_league_via_injected_league_service_and_repository(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 101 );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_home_team' )->willReturn( '1' );
        $fixture->method( 'get_away_team' )->willReturn( '2' );
        $fixture->method( 'get_confirmed' )->willReturn( 'P' );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 10, 'title' => 'Division 1' ] );
        $this->league_service->expects( $this->once() )->method( 'get_league' )->with( 10 )->willReturn( $league );

        $this->permission_service->method( 'is_update_allowed' )->willReturn(
            (object) [
                'user_can_update' => true,
                'user_team'       => 'home',
            ]
        );

        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [] );

        $request = new Team_Result_Update_Request(
            match_id: 101,
            match_status: 'completed',
            rubber_statuses: [],
            rubber_ids: [],
            rubber_types: [],
            players: [],
            sets: []
        );

        $this->result_service->expects( $this->once() )->method( 'apply_to_fixture' );
        $this->league_repository->expects( $this->once() )->method( 'find_by_id' )->with( 10 )->willReturn( $league );

        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( $this->once() )->method( 'dispatch' )->with(
            $this->callback(
                fn( $e ) => $e instanceof \Racketmanager\Domain\Fixture\Events\Fixture_Result_Notification_Requested_Event && 101 === $e->fixture_id && 'P' === $e->status && 'Result saved' === $e->message && '' === $e->actioned_by
            )
        );
        $this->manager = $this->create_manager( [ 'event_dispatcher' => $dispatcher ] );

        $response = $this->manager->handle_team_result_update( $fixture, $request );
        $this->assertInstanceOf( \Racketmanager\Domain\DTO\Fixture\Team_Result_Response::class, $response );
    }

    public static function team_form_status_cases(): array {
        return [
            'share'            => [ 'share', 3, 'share', 'true' ],
            'walkover home'    => [ 'walkover_player1', 1, 'walkover', 'home' ],
            'walkover away'    => [ 'walkover_player2', 1, 'walkover', 'away' ],
            'retired home'     => [ 'retired_player1', 2, 'retired', 'home' ],
            'retired away'     => [ 'retired_player2', 2, 'retired', 'away' ],
            'abandoned'        => [ 'abandoned', 6, 'abandoned', 'true' ],
            'cancelled'        => [ 'cancelled', 8, 'cancelled', 'true' ],
            'unknown'          => [ 'bogus', 0, null, null ],
            'empty'            => [ '', 0, null, null ],
        ];
    }

    #[DataProvider( 'team_form_status_cases' )]
    public function test_handle_team_result_update_stores_numeric_status_and_flags( string $form, int $expected_status, ?string $flag, ?string $flag_value ): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 501, 'league_id' => 50, 'home_team' => '1', 'away_team' => '2' ] );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 5' ] );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => true, 'user_team' => 'home' ] );
        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [] );

        $captured = null;
        $this->result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->willReturnCallback(
                static function ( Fixture $fix, Result $result ) use ( &$captured ): void {
                    $captured = $result;
                }
            );

        $request = new Team_Result_Update_Request(
            match_id: 501,
            match_status: $form,
            rubber_statuses: [],
            rubber_ids: [],
            rubber_types: [],
            players: [],
            sets: []
        );
        $this->manager->handle_team_result_update( $fixture, $request );

        $this->assertInstanceOf( Result::class, $captured );
        $this->assertSame( $expected_status, (int) $captured->get_status() );
        if ( null !== $flag ) {
            $this->assertSame( $flag_value, $captured->get_custom()[ $flag ] ?? null );
        } else {
            foreach ( [ 'share', 'walkover', 'retired', 'abandoned', 'cancelled' ] as $key ) {
                $this->assertArrayNotHasKey( $key, $captured->get_custom() );
            }
        }
    }

    public function test_team_finalize_uses_typed_share_over_contradictory_raw_status(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 501, 'league_id' => 50, 'home_team' => '1', 'away_team' => '2' ] );
        $league  = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 5' ] );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => true, 'user_team' => 'home' ] );
        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [] );

        $captured = null;
        $this->result_service->expects( $this->once() )->method( 'apply_to_fixture' )
            ->willReturnCallback(
                static function ( Fixture $fix, Result $result ) use ( &$captured ): void {
                    $captured = $result;
                }
            );

        $request = new Team_Result_Update_Request(
            match_id: 501,
            match_status: 'played',
            rubber_statuses: [],
            rubber_ids: [],
            rubber_types: [],
            players: [],
            sets: [],
            match_result_status: Fixture_Result_Status::from_form_value( 'share' )
        );
        $this->manager->handle_team_result_update( $fixture, $request );

        $this->assertInstanceOf( Result::class, $captured );
        $this->assertSame( Fixture_Status::SHARED->value, $captured->get_status() );
        $this->assertSame( 'true', $captured->get_custom()['share'] ?? null );
    }

    public static function rubber_shared_status_cases(): array {
        return [
            'numeric' => [ '3' ],
            'text'    => [ 'share' ],
        ];
    }

    #[DataProvider( 'rubber_shared_status_cases' )]
    public function test_team_update_passes_typed_shared_rubber_status_with_legacy_text( string $form ): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 501, 'league_id' => 50, 'home_team' => '1', 'away_team' => '2' ] );
        $league  = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 5' ] );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => true, 'user_team' => 'home' ] );
        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [] );

        $received = null;
        $this->rubber_manager->expects( $this->once() )->method( 'handle_rubber_update' )
            ->willReturnCallback(
                static function ( Fixture $fix, \Racketmanager\Domain\DTO\Rubber\Rubber_Update_Request $request ) use ( &$received ): Rubber_Update_Result {
                    $received = $request;
                    return new Rubber_Update_Result(
                        rubber_id: $request->rubber_id,
                        home_points: 0.0,
                        away_points: 0.0,
                        winner_id: null,
                        players: [],
                        sets: [],
                        status: 3,
                        custom: [ 'share' => 'true' ],
                        stats: []
                    );
                }
            );

        $request = new Team_Result_Update_Request(
            match_id: 501,
            match_status: 'played',
            rubber_statuses: [ 1 => $form ],
            rubber_ids: [ 1 => 10 ],
            rubber_types: [ 1 => 'S' ],
            players: [],
            sets: []
        );
        $response = $this->manager->handle_team_result_update( $fixture, $request );

        $this->assertFalse( $response->error );
        $this->assertNotNull( $received );
        $this->assertSame( 10, $received->rubber_id );
        $this->assertSame( 3, $received->result_status->code() );
        $this->assertTrue( $received->result_status->is_shared() );
        $this->assertSame( 'share', $received->rubber_status );
    }

    public static function stale_flag_cases(): array {
        return [
            'share to complete'  => [ '', 0, [] ],
            'share to walkover'  => [ 'walkover_player2', 1, [ 'walkover' ] ],
        ];
    }

    #[DataProvider( 'stale_flag_cases' )]
    public function test_handle_team_result_update_clears_stale_flags( string $form, int $expected_status, array $expected_flags ): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 501, 'league_id' => 50, 'home_team' => '1', 'away_team' => '2' ] );
        $fixture->set_custom( [ 'share' => 'true', 'walkover' => 'home', 'keep' => 'x' ] );
        $league = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 5' ] );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => true, 'user_team' => 'home' ] );
        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [] );
        $captured = null;
        $this->result_service->method( 'apply_to_fixture' )->willReturnCallback(
            static function ( Fixture $fix, Result $result ) use ( &$captured ): void {
                $captured = $result;
            }
        );
        $request = new Team_Result_Update_Request( match_id: 501, match_status: $form, rubber_statuses: [], rubber_ids: [], rubber_types: [], players: [], sets: [] );
        $this->manager->handle_team_result_update( $fixture, $request );

        $this->assertSame( $expected_status, (int) $captured->get_status() );
        $custom = $captured->get_custom();
        $this->assertSame( 'x', $custom['keep'] ?? null );
        foreach ( [ 'share', 'walkover', 'retired' ] as $key ) {
            if ( in_array( $key, $expected_flags, true ) ) {
                $this->assertArrayHasKey( $key, $custom );
            } else {
                $this->assertArrayNotHasKey( $key, $custom );
            }
        }
        if ( 'walkover_player2' === $form ) {
            $this->assertSame( 'away', $custom['walkover'] );
        }
    }

    public function test_handle_team_result_update_awards_shared_points_and_records_draw(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 501, 'league_id' => 50, 'home_team' => '11', 'away_team' => '12' ] );
        $league  = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 5', 'num_rubbers' => 3 ] );
        $league->set_point_rule(
            wp_json_encode(
                [
                    'match_result'        => 'rubber_count',
                    'rubber_win'          => 1,
                    'rubber_draw'         => 0.5,
                    'shared_match'        => 0.5,
                    'forwalkover_match'   => 0,
                    'forwalkover_rubber'  => 0,
                ]
            )
        );
        $league->set_num_rubbers( 3 );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => true, 'user_team' => 'home' ] );
        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [] );

        $captured = null;
        $this->result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->willReturnCallback(
                static function ( Fixture $fix, Result $result ) use ( &$captured ): void {
                    $captured = $result;
                }
            );
        $request = new Team_Result_Update_Request( match_id: 501, match_status: 'share', rubber_statuses: [], rubber_ids: [], rubber_types: [], players: [], sets: [] );

        $this->manager->handle_team_result_update( $fixture, $request );

        $this->assertInstanceOf( Result::class, $captured );
        $this->assertSame( Fixture_Status::SHARED->value, $captured->get_status() );
        $this->assertSame( 'true', $captured->get_custom()['share'] ?? null );
        $this->assertSame( 1.5, $captured->get_home_points() );
        $this->assertSame( 1.5, $captured->get_away_points() );
        $this->assertSame( -1, $captured->get_winner_id() );
    }

    public function test_handle_team_result_update_clears_share_before_determining_winner(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 501, 'league_id' => 50, 'home_team' => '11', 'away_team' => '12' ] );
        $fixture->set_custom( [ 'share' => 'true', 'keep' => 'x' ] );
        $league = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 5' ] );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => true, 'user_team' => 'home' ] );
        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [] );

        $rubber = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 501 ] );
        $this->rubber_manager->method( 'handle_rubber_update' )
            ->willReturnCallback(
                static function ( Fixture $fix ) use ( $rubber ): Rubber_Update_Result {
                    $fix->record_rubber_result( $rubber, 2.0, 0.0, 11, 12, 0, [], [] );
                    return new Rubber_Update_Result(
                        rubber_id: 10,
                        home_points: 2.0,
                        away_points: 0.0,
                        winner_id: 11,
                        players: [],
                        sets: [],
                        status: 0,
                        custom: [],
                        stats: []
                    );
                }
            );

        $captured = null;
        $this->result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->willReturnCallback(
                static function ( Fixture $fix, Result $result ) use ( &$captured ): void {
                    $captured = $result;
                }
            );
        $request = new Team_Result_Update_Request(
            match_id: 501,
            match_status: '',
            rubber_statuses: [ '' ],
            rubber_ids: [ 10 ],
            rubber_types: [ 'S' ],
            players: [],
            sets: []
        );

        $this->manager->handle_team_result_update( $fixture, $request );

        $this->assertInstanceOf( Result::class, $captured );
        $this->assertSame( 0, $captured->get_status() );
        $this->assertSame( 11, $captured->get_winner_id() );
        $this->assertSame( 12, $captured->get_loser_id() );
        $this->assertArrayNotHasKey( 'share', $captured->get_custom() );
        $this->assertSame( 'x', $captured->get_custom()['keep'] ?? null );
    }

    public function test_handle_fixture_result_update_clears_prior_status_flags(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 501, 'league_id' => 50, 'home_team' => '11', 'away_team' => '12' ] );
        $fixture->set_custom( [ 'share' => 'true', 'walkover' => 'home', 'keep' => 'x' ] );
        $league = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 5' ] );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->permission_service->method( 'is_update_allowed' )->willReturn(
            (object) [
                'user_can_update' => true,
                'user_team'       => 'home',
                'user_type'       => 'admin',
            ]
        );
        $this->score_validator->method( 'get_err_msgs' )->willReturn( [] );

        $captured = null;
        $this->result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->willReturnCallback(
                static function ( Fixture $fix, Result $result ) use ( &$captured ): void {
                    $captured = $result;
                }
            );
        $request = new Fixture_Result_Update_Request( fixture_id: 501, sets: [], match_status: 'retired_player2', confirmed: 'N' );

        $this->manager->handle_fixture_result_update( $fixture, $request );

        $this->assertInstanceOf( Result::class, $captured );
        $this->assertSame( Fixture_Status::RETIRED->value, $captured->get_status() );
        $custom = $captured->get_custom();
        $this->assertSame( 'away', $custom['retired'] ?? null );
        $this->assertArrayNotHasKey( 'share', $custom );
        $this->assertArrayNotHasKey( 'walkover', $custom );
        $this->assertSame( 'x', $custom['keep'] ?? null );
        $this->assertArrayHasKey( 'sets', $custom );
    }

    public static function single_share_cases(): array {
        return [
            'numeric' => [ new Fixture_Result_Update_Request( fixture_id: 501, sets: [], match_status: '3', confirmed: 'N' ) ],
            'text'    => [ new Fixture_Result_Update_Request( fixture_id: 501, sets: [], match_status: 'share', confirmed: 'N' ) ],
            'typed'   => [ new Fixture_Result_Update_Request( fixture_id: 501, sets: [], match_status: 'ignored', confirmed: 'N', match_result_status: Fixture_Result_Status::from_form_value( 'share' ) ) ],
        ];
    }

    #[DataProvider( 'single_share_cases' )]
    public function test_handle_fixture_result_update_stores_share_code( Fixture_Result_Update_Request $request ): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 501, 'league_id' => 50, 'home_team' => '11', 'away_team' => '12' ] );
        $league  = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 5' ] );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => true, 'user_team' => 'home', 'user_type' => 'admin' ] );
        $this->score_validator->method( 'get_err_msgs' )->willReturn( [] );

        $captured = null;
        $this->result_service->expects( $this->once() )->method( 'apply_to_fixture' )
            ->willReturnCallback(
                static function ( Fixture $fix, Result $result ) use ( &$captured ): void {
                    $captured = $result;
                }
            );

        $this->manager->handle_fixture_result_update( $fixture, $request );

        $this->assertInstanceOf( Result::class, $captured );
        $this->assertSame( Fixture_Status::SHARED->value, $captured->get_status() );
    }

    public static function rubber_cancelled_cases(): array {
        return [
            'text'     => [ 'cancelled', null, true ],
            'numeric'  => [ '8', null, true ],
            'typed'    => [ 'played', Fixture_Result_Status::from_form_value( 'cancelled' ), true ],
            'negative' => [ 'played', null, false ],
        ];
    }

    #[DataProvider( 'rubber_cancelled_cases' )]
    public function test_team_update_passes_is_cancelled_to_rubber( string $match_status, ?Fixture_Result_Status $typed, bool $expected ): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 501, 'league_id' => 50, 'home_team' => '1', 'away_team' => '2' ] );
        $league  = League_Test_Factory::from_object( (object) [ 'id' => 50, 'title' => 'Division 5' ] );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => true, 'user_team' => 'home' ] );
        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [] );

        $received = null;
        $this->rubber_manager->method( 'handle_rubber_update' )
            ->willReturnCallback(
                static function ( Fixture $fix, \Racketmanager\Domain\DTO\Rubber\Rubber_Update_Request $request ) use ( &$received ): Rubber_Update_Result {
                    $received = $request;
                    return new Rubber_Update_Result( rubber_id: $request->rubber_id, home_points: 0.0, away_points: 0.0, winner_id: null, players: [], sets: [], status: 0, custom: [], stats: [] );
                }
            );

        $request = new Team_Result_Update_Request(
            match_id: 501,
            match_status: $match_status,
            rubber_statuses: [ 1 => '' ],
            rubber_ids: [ 1 => 10 ],
            rubber_types: [ 1 => 'S' ],
            players: [],
            sets: [],
            match_result_status: $typed
        );
        $this->manager->handle_team_result_update( $fixture, $request );

        $this->assertNotNull( $received );
        $this->assertSame( $expected, $received->is_cancelled );
    }

    public static function handler_persisted_status_cases(): array {
        return [
            'admin promotes reset fixture to Y' => [ 'Y', true ],
            'non-admin stays pending'           => [ 'P', false ],
        ];
    }

    #[DataProvider( 'handler_persisted_status_cases' )]
    public function test_handle_team_result_update_finalizes_and_notifies_with_persisted_status( string $persisted, bool $should_finalize ): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 401, 'league_id' => 40, 'home_team' => '1', 'away_team' => '2' ] );
        $fixture->set_confirmed( null );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 40, 'title' => 'Division 4' ] );
        $this->league_service->method( 'get_league' )->willReturn( $league );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->permission_service->method( 'is_update_allowed' )->willReturn(
            (object) [
                'user_can_update' => true,
                'user_team'       => 'home',
            ]
        );
        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [] );

        $this->result_service->expects( $this->once() )
            ->method( 'apply_to_fixture' )
            ->with( $fixture, $this->isInstanceOf( Result::class ), 'P' )
            ->willReturnCallback(
                static function ( Fixture $fix ) use ( $persisted ): void {
                    $fix->set_confirmed( $persisted );
                }
            );

        if ( $should_finalize ) {
            $this->finalization_service->expects( $this->once() )
                ->method( 'finalize' )
                ->with( $fixture, $league, $this->isInstanceOf( Result::class ), true )
                ->willReturn( [ Fixture_Update_Status::TABLE_UPDATED ] );
        } else {
            $this->finalization_service->expects( $this->never() )->method( 'finalize' );
        }

        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( $this->once() )->method( 'dispatch' )->with(
            $this->callback(
                fn( $e ) => $e instanceof \Racketmanager\Domain\Fixture\Events\Fixture_Result_Notification_Requested_Event && 401 === $e->fixture_id && $persisted === $e->status
            )
        );
        $this->manager = $this->create_manager( [ 'event_dispatcher' => $dispatcher ] );

        $request = new Team_Result_Update_Request(
            match_id: 401,
            match_status: 'completed',
            rubber_statuses: [],
            rubber_ids: [],
            rubber_types: [],
            players: [],
            sets: []
        );

        $response = $this->manager->handle_team_result_update( $fixture, $request );
        $this->assertInstanceOf( \Racketmanager\Domain\DTO\Fixture\Team_Result_Response::class, $response );
        $this->assertSame( $persisted, $fixture->get_confirmed() );
    }

    public function test_handle_team_result_confirmation_resolves_league_and_updates_standings_when_confirmed(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 102 );
        $fixture->method( 'get_league_id' )->willReturn( 10 );
        $fixture->method( 'get_home_team' )->willReturn( '1' );
        $fixture->method( 'get_away_team' )->willReturn( '2' );
        $fixture->method( 'get_confirmed' )->willReturn( 'Y' );
        $fixture->method( 'get_comments' )->willReturn( [] );

        $league = League_Test_Factory::from_object( (object) [ 'id' => 10, 'title' => 'Division 1' ] );
        $this->league_service->expects( $this->atLeastOnce() )->method( 'get_league' )->with( 10 )->willReturn( $league );
        $this->league_repository->expects( $this->once() )->method( 'find_by_id' )->with( 10 )->willReturn( $league );

        $this->finalization_service->expects( $this->once() )
            ->method( 'finalize' )
            ->with( $fixture, $league, $this->isInstanceOf( Result::class ), true )
            ->willReturn( [ Fixture_Update_Status::TABLE_UPDATED ] );

        $this->rubber_repository->method( 'find_by_fixture_id' )->willReturn( [] );

        $report_data = (object) [ 'data' => true ];
        $this->result_reporting_service->method( 'report_result' )->willReturn( $report_data );
        $this->fixture_maintenance_service->expects( $this->once() )->method( 'save_result_report' );

        $request = new Team_Result_Confirmation_Request(
            match_id: 102,
            result_confirm: 'A',
            confirm_comments: 'Confirmed match'
        );

        $settings_service = $this->createMock( Settings_Service::class );
        $settings_service->method( 'get_option' )->willReturn( 'auto' );
        $settings_service->method( 'get_all_options' )->willReturn( [] );

        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $dispatcher->expects( $this->once() )->method( 'dispatch' )->with(
            $this->callback(
                fn( $e ) => $e instanceof \Racketmanager\Domain\Fixture\Events\Fixture_Result_Notification_Requested_Event && 102 === $e->fixture_id && 'Y' === $e->status && '' === $e->actioned_by
            )
        );
        $manager = $this->create_manager( [ 'settings_service' => $settings_service, 'event_dispatcher' => $dispatcher ] );

        $response = $manager->handle_team_result_confirmation( $fixture, $request );
        $this->assertInstanceOf( \Racketmanager\Domain\DTO\Fixture\Team_Result_Response::class, $response );
    }
}
