<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Listeners;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Listeners\Schedule_Fixture_Report_Listener;
use Racketmanager\Application\Fixture\Ports\Result_Reporting_Service_Interface;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

final class Schedule_Fixture_Report_Listener_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $GLOBALS['wp_scheduled_events'] = [];
        unset( $GLOBALS['wp_stubs_cache'], $GLOBALS['wp_stubs_cache_enabled'], $GLOBALS['wp_stubs_cache_mode'] );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_listener_schedules_report_when_competition_type_and_reporting_service_present(): void {
        $reporting_service = $this->createStub( Result_Reporting_Service_Interface::class );
        $listener          = new Schedule_Fixture_Report_Listener( new Wp_Scheduler(), $reporting_service );
        $event             = new Fixture_Result_Finalized_Event(
            fixture_id: 42,
            league_id: 10,
            season: '2026',
            competition_type: 'LTA',
            standings_update_requested: false,
            league: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );

        $this->assertCount( 1, $GLOBALS['wp_scheduled_events'] );
        $this->assertSame( 'racketmanager_report_fixture_result', $GLOBALS['wp_scheduled_events'][0]['hook'] );
        $this->assertSame( [ 42, 'LTA' ], $GLOBALS['wp_scheduled_events'][0]['args'] );
    }

    public function test_listener_does_not_schedule_when_reporting_service_is_null(): void {
        $listener = new Schedule_Fixture_Report_Listener( new Wp_Scheduler(), null );
        $event    = new Fixture_Result_Finalized_Event(
            fixture_id: 42,
            league_id: 10,
            season: '2026',
            competition_type: 'LTA',
            standings_update_requested: false,
            league: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );

        $listener( $event );

        $this->assertCount( 0, $GLOBALS['wp_scheduled_events'] );
    }

    public function test_listener_does_not_schedule_when_competition_type_is_empty_or_null(): void {
        $reporting_service = $this->createStub( Result_Reporting_Service_Interface::class );
        $listener          = new Schedule_Fixture_Report_Listener( new Wp_Scheduler(), $reporting_service );

        $null_type_event = new Fixture_Result_Finalized_Event(
            fixture_id: 43,
            league_id: 10,
            season: '2026',
            competition_type: null,
            standings_update_requested: false,
            league: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );
        $listener( $null_type_event );

        $empty_type_event = new Fixture_Result_Finalized_Event(
            fixture_id: 44,
            league_id: 10,
            season: '2026',
            competition_type: '',
            standings_update_requested: false,
            league: null,
            occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
        );
        $listener( $empty_type_event );

        $this->assertCount( 0, $GLOBALS['wp_scheduled_events'] );
    }

    public function test_dispatcher_integration_with_listener(): void {
        $reporting_service = $this->createStub( Result_Reporting_Service_Interface::class );
        $dispatcher        = new Simple_Domain_Event_Dispatcher();
        $listener          = new Schedule_Fixture_Report_Listener( new Wp_Scheduler(), $reporting_service );

        $dispatcher->subscribe( Fixture_Result_Finalized_Event::class, $listener );

        $dispatcher->dispatch(
            new Fixture_Result_Finalized_Event(
                fixture_id: 99,
                league_id: 1,
                season: '2026',
                competition_type: 'tournament',
                standings_update_requested: false,
                league: null,
                occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
            )
        );

        $this->assertCount( 1, $GLOBALS['wp_scheduled_events'] );
        $this->assertSame( 'racketmanager_report_fixture_result', $GLOBALS['wp_scheduled_events'][0]['hook'] );
        $this->assertSame( [ 99, 'tournament' ], $GLOBALS['wp_scheduled_events'][0]['args'] );
    }

    public function test_container_boot_subscribes_listener_and_schedules_on_event(): void {
        $wpdb = $this->createStub( wpdb::class );
        $GLOBALS['wpdb'] = $wpdb; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $container = Container_Bootstrap::boot();
        $dispatcher = $container->get( Domain_Event_Dispatcher_Interface::class );

        $dispatcher->dispatch(
            new Fixture_Result_Finalized_Event(
                fixture_id: 777,
                league_id: 10,
                season: '2026',
                competition_type: 'league',
                standings_update_requested: false,
                league: null,
                occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
            )
        );

        $this->assertCount( 1, $GLOBALS['wp_scheduled_events'] );
        $this->assertSame( 'racketmanager_report_fixture_result', $GLOBALS['wp_scheduled_events'][0]['hook'] );
        $this->assertSame( [ 777, 'league' ], $GLOBALS['wp_scheduled_events'][0]['args'] );
    }

    public function test_dispatcher_propagates_listener_exceptions(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe(
            Fixture_Result_Finalized_Event::class,
            function () {
                throw new \RuntimeException( 'Simulated listener failure' );
            }
        );

        $this->expectException( \RuntimeException::class );
        $this->expectExceptionMessage( 'Simulated listener failure' );

        $dispatcher->dispatch(
            new Fixture_Result_Finalized_Event(
                fixture_id: 1,
                league_id: 1,
                season: '2026',
                competition_type: 'league',
                standings_update_requested: false,
                league: null,
                occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ),
            )
        );
    }

    public function test_listener_uses_scheduler_port_with_hook_and_args(): void {
        $scheduler = $this->createMock( \Racketmanager\Application\Ports\Scheduler_Interface::class );
        $scheduler->expects( $this->once() )
            ->method( 'schedule_single_event' )
            ->with( $this->isInt(), 'racketmanager_report_fixture_result', [ 42, 'LTA' ] );
        $listener = new Schedule_Fixture_Report_Listener( $scheduler, $this->createStub( Result_Reporting_Service_Interface::class ) );
        $listener( new Fixture_Result_Finalized_Event( fixture_id: 42, league_id: 10, season: '2026', competition_type: 'LTA', standings_update_requested: false, league: null, occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }

    public function test_listener_never_calls_scheduler_for_null_service_or_empty_type(): void {
        $scheduler = $this->createMock( \Racketmanager\Application\Ports\Scheduler_Interface::class );
        $scheduler->expects( $this->never() )->method( 'schedule_single_event' );
        $null_service = new Schedule_Fixture_Report_Listener( $scheduler, null );
        $null_service( new Fixture_Result_Finalized_Event( fixture_id: 1, league_id: 10, season: '2026', competition_type: 'LTA', standings_update_requested: false, league: null, occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
        $listener = new Schedule_Fixture_Report_Listener( $scheduler, $this->createStub( Result_Reporting_Service_Interface::class ) );
        $listener( new Fixture_Result_Finalized_Event( fixture_id: 2, league_id: 10, season: '2026', competition_type: '', standings_update_requested: false, league: null, occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
        $listener( new Fixture_Result_Finalized_Event( fixture_id: 3, league_id: 10, season: '2026', competition_type: null, standings_update_requested: false, league: null, occurred_on: new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );
    }
}
