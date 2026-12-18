<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Fixture;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Communication\Ports\Results_Report_Repository_Interface;
use Racketmanager\Domain\Communication\Results_Report;
use Racketmanager\Services\Fixture\Fixture_Maintenance_Service;
use Racketmanager\Services\Fixture\Fixture_Result_Manager;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Approval_Chased_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Domain\DTO\Fixture\Fixture_Update_Response;
use Racketmanager\Domain\Enums\Fixture\Fixture_Update_Status;
use Racketmanager\Tests\Helpers\League_Test_Factory;

#[AllowMockObjectsWithoutExpectations]
class Fixture_Maintenance_Service_Test extends TestCase {

    private $fixture_repository;
    private $league_repository;
    private $results_report_repository;
    private $notification_service;
    private $settings_service;
    private $fixture_result_manager;
    private Fixture_Maintenance_Service $service;

    protected function setUp(): void {
        $this->fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $this->league_repository = $this->createMock( League_Repository_Interface::class );
        $this->results_report_repository = $this->createMock( Results_Report_Repository_Interface::class );
        $this->notification_service = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $this->settings_service = $this->createMock( Settings_Service::class );
        $this->fixture_result_manager = $this->createStub( Fixture_Result_Manager::class );

        $this->service = new Fixture_Maintenance_Service(
            $this->fixture_repository,
            $this->league_repository,
            $this->results_report_repository,
            $this->settings_service,
            $this->fixture_result_manager,
            $this->notification_service,
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );
    }

    public function test_delete_result_report_calls_repository(): void {
        $this->results_report_repository->expects( $this->once() )
            ->method( 'delete_by_fixture_id' )
            ->with( 321 );
        $this->service->delete_result_report( 321 );
    }

    public function test_save_result_report_calls_repository(): void {
        $data = (object) [ 'k' => 'v' ];
        $this->results_report_repository->expects( $this->once() )
            ->method( 'save' )
            ->with(
                $this->callback(
                    function ( $report ) use ( $data ) {
                        return $report instanceof Results_Report && 654 === $report->match_id && wp_json_encode( $data ) === $report->result_object;
                    }
                )
            );
        $this->service->save_result_report( 654, $data );
    }

    public function test_chase_match_result_sends_notification(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 77 );
        $fixture->method( 'get_league_id' )->willReturn( 1 );

        $league = $this->createStub( League::class );
        $event  = new Event();
        $comp   = (object) [ 'type' => Competition_Type::LEAGUE ];
        $event->set_competition( $comp );
        League_Test_Factory::set_property( $league, 'event', $event );

        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->settings_service->expects( $this->once() )
                               ->method( 'get_option' )
                               ->with( 'league', 'resultConfirmationEmail' )
                               ->willReturn( 'admin@test.com' );

        $this->notification_service->expects( $this->once() )
                                   ->method( 'dispatch' )
                                   ->with( $this->callback( fn( $e ) => $e instanceof Fixture_Result_Chased_Event && 77 === $e->fixture_id && 'admin@test.com' === $e->from_email && '2 days' === $e->time_period && null === $e->timeout && null === $e->penalty ) );

