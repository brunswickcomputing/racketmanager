<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Integration\Services;

use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Finance\Listeners\Invoice_Issued_Listener;
use Racketmanager\Application\Fixture\Listeners\Fixture_Result_Recorded_Listener;
use Racketmanager\Application\Fixture\Listeners\Fixture_Scheduled_Listener;
use Racketmanager\Application\Fixture\Listeners\Schedule_Fixture_Report_Listener;
use Racketmanager\Application\Fixture\Listeners\Update_League_Standings_Listener;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Notifier_Interface;
use Racketmanager\Application\Fixture\Ports\Result_Reporting_Service_Interface;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Finance\Invoice_Hydration_DTO;
use Racketmanager\Domain\Enums\Fixture\Fixture_Update_Status;
use Racketmanager\Domain\Enums\Invoice_Status;
use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Domain\Finance\Events\Invoice_Issued_Event;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Repositories\Interfaces\Charge_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Club_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Fixture_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Invoice_Repository_Interface;
use Racketmanager\Repositories\Interfaces\League_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Team_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Tournament_Repository_Interface;
use Racketmanager\Repositories\Repository_Provider;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Fixture\Fixture_Finalization_Service;
use Racketmanager\Services\Fixture\Fixture_Maintenance_Service;
use Racketmanager\Services\Fixture\Fixture_Result_Manager;
use Racketmanager\Services\Fixture\Service_Provider as Fixture_Service_Provider;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Result_Service;
use Racketmanager\RacketManager;

/**
 * End-to-end checks that the real production transitions persist first and only then dispatch domain events
 * to the registered listeners.
 */
#[AllowMockObjectsWithoutExpectations]
final class Event_Dispatching_Integration_Test extends TestCase {

    /**
     * Arguments received by do_action stubs, keyed by hook name.
     *
     * @var array<string, list<array<int, mixed>>>
     */
    private array $action_calls = [];

    protected function setUp(): void {
        parent::setUp();
        $this->action_calls                     = [];
        $GLOBALS['wp_stubs_do_action_callback'] = function ( string $hook, ...$args ): void {
            $this->action_calls[ $hook ][] = $args;
        };
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_do_action_callback'] );
        parent::tearDown();
    }

    // =========================================================================
    // 1. Finance_Service :: send_invoices_for_charge() & Invoice_Issued_Event
    // =========================================================================

    private function create_invoice( int $id, string $status ): Invoice {
        return new Invoice(
            new Invoice_Hydration_DTO(
                id: $id,
                invoice_number: 10000 + $id,
                charge_id: 1,
                billable_id: 10,
                billable_type: 'club',
                status: $status,
                date: '2026-05-01',
                amount: '150.00',
            )
        );
    }

    /**
     * Build a Finance_Service whose club-invoice generation and email delivery are fixed.
     *
     * @return array{0: Finance_Service, 1: Invoice_Repository_Interface}
     */
    private function create_finance_service( Invoice $invoice, bool $email_sent, Invoice_Repository_Interface $invoice_repo, ?Simple_Domain_Event_Dispatcher $dispatcher ): array {
        $charge_repo = $this->createStub( Charge_Repository_Interface::class );
        $charge_repo->method( 'find_by_id' )->willReturn( $this->createStub( Charge::class ) );

        $service = $this->getMockBuilder( Finance_Service::class )
            ->setConstructorArgs(
                [
                    $this->createStub( RacketManager::class ),
                    $charge_repo,
                    $invoice_repo,
                    $this->createStub( Club_Repository_Interface::class ),
                    $this->createStub( Tournament_Repository_Interface::class ),
                    $this->createStub( Competition_Service::class ),
                    $this->createStub( Player_Service::class ),
                    $this->createStub( Payment_Gateway_Interface::class ),
                    $this->createStub( Mailer_Interface::class ),
                    $this->createStub( Option_Service::class ),
                    $dispatcher,
                ]
            )
            ->onlyMethods( [ 'get_charges_for_clubs', 'add_club_invoice', 'send_invoice' ] )
            ->getMock();
        $service->method( 'get_charges_for_clubs' )->willReturn( [ (object) [ 'club_id' => 10 ] ] );
        $service->method( 'add_club_invoice' )->willReturn( $invoice );
        $service->method( 'send_invoice' )->willReturn( $email_sent );

        return [ $service, $invoice_repo ];
    }

