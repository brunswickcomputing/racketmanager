<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Issued_Event;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Fixture\Rubber;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Withdrawn_Event;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Infrastructure\Events\Simple_Domain_Event_Dispatcher;
use Racketmanager\Repositories\Fixture_Repository;
use Racketmanager\Repositories\Invoice_Repository;
use Racketmanager\Repositories\Tournament_Entry_Repository;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use RuntimeException;
use wpdb;

#[AllowMockObjectsWithoutExpectations]
class Repository_Event_Dispatch_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private $wpdb;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $this->wpdb         = $this->createMock( wpdb::class );
        $this->wpdb->prefix = 'wp_';
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['wpdb']    = $this->wpdb;
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_tournament_entry_repository_dispatches_events_on_successful_insert(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Tournament_Entry_Repository( $this->wpdb, $dispatcher );

        $entry = new Tournament_Entry();
        $entry->set_tournament_id( 10 );
        $entry->set_player_id( 20 );
        $entry->set_status( 1 );

        $event = $this->createMock( Domain_Event_Interface::class );
        $entry->record_event( $event );

        $this->wpdb->insert_id = 101;
        $this->wpdb->expects( $this->once() )
            ->method( 'insert' )
            ->willReturn( 1 );

        $dispatcher->expects( $this->once() )
            ->method( 'dispatch_all' )
            ->with( array( $event ) );

        $result = $repository->save( $entry );

        $this->assertSame( 101, $result );
        $this->assertFalse( $entry->has_domain_events() );
    }

    public function test_tournament_entry_repository_dispatches_events_on_successful_update(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Tournament_Entry_Repository( $this->wpdb, $dispatcher );

        $entry = Tournament_Entry::from_object(
            (object) array(
                'id'            => 50,
                'tournament_id' => 10,
                'player_id'     => 20,
                'status'        => 1,
            )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $entry->record_event( $event );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 1 );

        $dispatcher->expects( $this->once() )
            ->method( 'dispatch_all' )
            ->with( array( $event ) );

        $result = $repository->save( $entry );

        $this->assertSame( 1, $result );
        $this->assertFalse( $entry->has_domain_events() );
    }

    public function test_tournament_entry_repository_does_not_dispatch_when_save_fails(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Tournament_Entry_Repository( $this->wpdb, $dispatcher );

        $entry = new Tournament_Entry();
        $entry->set_tournament_id( 10 );
        $entry->set_player_id( 20 );
        $entry->set_status( 1 );

        $event = $this->createMock( Domain_Event_Interface::class );
        $entry->record_event( $event );

        $this->wpdb->expects( $this->once() )
            ->method( 'insert' )
            ->willReturn( false );

        $dispatcher->expects( $this->never() )
            ->method( 'dispatch_all' );

        $result = $repository->save( $entry );

        $this->assertFalse( $result );
        $this->assertTrue( $entry->has_domain_events() );
    }

    public function test_tournament_entry_repository_without_events_does_not_call_dispatcher(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Tournament_Entry_Repository( $this->wpdb, $dispatcher );

        $entry = new Tournament_Entry();
        $entry->set_tournament_id( 10 );
        $entry->set_player_id( 20 );
        $entry->set_status( 1 );

        $this->wpdb->insert_id = 102;
        $this->wpdb->expects( $this->once() )
            ->method( 'insert' )
            ->willReturn( 1 );

        $dispatcher->expects( $this->never() )
            ->method( 'dispatch_all' );

        $result = $repository->save( $entry );

        $this->assertSame( 102, $result );
    }

    public function test_invoice_repository_dispatches_events_on_successful_insert(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Invoice_Repository( $this->wpdb, $dispatcher );

        $invoice = new Invoice();
        $invoice->set_charge_id( 1 );
        $invoice->set_billable_id( 2 );
        $invoice->set_billable_type( 'club' );

        $event = $this->createMock( Domain_Event_Interface::class );
        $invoice->record_event( $event );

        $this->wpdb->insert_id = 201;
        $this->wpdb->expects( $this->once() )
            ->method( 'insert' )
            ->willReturn( 1 );

        $dispatcher->expects( $this->once() )
            ->method( 'dispatch_all' )
            ->with( array( $event ) );

        $result = $repository->save( $invoice );

        $this->assertTrue( $result );
        $this->assertSame( 201, $invoice->get_id() );
        $this->assertFalse( $invoice->has_domain_events() );
    }

    public function test_invoice_repository_dispatches_events_on_successful_update(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Invoice_Repository( $this->wpdb, $dispatcher );

        $invoice = new Invoice();
        $invoice->set_id( 201 );
        $invoice->set_charge_id( 1 );
        $invoice->set_billable_id( 2 );

        $event = $this->createMock( Domain_Event_Interface::class );
        $invoice->record_event( $event );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 0 ); // 0 rows affected is still successful

        $dispatcher->expects( $this->once() )
            ->method( 'dispatch_all' )
            ->with( array( $event ) );

        $result = $repository->save( $invoice );

        $this->assertSame( 0, $result );
        $this->assertFalse( $invoice->has_domain_events() );
    }

    public function test_invoice_repository_does_not_dispatch_when_save_fails(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Invoice_Repository( $this->wpdb, $dispatcher );

        $invoice = new Invoice();
        $invoice->set_charge_id( 1 );
        $invoice->set_billable_id( 2 );

        $event = $this->createMock( Domain_Event_Interface::class );
        $invoice->record_event( $event );

        $this->wpdb->expects( $this->once() )
            ->method( 'insert' )
            ->willReturn( false );

        $dispatcher->expects( $this->never() )
            ->method( 'dispatch_all' );

        $result = $repository->save( $invoice );

        $this->assertFalse( $result );
        $this->assertTrue( $invoice->has_domain_events() );
    }

    public function test_fixture_repository_dispatches_events_on_save(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Fixture_Repository(
            db: $this->wpdb,
            dispatcher: $dispatcher
        );

        $fixture = Fixture_Factory::from_object(
            (object) array(
                'id' => 301,
            )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $fixture->record_event( $event );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 1 );

        $dispatcher->expects( $this->once() )
            ->method( 'dispatch_all' )
            ->with( array( $event ) );

        $result = $repository->save( $fixture );

        $this->assertTrue( $result );
        $this->assertFalse( $fixture->has_domain_events() );
    }

    public function test_fixture_repository_does_not_dispatch_when_save_fails(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Fixture_Repository(
            db: $this->wpdb,
            dispatcher: $dispatcher
        );

        $fixture = Fixture_Factory::from_object(
            (object) array(
                'id' => 301,
            )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $fixture->record_event( $event );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( false );

        $dispatcher->expects( $this->never() )
            ->method( 'dispatch_all' );

        $result = $repository->save( $fixture );

        $this->assertFalse( $result );
        $this->assertTrue( $fixture->has_domain_events() );
    }

    public function test_fixture_repository_dispatches_events_on_save_with_rubbers_after_commit(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Fixture_Repository(
            db: $this->wpdb,
            dispatcher: $dispatcher
        );

        $fixture = Fixture_Factory::from_object(
            (object) array(
                'id' => 302,
            )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $fixture->record_event( $event );

        $call_order = array();

        $this->wpdb->expects( $this->exactly( 2 ) )
            ->method( 'query' )
            ->willReturnCallback(
                function ( string $statement ) use ( &$call_order ) {
                    $call_order[] = $statement;
                    return true;
                }
            );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturnCallback(
                function () use ( &$call_order ) {
                    $call_order[] = 'UPDATE';
                    return 1;
                }
            );

        $dispatcher->expects( $this->once() )
            ->method( 'dispatch_all' )
            ->willReturnCallback(
                function ( array $events ) use ( &$call_order, $event ) {
                    $call_order[] = 'DISPATCH';
                    $this->assertSame( array( $event ), $events );
                }
            );

        $result = $repository->save_with_rubbers( $fixture );

        $this->assertTrue( $result );
        $this->assertSame( array( 'START TRANSACTION', 'UPDATE', 'COMMIT', 'DISPATCH' ), $call_order );
        $this->assertFalse( $fixture->has_domain_events() );
    }

    public function test_fixture_repository_save_with_rubbers_does_not_dispatch_on_rollback(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Fixture_Repository(
            db: $this->wpdb,
            dispatcher: $dispatcher
        );

        $fixture = Fixture_Factory::from_object(
            (object) array(
                'id' => 303,
            )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $fixture->record_event( $event );

        $call_order = array();

        $this->wpdb->expects( $this->exactly( 2 ) )
            ->method( 'query' )
            ->willReturnCallback(
                function ( string $statement ) use ( &$call_order ) {
                    $call_order[] = $statement;
                    return true;
                }
            );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturnCallback(
                function () use ( &$call_order ) {
                    $call_order[] = 'UPDATE';
                    return false; // update fails!
                }
            );

        $dispatcher->expects( $this->never() )
            ->method( 'dispatch_all' );

        $result = $repository->save_with_rubbers( $fixture );

        $this->assertFalse( $result );
        $this->assertSame( array( 'START TRANSACTION', 'UPDATE', 'ROLLBACK' ), $call_order );
        $this->assertTrue( $fixture->has_domain_events() );
    }

    public function test_tournament_entry_repository_does_not_dispatch_when_update_returns_false(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Tournament_Entry_Repository( $this->wpdb, $dispatcher );

        $entry = Tournament_Entry::from_object(
            (object) array(
                'id'            => 50,
                'tournament_id' => 10,
                'player_id'     => 20,
                'status'        => 1,
            )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $entry->record_event( $event );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( false );

        $dispatcher->expects( $this->never() )
            ->method( 'dispatch_all' );

        $result = $repository->save( $entry );

        $this->assertFalse( $result );
        $this->assertTrue( $entry->has_domain_events() );
    }

    public function test_tournament_entry_repository_dispatches_when_update_returns_zero(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Tournament_Entry_Repository( $this->wpdb, $dispatcher );

        $entry = Tournament_Entry::from_object(
            (object) array(
                'id'            => 50,
                'tournament_id' => 10,
                'player_id'     => 20,
                'status'        => 1,
            )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $entry->record_event( $event );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 0 );

        $dispatcher->expects( $this->once() )
            ->method( 'dispatch_all' )
            ->with( array( $event ) );

        $result = $repository->save( $entry );

        $this->assertSame( 0, $result );
        $this->assertFalse( $entry->has_domain_events() );
    }

    public function test_fixture_repository_dispatches_when_update_returns_zero(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Fixture_Repository(
            db: $this->wpdb,
            dispatcher: $dispatcher
        );

        $fixture = Fixture_Factory::from_object(
            (object) array(
                'id' => 301,
            )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $fixture->record_event( $event );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 0 );

        $dispatcher->expects( $this->once() )
            ->method( 'dispatch_all' )
            ->with( array( $event ) );

        $result = $repository->save( $fixture );

        $this->assertTrue( $result );
        $this->assertFalse( $fixture->has_domain_events() );
    }

    public function test_fixture_repository_save_with_rubbers_listener_exception_after_commit_does_not_rollback(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Fixture_Repository(
            db: $this->wpdb,
            dispatcher: $dispatcher
        );

        $fixture = Fixture_Factory::from_object(
            (object) array(
                'id' => 304,
            )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $fixture->record_event( $event );

        $call_order = array();

        $this->wpdb->expects( $this->exactly( 2 ) )
            ->method( 'query' )
            ->willReturnCallback(
                function ( string $statement ) use ( &$call_order ) {
                    $call_order[] = $statement;
                    return true;
                }
            );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturnCallback(
                function () use ( &$call_order ) {
                    $call_order[] = 'UPDATE';
                    return 1;
                }
            );

        $dispatcher->expects( $this->once() )
            ->method( 'dispatch_all' )
            ->willReturnCallback(
                function () use ( &$call_order ) {
                    $call_order[] = 'DISPATCH';
                    throw new RuntimeException( 'Listener delivery failed after persistence committed' );
                }
            );

        $this->expectException( RuntimeException::class );
        $this->expectExceptionMessage( 'Listener delivery failed after persistence committed' );

        try {
            $repository->save_with_rubbers( $fixture );
        } finally {
            $this->assertSame( array( 'START TRANSACTION', 'UPDATE', 'COMMIT', 'DISPATCH' ), $call_order );
            $this->assertFalse( in_array( 'ROLLBACK', $call_order, true ) );
            $this->assertFalse( $fixture->has_domain_events() );
        }
    }

    public function test_fixture_repository_save_with_rubbers_rolls_back_when_rubber_save_fails(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repository  = new Fixture_Repository(
            db: $this->wpdb,
            rubber_repository: $rubber_repo,
            dispatcher: $dispatcher
        );

        $fixture = Fixture_Factory::from_object(
            (object) array(
                'id' => 305,
            )
        );

        $rubber = $this->createMock( Rubber::class );
        $rubber->method( 'get_id' )->willReturn( 501 );
        $rubber->method( 'get_match_id' )->willReturn( 305 );

        $fixture->record_rubber_result(
            rubber: $rubber,
            home_points: 2.0,
            away_points: 0.0
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $fixture->record_event( $event );

        $call_order = array();

        $this->wpdb->expects( $this->exactly( 2 ) )
            ->method( 'query' )
            ->willReturnCallback(
                function ( string $statement ) use ( &$call_order ) {
                    $call_order[] = $statement;
                    return true;
                }
            );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturnCallback(
                function () use ( &$call_order ) {
                    $call_order[] = 'UPDATE';
                    return 1;
                }
            );

        $rubber_repo->expects( $this->once() )
            ->method( 'save' )
            ->with( $rubber )
            ->willReturn( false );

        $dispatcher->expects( $this->never() )
            ->method( 'dispatch_all' );

        $result = $repository->save_with_rubbers( $fixture );

        $this->assertFalse( $result );
        $this->assertSame( array( 'START TRANSACTION', 'UPDATE', 'ROLLBACK' ), $call_order );
        $this->assertTrue( $fixture->has_domain_events() );
    }

    public function test_fixture_repository_save_with_rubbers_rolls_back_when_players_save_fails(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repository  = new Fixture_Repository(
            db: $this->wpdb,
            rubber_repository: $rubber_repo,
            dispatcher: $dispatcher
        );

        $fixture = Fixture_Factory::from_object(
            (object) array(
                'id' => 306,
            )
        );

        $rubber = $this->createMock( Rubber::class );
        $rubber->method( 'get_id' )->willReturn( 502 );
        $rubber->method( 'get_match_id' )->willReturn( 306 );
        $rubber->method( 'get_players' )->willReturn( array( 10, 20 ) );

        $fixture->record_rubber_result(
            rubber: $rubber,
            home_points: 2.0,
            away_points: 0.0,
            players: array( 10, 20 )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $fixture->record_event( $event );

        $call_order = array();

        $this->wpdb->expects( $this->exactly( 2 ) )
            ->method( 'query' )
            ->willReturnCallback(
                function ( string $statement ) use ( &$call_order ) {
                    $call_order[] = $statement;
                    return true;
                }
            );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturnCallback(
                function () use ( &$call_order ) {
                    $call_order[] = 'UPDATE';
                    return 1;
                }
            );

        $rubber_repo->expects( $this->once() )
            ->method( 'save' )
            ->with( $rubber )
            ->willReturn( true );

        $rubber_repo->expects( $this->once() )
            ->method( 'save_players' )
            ->with( 502, array( 10, 20 ) )
            ->willReturn( false );

        $dispatcher->expects( $this->never() )
            ->method( 'dispatch_all' );

        $result = $repository->save_with_rubbers( $fixture );

        $this->assertFalse( $result );
        $this->assertSame( array( 'START TRANSACTION', 'UPDATE', 'ROLLBACK' ), $call_order );
        $this->assertTrue( $fixture->has_domain_events() );
    }

    public function test_fixture_repository_save_with_rubbers_rolls_back_and_rethrows_on_persistence_exception(): void {
        $dispatcher = $this->createMock( Domain_Event_Dispatcher_Interface::class );
        $repository = new Fixture_Repository(
            db: $this->wpdb,
            dispatcher: $dispatcher
        );

        $fixture = Fixture_Factory::from_object(
            (object) array(
                'id' => 307,
            )
        );

        $event = $this->createMock( Domain_Event_Interface::class );
        $fixture->record_event( $event );

        $call_order = array();

        $this->wpdb->expects( $this->exactly( 2 ) )
            ->method( 'query' )
            ->willReturnCallback(
                function ( string $statement ) use ( &$call_order ) {
                    $call_order[] = $statement;
                    return true;
                }
            );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturnCallback(
                function () {
                    throw new RuntimeException( 'Database connection dropped during update' );
                }
            );

        $dispatcher->expects( $this->never() )
            ->method( 'dispatch_all' );

        $this->expectException( RuntimeException::class );
        $this->expectExceptionMessage( 'Database connection dropped during update' );

        try {
            $repository->save_with_rubbers( $fixture );
        } finally {
            $this->assertSame( array( 'START TRANSACTION', 'ROLLBACK' ), $call_order );
            $this->assertTrue( $fixture->has_domain_events() );
        }
    }

    public function test_repositories_with_null_dispatcher_save_successfully_and_retain_events(): void {
        $tournament_repo = new Tournament_Entry_Repository( $this->wpdb, null );
        $invoice_repo    = new Invoice_Repository( $this->wpdb, null );
        $fixture_repo    = new Fixture_Repository( db: $this->wpdb, dispatcher: null );

        $entry = new Tournament_Entry();
        $entry->set_tournament_id( 10 );
        $entry->set_player_id( 20 );
        $entry->set_status( 1 );
        $entry->record_event( new Tournament_Entry_Accepted_Event( 0, 10, 20, null, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );

        $invoice = new Invoice();
        $invoice->set_charge_id( 1 );
        $invoice->set_billable_id( 2 );
        $invoice->set_billable_type( 'club' );
        $invoice->record_event( new Invoice_Issued_Event( 0, 1001, 2, 'club', null, null, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );

        $fixture = Fixture_Factory::from_object(
            (object) array(
                'id' => 308,
            )
        );
        $fixture->record_event( new Fixture_Scheduled_Event( 308, 1, 1, 2, '2026-01-01', null, null, null, new \DateTimeImmutable( '2026-01-15 10:00:00' ) ) );

        $this->wpdb->insert_id = 991;
        $this->wpdb->expects( $this->exactly( 2 ) )
            ->method( 'insert' )
            ->willReturn( 1 );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 1 );

        $entry_result = $tournament_repo->save( $entry );
        $this->assertSame( 991, $entry_result );
        $this->assertTrue( $entry->has_domain_events() );

        $invoice_result = $invoice_repo->save( $invoice );
        $this->assertTrue( $invoice_result );
        $this->assertTrue( $invoice->has_domain_events() );

        $fixture_result = $fixture_repo->save( $fixture );
        $this->assertNotFalse( $fixture_result );
        $this->assertTrue( $fixture->has_domain_events() );
    }

    public function test_end_to_end_repository_save_dispatches_to_real_dispatcher_and_listener(): void {
        $dispatcher = new Simple_Domain_Event_Dispatcher();
        $received_events = array();

        $entry = new Tournament_Entry();
        $entry->set_tournament_id( 1 );
        $entry->set_player_id( 2 );
        $entry->set_status( 1 );

        $event1 = new Tournament_Entry_Accepted_Event( 0, 1, 2, null, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $event2 = new Tournament_Entry_Withdrawn_Event( 0, 1, 2, 'withdrawn', new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry->record_event( $event1 );
        $entry->record_event( $event2 );

        $listener = function ( Domain_Event_Interface $event ) use ( &$received_events ) {
            $received_events[] = $event;
        };
        $dispatcher->subscribe( Tournament_Entry_Accepted_Event::class, $listener );
        $dispatcher->subscribe( Tournament_Entry_Withdrawn_Event::class, $listener );

        $repository = new Tournament_Entry_Repository( $this->wpdb, $dispatcher );

        $this->wpdb->insert_id = 777;
        $this->wpdb->expects( $this->once() )
            ->method( 'insert' )
            ->willReturn( 1 );

        $result = $repository->save( $entry );

        $this->assertSame( 777, $result );
        $this->assertCount( 2, $received_events );
        $this->assertSame( array( $event1, $event2 ), $received_events );
        $this->assertFalse( $entry->has_domain_events() );
    }
}