        $result = $this->service->chase_match_result( $fixture, '2 days' );
        $this->assertTrue( $result );
    }

    public function test_chase_match_result_with_false_time_period_dispatches_null(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_id' )->willReturn( 77 );
        $fixture->method( 'get_league_id' )->willReturn( 1 );

        $league = $this->createStub( League::class );
        $event = new Event();
        $event->set_competition( (object) [ 'type' => Competition_Type::LEAGUE ] );
        League_Test_Factory::set_property( $league, 'event', $event );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->settings_service->expects( $this->once() )
            ->method( 'get_option' )
            ->with( 'league', 'resultConfirmationEmail' )
            ->willReturn( 'admin@test.com' );

        $this->notification_service->expects( $this->once() )
            ->method( 'dispatch' )
            ->with( $this->callback( fn( $e ) => $e instanceof Fixture_Result_Chased_Event && 77 === $e->fixture_id && 'admin@test.com' === $e->from_email && null === $e->time_period && null === $e->timeout && null === $e->penalty ) );

        $this->assertTrue( $this->service->chase_match_result( $fixture, false ) );
    }

    public function test_chase_match_result_returns_false_when_league_not_found(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );
        $this->league_repository->method( 'find_by_id' )->willReturn( null );
        $this->settings_service->expects( $this->never() )->method( 'get_option' );
        $this->notification_service->expects( $this->never() )->method( 'dispatch' );

        $this->assertFalse( $this->service->chase_match_result( $fixture, '2 days' ) );
    }

    public function test_chase_match_result_returns_false_when_category_is_null(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );

        $league = $this->createStub( League::class );
        $event = new Event();
        $event->set_competition( (object) [ 'type' => null ] );
        League_Test_Factory::set_property( $league, 'event', $event );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->settings_service->expects( $this->never() )->method( 'get_option' );
        $this->notification_service->expects( $this->never() )->method( 'dispatch' );

        $this->assertFalse( $this->service->chase_match_result( $fixture, '2 days' ) );
    }

    public function test_chase_match_result_returns_false_when_email_is_empty(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );

        $league = $this->createStub( League::class );
        $event = new Event();
        $event->set_competition( (object) [ 'type' => Competition_Type::LEAGUE ] );
        League_Test_Factory::set_property( $league, 'event', $event );
        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->settings_service->expects( $this->once() )
            ->method( 'get_option' )
            ->with( 'league', 'resultConfirmationEmail' )
            ->willReturn( '' );
        $this->notification_service->expects( $this->never() )->method( 'dispatch' );

        $this->assertFalse( $this->service->chase_match_result( $fixture, '2 days' ) );
    }

    public function test_chase_match_approval_sends_notification(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );

        $league = $this->createStub( League::class );
        $event = new Event();
        $comp = (object) [ 'type' => Competition_Type::LEAGUE ];
        $event->set_competition( $comp );
        League_Test_Factory::set_property( $league, 'event', $event );

        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->settings_service->method( 'get_option' )->willReturn( 'admin@test.com' );

        $this->notification_service->expects( $this->once() )
            ->method( 'dispatch' )
            ->with( $this->callback( fn( $e ) => $e instanceof Fixture_Result_Approval_Chased_Event && 'admin@test.com' === $e->from_email && ! $e->override ) );

        $result = $this->service->chase_match_approval( $fixture, '2 days' );
        $this->assertTrue( $result );
    }

    public function test_complete_result_confirms_result(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );
        $fixture->method( 'get_home_points' )->willReturn( '5.0' );
        $fixture->method( 'get_away_points' )->willReturn( '3.0' );

        $league = $this->createStub( League::class );
        $event = new Event();
        $comp = (object) [ 'type' => Competition_Type::LEAGUE ];
        $event->set_competition( $comp );
        League_Test_Factory::set_property( $league, 'event', $event );

        $this->league_repository->method( 'find_by_id' )->willReturn( $league );
        $this->settings_service->method( 'get_option' )->willReturn( 'admin@test.com' );

        $response = new Fixture_Update_Response( [ Fixture_Update_Status::TABLE_UPDATED ] );
        $this->fixture_result_manager->method( 'confirm_result' )->willReturn( $response );

        $this->notification_service->expects( $this->once() )
            ->method( 'dispatch' )
            ->with( $this->callback( fn( $e ) => $e instanceof Fixture_Result_Approval_Chased_Event && true === $e->override && 'admin@test.com' === $e->from_email ) );

        $result = $this->service->complete_result( $fixture, 48 );
        $this->assertEquals( 1, $result );
    }

    public function test_delete_fixture_calls_repository(): void {
        $this->fixture_repository->expects( $this->once() )
            ->method( 'delete' )
            ->with( 123 )
            ->willReturn( true );
        $this->assertTrue( $this->service->delete_fixture( 123 ) );
    }

    public function test_update_fixture_status_calls_repository(): void {
        $this->fixture_repository->expects( $this->once() )
            ->method( 'update_status' )
            ->with( 123, 5 )
            ->willReturn( true );
        $this->assertTrue( $this->service->update_fixture_status( 123, 5 ) );
    }

    public function test_update_fixture_teams_calls_repository(): void {
        $this->fixture_repository->expects( $this->once() )
            ->method( 'update_teams' )
            ->with( 123, 'Team A', 'Team B' )
            ->willReturn( true );
        $this->assertTrue( $this->service->update_fixture_teams( 123, 'Team A', 'Team B' ) );
    }

    public function test_update_fixture_date_calls_repository(): void {
        $this->fixture_repository->expects( $this->once() )
            ->method( 'update_date' )
            ->with( 123, '2023-01-01', '2022-12-31' )
            ->willReturn( true );
        $this->assertTrue( $this->service->update_fixture_date( 123, '2023-01-01', '2022-12-31' ) );
    }

    public function test_update_fixture_date_with_time_calls_repository(): void {
        $this->fixture_repository->expects( $this->once() )
            ->method( 'update_date' )
            ->with( 123, '2026-05-15 19:30:00', '2026-05-01 18:00:00' )
            ->willReturn( true );
        $this->assertTrue( $this->service->update_fixture_date( 123, '2026-05-15 19:30:00', '2026-05-01 18:00:00' ) );
    }
}
