<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Integration\Services\Fixture;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Services\Fixture\Fixture_Maintenance_Service;
use Racketmanager\Services\Fixture\Fixture_Result_Manager;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Communication\Ports\Results_Report_Repository_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Domain\DTO\Fixture\Fixture_Update_Response;
use Racketmanager\Domain\Enums\Fixture\Fixture_Update_Status;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

#[AllowMockObjectsWithoutExpectations]
class Fixture_Maintenance_Service_Integration_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private $notification_service;
    private $settings_service;
    private $fixture_result_manager;
    private $league_repository;
    private $results_checker_repository;
    private $service;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $this->notification_service = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $this->settings_service = $this->createMock( Settings_Service::class );
        $this->fixture_result_manager = $this->createMock( Fixture_Result_Manager::class );
        $this->league_repository = $this->createMock( League_Repository_Interface::class );
        $this->results_checker_repository = $this->createMock( Results_Checker_Repository_Interface::class );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $results_report_repo = $this->createMock( Results_Report_Repository_Interface::class );

        $this->service = new Fixture_Maintenance_Service(
            $fixture_repo,
            $this->league_repository,
            $results_report_repo,
            $this->settings_service,
            $this->fixture_result_manager,
            $this->notification_service,
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-01-15 10:00:00' )
        );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_chase_match_result_integration(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );

        $league = $this->createMock( League::class );
        $event  = new Event();
        $comp   = (object) [ 'type' => Competition_Type::LEAGUE ];
        $event->set_competition( $comp );
        League_Test_Factory::set_property( $league, 'event', $event );

        $this->league_repository->expects( $this->once() )->method( 'find_by_id' )->with( 1 )->willReturn( $league );
        $this->settings_service->method( 'get_option' )->willReturn( 'admin@test.com' );

        $this->notification_service->expects( $this->once() )
                                   ->method( 'dispatch' )
                                ->with(
                                    $this->callback(
                                        fn( $e ) => $e instanceof Fixture_Result_Chased_Event && 'admin@test.com' === $e->from_email && '2 days' === $e->time_period
                                    )
                                );

        $result = $this->service->chase_match_result( $fixture, '2 days' );
        $this->assertTrue( $result );
    }

    public function test_complete_result_integration(): void {
        $fixture = $this->createMock( Fixture::class );
        $fixture->method( 'get_league_id' )->willReturn( 1 );
        $fixture->method( 'get_home_points' )->willReturn( '5.0' );
        $fixture->method( 'get_away_points' )->willReturn( '3.0' );

        $league = $this->createMock( League::class );
        $event = new Event();
        $event->set_competition( (object) [ 'type' => Competition_Type::LEAGUE ] );
        League_Test_Factory::set_property( $league, 'event', $event );

        $this->league_repository->expects( $this->once() )->method( 'find_by_id' )->with( 1 )->willReturn( $league );
        $this->settings_service->method( 'get_option' )->willReturn( 'admin@test.com' );

        $response = new Fixture_Update_Response( [ Fixture_Update_Status::TABLE_UPDATED ] );
        $this->fixture_result_manager->method( 'confirm_result' )->willReturn( $response );

        $result = $this->service->complete_result( $fixture, 48 );
        $this->assertEquals( 1, $result );
    }
}