    public function test_sending_a_draft_club_invoice_persists_sent_status_and_dispatches_issued_event(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe( Invoice_Issued_Event::class, new Invoice_Issued_Listener() );

        $invoice      = $this->create_invoice( 77, 'draft' );
        $saved_status = null;
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( Invoice $saved ) use ( &$saved_status ): int {
                    $saved_status = $saved->get_status();
                    return 1;
                }
            );

        [ $service ] = $this->create_finance_service( $invoice, true, $invoice_repo, $dispatcher );

        $this->assertTrue( $service->send_invoices_for_charge( 5 ) );

        $this->assertSame( Invoice_Status::SENT->value, $saved_status, 'Legacy SENT status must be the persisted status' );
        $this->assertSame( '2026-05-01', $invoice->get_date(), 'Issuing must keep the invoice date' );
        $this->assertFalse( $invoice->has_domain_events() );
        $this->assertCount( 1, $this->action_calls['racketmanager_invoice_issued'] ?? [] );
        $this->assertSame( [ 77, 10077, 10, 'club', '150.00', 'GBP' ], $this->action_calls['racketmanager_invoice_issued'][0] );
    }

    public function test_sending_invoice_treats_wp_zero_rows_updated_as_success(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $dispatcher->subscribe(
            Invoice_Issued_Event::class,
            function ( Invoice_Issued_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );

        $invoice      = $this->create_invoice( 78, 'new' );
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->method( 'save' )->willReturn( 0 );

        [ $service ] = $this->create_finance_service( $invoice, true, $invoice_repo, $dispatcher );
        $service->send_invoices_for_charge( 5 );

        $this->assertCount( 1, $dispatched );
        $this->assertSame( 78, $dispatched[0]->invoice_id );
    }

    public function test_sending_invoice_keeps_events_buffered_when_save_fails(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $dispatcher->subscribe(
            Invoice_Issued_Event::class,
            function ( Invoice_Issued_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );

        $invoice      = $this->create_invoice( 79, 'draft' );
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->method( 'save' )->willReturn( false );

        [ $service ] = $this->create_finance_service( $invoice, true, $invoice_repo, $dispatcher );
        $service->send_invoices_for_charge( 5 );

        $this->assertSame( [], $dispatched );
        $this->assertTrue( $invoice->has_domain_events(), 'Events must stay buffered when persistence fails' );
    }

    public function test_sending_invoice_without_dispatcher_does_not_discard_buffered_events(): void {
        $invoice      = $this->create_invoice( 80, 'draft' );
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->method( 'save' )->willReturn( 1 );

        [ $service ] = $this->create_finance_service( $invoice, true, $invoice_repo, null );
        $service->send_invoices_for_charge( 5 );

        $this->assertTrue( $invoice->has_domain_events() );
    }

    public function test_invoice_is_neither_issued_nor_saved_when_email_is_not_sent(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $invoice    = $this->create_invoice( 81, 'draft' );

        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->expects( $this->never() )->method( 'save' );

        [ $service ] = $this->create_finance_service( $invoice, false, $invoice_repo, $dispatcher );

        $this->assertFalse( $service->send_invoices_for_charge( 5 ) );
        $this->assertFalse( $invoice->has_domain_events() );
        $this->assertSame( 'draft', $invoice->get_status() );
    }

    public function test_sending_invoice_handles_issue_domain_exception_persists_sent_and_continues(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $dispatcher->subscribe(
            Invoice_Issued_Event::class,
            function ( Invoice_Issued_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );

        // Create an invoice missing billable details, which will cause Invoice::issue() to throw DomainException.
        $invoice = new Invoice(
            new Invoice_Hydration_DTO(
                id: 83,
                invoice_number: 10083,
                charge_id: 1,
                billable_id: null,
                billable_type: null,
                status: 'draft',
                date: '2026-05-01',
                amount: '150.00',
            )
        );

        $saved_status = null;
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function ( Invoice $saved ) use ( &$saved_status ): int {
                    $saved_status = $saved->get_status();
                    return 1;
                }
            );

        [ $service ] = $this->create_finance_service( $invoice, true, $invoice_repo, $dispatcher );

        $this->assertTrue( $service->send_invoices_for_charge( 5 ) );
        $this->assertSame( Invoice_Status::SENT->value, $saved_status, 'Invoice status must still be persisted as SENT' );
        $this->assertSame( [], $dispatched, 'No Invoice_Issued_Event should be dispatched when issue() threw' );
    }

    public function test_resent_final_invoice_is_not_re_issued(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $dispatcher->subscribe(
            Invoice_Issued_Event::class,
            function ( Invoice_Issued_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );

        $invoice      = $this->create_invoice( 82, 'final' );
        $invoice_repo = $this->createMock( Invoice_Repository_Interface::class );
        $invoice_repo->method( 'save' )->willReturn( 1 );

        [ $service ] = $this->create_finance_service( $invoice, true, $invoice_repo, $dispatcher );
        $service->send_invoices_for_charge( 5 );

        $this->assertSame( [], $dispatched, 'Only draft/new invoices produce an issued event' );
    }

    // =========================================================================
    // 2. Fixture_Maintenance_Service :: update_fixture_date() & Fixture_Scheduled_Event
    // =========================================================================

    private function create_fixture( int $id, string $date ): Fixture {
        return Fixture_Factory::from_object(
            (object) [
                'id'        => $id,
                'league_id' => 3,
                'season'    => '2026',
                'home_team' => 10,
                'away_team' => 20,
                'date'      => $date,
            ]
        );
    }

    private function create_maintenance_service( Fixture_Repository_Interface $fixture_repo, ?Simple_Domain_Event_Dispatcher $dispatcher ): Fixture_Maintenance_Service {
        $service_provider = new Fixture_Service_Provider(
            result_service: $this->createStub( Result_Service::class ),
            progression_service: $this->createStub( \Racketmanager\Services\Competition\Knockout_Progression_Service::class ),
            league_service: $this->createStub( \Racketmanager\Services\League_Service::class ),
            score_validator: $this->createStub( \Racketmanager\Services\Validator\Score_Validation_Service::class ),
            player_validator: $this->createStub( \Racketmanager\Services\Validator\Player_Validation_Service::class ),
            notification_service: $this->createStub( \Racketmanager\Services\Notification\Notification_Service::class ),
            registration_service: $this->createStub( \Racketmanager\Services\Registration_Service::class )
        );
        $service_provider->set_settings_service( $this->createStub( \Racketmanager\Services\Settings_Service::class ) );

        $repository_provider = new Repository_Provider(
            league_repository: $this->createStub( League_Repository_Interface::class ),
            fixture_repository: $fixture_repo,
            results_checker_repository: $this->createStub( \Racketmanager\Repositories\Interfaces\Results_Checker_Repository_Interface::class ),
            results_report_repository: $this->createStub( \Racketmanager\Repositories\Interfaces\Results_Report_Repository_Interface::class )
        );

        return new Fixture_Maintenance_Service(
            $service_provider,
            $repository_provider,
            $this->createStub( Fixture_Result_Manager::class ),
            $dispatcher
        );
    }

    public function test_rescheduling_a_fixture_dispatches_scheduled_event_after_the_date_update(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe( Fixture_Scheduled_Event::class, new Fixture_Scheduled_Listener() );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 201 )->willReturn( $this->create_fixture( 201, '2026-01-01 00:00:00' ) );
        $fixture_repo->expects( $this->once() )
            ->method( 'update_date' )
            ->with( 201, '2026-12-05 18:30', '2026-01-01 00:00' )
            ->willReturnCallback(
                function (): bool {
                    $this->assertArrayNotHasKey( 'racketmanager_fixture_scheduled', $this->action_calls, 'Persist before dispatch' );
                    return true;
                }
            );

        $service = $this->create_maintenance_service( $fixture_repo, $dispatcher );

        $this->assertTrue( $service->update_fixture_date( 201, '2026-12-05 18:30', '2026-01-01 00:00' ) );

        $this->assertCount( 1, $this->action_calls['racketmanager_fixture_scheduled'] ?? [] );
        $call = $this->action_calls['racketmanager_fixture_scheduled'][0];
        $this->assertSame( 201, $call[0] );
        $this->assertSame( 3, $call[1] );
        $this->assertSame( '2026-12-05', $call[4] );
        $this->assertSame( '18:30', $call[5] );
    }

    public function test_rescheduling_does_not_dispatch_when_the_date_update_fails(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $dispatcher->subscribe(
            Fixture_Scheduled_Event::class,
            function ( Fixture_Scheduled_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $this->create_fixture( 202, '2026-01-01 00:00:00' ) );
        $fixture_repo->method( 'update_date' )->willReturn( false );

        $service = $this->create_maintenance_service( $fixture_repo, $dispatcher );

        $this->assertFalse( $service->update_fixture_date( 202, '2026-12-05 18:30' ) );
        $this->assertSame( [], $dispatched );
    }

    public function test_rescheduling_to_the_same_date_is_idempotent(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $dispatcher->subscribe(
            Fixture_Scheduled_Event::class,
            function ( Fixture_Scheduled_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $this->create_fixture( 203, '2026-12-05 18:30:00' ) );
        $fixture_repo->method( 'update_date' )->willReturn( true );

        $service = $this->create_maintenance_service( $fixture_repo, $dispatcher );

        $this->assertTrue( $service->update_fixture_date( 203, '2026-12-05 18:30' ) );
        $this->assertSame( [], $dispatched );
    }

    public function test_rescheduling_without_dispatcher_only_updates_the_date(): void {
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );
        $fixture_repo->expects( $this->once() )->method( 'update_date' )->willReturn( true );

        $service = $this->create_maintenance_service( $fixture_repo, null );

        $this->assertTrue( $service->update_fixture_date( 204, '2026-12-05 18:30' ) );
    }

    public function test_rescheduling_to_a_date_the_aggregate_rejects_still_updates_without_an_event(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $dispatcher->subscribe(
            Fixture_Scheduled_Event::class,
            function ( Fixture_Scheduled_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_by_id' )->willReturn( $this->create_fixture( 205, '2026-01-01 00:00:00' ) );
        $fixture_repo->expects( $this->once() )->method( 'update_date' )->willReturn( true );

        $service = $this->create_maintenance_service( $fixture_repo, $dispatcher );

        $this->assertTrue( $service->update_fixture_date( 205, '0000-00-00 00:00:00' ) );
        $this->assertSame( [], $dispatched );
    }

    // =========================================================================
    // 3. Result_Service :: apply_to_fixture() & Fixture_Result_Recorded_Event
    // =========================================================================

    private function create_result_service( Fixture_Repository_Interface $fixture_repo, ?Simple_Domain_Event_Dispatcher $dispatcher ): Result_Service {
        return new Result_Service(
            $fixture_repo,
            $this->createStub( Team_Repository_Interface::class ),
            $this->createStub( Option_Service::class ),
            $this->createStub( Template_Renderer_Interface::class ),
            $this->createStub( Mailer_Interface::class ),
            null,
            $dispatcher
        );
    }

    private function create_result(): Result {
        return new Result(
            home_points: 6.0,
            away_points: 2.0,
            winner_id: 11,
            loser_id: 12,
            is_walkover: false,
            sets: [ [ 'home' => 6, 'away' => 4 ] ]
        );
    }

    private function create_result_fixture( int $id ): Fixture {
        return Fixture_Factory::from_object(
            (object) [
                'id'        => $id,
                'league_id' => 5,
                'season'    => '2026',
                'home_team' => 11,
                'away_team' => 12,
            ]
        );
    }

    public function test_recording_a_result_persists_then_dispatches_to_the_listener(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe( Fixture_Result_Recorded_Event::class, new Fixture_Result_Recorded_Listener() );

        $fixture      = $this->create_result_fixture( 301 );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )
            ->method( 'save' )
            ->willReturnCallback(
                function (): int {
                    $this->assertArrayNotHasKey( 'racketmanager_fixture_result_recorded', $this->action_calls, 'Persist before dispatch' );
                    return 1;
                }
            );

        $this->create_result_service( $fixture_repo, $dispatcher )->apply_to_fixture( $fixture, $this->create_result(), 'Y' );

        $this->assertFalse( $fixture->has_domain_events() );
        $this->assertCount( 1, $this->action_calls['racketmanager_fixture_result_recorded'] ?? [] );
        $this->assertSame( 301, $this->action_calls['racketmanager_fixture_result_recorded'][0][0] );
        $this->assertSame( 11, $this->action_calls['racketmanager_fixture_result_recorded'][0][5] );
    }

    public function test_recording_a_result_treats_wp_zero_rows_updated_as_success(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $dispatcher->subscribe(
            Fixture_Result_Recorded_Event::class,
            function ( Fixture_Result_Recorded_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'save' )->willReturn( 0 );

        $this->create_result_service( $fixture_repo, $dispatcher )->apply_to_fixture( $this->create_result_fixture( 302 ), $this->create_result(), 'Y' );

        $this->assertCount( 1, $dispatched );
    }

    public function test_failed_result_save_keeps_the_event_buffered_and_dispatches_nothing(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $dispatcher->subscribe(
            Fixture_Result_Recorded_Event::class,
            function ( Fixture_Result_Recorded_Event $event ) use ( &$dispatched ): void {
                $dispatched[] = $event;
            }
        );

        $fixture      = $this->create_result_fixture( 303 );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'save' )->willReturn( false );

        $this->create_result_service( $fixture_repo, $dispatcher )->apply_to_fixture( $fixture, $this->create_result(), 'Y' );

        $this->assertSame( [], $dispatched );
        $this->assertTrue( $fixture->has_domain_events(), 'Recorded event must stay buffered when persistence fails' );
    }

    public function test_finalizing_after_a_failed_save_does_not_dispatch_the_buffered_recorded_event(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $collect    = function ( object $event ) use ( &$dispatched ): void {
            $dispatched[] = $event::class;
        };
        $dispatcher->subscribe( Fixture_Result_Recorded_Event::class, $collect );
        $dispatcher->subscribe( Fixture_Result_Finalized_Event::class, $collect );

        $fixture      = $this->create_result_fixture( 304 );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'save' )->willReturn( false );

        $result = $this->create_result();
        $this->create_result_service( $fixture_repo, $dispatcher )->apply_to_fixture( $fixture, $result, 'Y' );

        $finalization = new Fixture_Finalization_Service( null, null, null, $dispatcher );
        $finalization->finalize( $fixture, $this->createStub( League::class ), $result, false );

        $this->assertSame( [ Fixture_Result_Finalized_Event::class ], $dispatched );
        $this->assertTrue( $fixture->has_domain_events(), 'Finalization must not drain events owned by Result_Service' );
    }

    public function test_recorded_event_is_dispatched_before_the_finalized_event_in_the_normal_flow(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatched = [];
        $collect    = function ( object $event ) use ( &$dispatched ): void {
            $dispatched[] = $event::class;
        };
        $dispatcher->subscribe( Fixture_Result_Recorded_Event::class, $collect );
        $dispatcher->subscribe( Fixture_Result_Finalized_Event::class, $collect );

        $fixture      = $this->create_result_fixture( 305 );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'save' )->willReturn( 1 );

        $result = $this->create_result();
        $this->create_result_service( $fixture_repo, $dispatcher )->apply_to_fixture( $fixture, $result, 'Y' );
        ( new Fixture_Finalization_Service( null, null, null, $dispatcher ) )->finalize( $fixture, $this->createStub( League::class ), $result, false );

        $this->assertSame(
            [ Fixture_Result_Recorded_Event::class, Fixture_Result_Finalized_Event::class ],
            $dispatched
        );
    }

    public function test_recording_result_decoupled_flow_notifies_favourites_exactly_once(): void {
        $fixture      = $this->create_result_fixture( 306 );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'save' )->willReturn( 1 );
        $fixture_repo->expects( $this->once() )->method( 'find_by_id' )->with( 306 )->willReturn( $fixture );

        $notifier = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $notifier->expects( $this->once() )->method( 'notify_favourites' )->with( $fixture );

        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe(
            Fixture_Result_Recorded_Event::class,
            new Fixture_Result_Recorded_Listener( $notifier, $fixture_repo )
        );

        $this->create_result_service( $fixture_repo, $dispatcher )->apply_to_fixture( $fixture, $this->create_result(), 'Y' );
    }

    public function test_failed_result_save_does_not_notify_favourites(): void {
        $fixture      = $this->create_result_fixture( 307 );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'save' )->willReturn( false );
        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );

        $notifier = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe(
            Fixture_Result_Recorded_Event::class,
            new Fixture_Result_Recorded_Listener( $notifier, $fixture_repo )
        );

        $this->create_result_service( $fixture_repo, $dispatcher )->apply_to_fixture( $fixture, $this->create_result(), 'Y' );
    }

    public function test_reset_result_does_not_notify_favourites(): void {
        $fixture      = $this->create_result_fixture( 308 );
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'save' )->willReturn( 1 );
        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );

        $notifier = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe(
            Fixture_Result_Recorded_Event::class,
            new Fixture_Result_Recorded_Listener( $notifier, $fixture_repo )
        );

        $reset_result = new Result( 0.0, 0.0, null, null, null, false, [] );
        $this->create_result_service( $fixture_repo, $dispatcher )->apply_to_fixture( $fixture, $reset_result, null );
    }

    public function test_bye_result_does_not_notify_favourites(): void {
        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'        => 309,
                'league_id' => 5,
                'season'    => '2026',
                'home_team' => '-1',
                'away_team' => 12,
            ]
        );

        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->once() )->method( 'save' )->willReturn( 1 );
        $fixture_repo->expects( $this->never() )->method( 'find_by_id' );

        $notifier = $this->createMock( Fixture_Result_Notifier_Interface::class );
        $notifier->expects( $this->never() )->method( 'notify_favourites' );

        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe(
            Fixture_Result_Recorded_Event::class,
            new Fixture_Result_Recorded_Listener( $notifier, $fixture_repo )
        );

        $this->create_result_service( $fixture_repo, $dispatcher )->apply_to_fixture( $fixture, $this->create_result(), 'Y' );
    }

    public function test_finalization_updates_standings_via_event_listener_synchronously(): void {
        $standings_service = $this->createMock( Standings_Service_Interface::class );
        $league            = $this->createMock( League::class );
        $fixture           = $this->create_result_fixture( 310 );

        $standings_service->expects( $this->once() )
            ->method( 'update_standings' )
            ->with( $league, '2026' );

        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe(
            Fixture_Result_Finalized_Event::class,
            new Update_League_Standings_Listener( $standings_service )
        );

        $finalization = new Fixture_Finalization_Service( null, null, null, $dispatcher );
        $outcomes     = $finalization->finalize( $fixture, $league, $this->create_result(), true );

        $this->assertContains( Fixture_Update_Status::TABLE_UPDATED, $outcomes );
    }

    public function test_finalization_without_update_standings_skips_standings_in_listener(): void {
        $standings_service = $this->createMock( Standings_Service_Interface::class );
        $league            = $this->createMock( League::class );
        $fixture           = $this->create_result_fixture( 311 );

        $standings_service->expects( $this->never() )
            ->method( 'update_standings' );

        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe(
            Fixture_Result_Finalized_Event::class,
            new Update_League_Standings_Listener( $standings_service )
        );

        $finalization = new Fixture_Finalization_Service( null, null, null, $dispatcher );
        $outcomes     = $finalization->finalize( $fixture, $league, $this->create_result(), false );

        $this->assertNotContains( Fixture_Update_Status::TABLE_UPDATED, $outcomes );
    }

    public function test_finalization_listener_fails_with_logic_exception_when_standings_service_missing(): void {
        $league  = $this->createMock( League::class );
        $fixture = $this->create_result_fixture( 312 );

        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe(
            Fixture_Result_Finalized_Event::class,
            new Update_League_Standings_Listener( null )
        );

        $finalization = new Fixture_Finalization_Service( null, null, null, $dispatcher );

        $this->expectException( LogicException::class );
        $this->expectExceptionMessage( 'Standings_Service has not been configured.' );

        $finalization->finalize( $fixture, $league, $this->create_result(), true );
    }

    public function test_finalization_ordering_standings_listener_invoked_before_report_listener(): void {
        $execution_order   = [];
        $standings_service = $this->createMock( Standings_Service_Interface::class );
        $reporting_service = $this->createStub( Result_Reporting_Service_Interface::class );

        $standings_service->method( 'update_standings' )->willReturnCallback(
            function () use ( &$execution_order ) {
                $execution_order[] = 'standings';
            }
        );

        $league = $this->createMock( League::class );
        $league->method( 'get_competition_type' )->willReturn( 'LTA' );
        $fixture = $this->create_result_fixture( 313 );

        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $dispatcher->subscribe(
            Fixture_Result_Finalized_Event::class,
            new Update_League_Standings_Listener( $standings_service )
        );
        $dispatcher->subscribe(
            Fixture_Result_Finalized_Event::class,
            function ( Fixture_Result_Finalized_Event $event ) use ( &$execution_order, $reporting_service ): void {
                $listener = new Schedule_Fixture_Report_Listener( $reporting_service );
                $listener( $event );
                $execution_order[] = 'reporting';
            }
        );

        $finalization = new Fixture_Finalization_Service( null, null, null, $dispatcher );
        $finalization->finalize( $fixture, $league, $this->create_result(), true );

        $this->assertSame( [ 'standings', 'reporting' ], $execution_order );
    }
}
