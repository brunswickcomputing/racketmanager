<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Club\Club_Player;
use Racketmanager\Domain\Club\Events\Club_Player_Registered_Event;
use Racketmanager\Domain\DTO\Player\Player_Hydration_DTO;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Domain_Event_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Repositories\Club_Repository;
use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface;
use Racketmanager\Repositories\Player_Repository;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Tests\Support\Fixed_Clock;

final class Registration_Service_Test extends TestCase {

    public function test_register_player_to_club_dispatches_pending_event_when_confirmation_is_manual(): void {
        $app = $this->createStub( Option_Service::class );
        $app->method( 'get_options' )->willReturn( [ 'rosterConfirmation' => 'manual', 'rosterConfirmationEmail' => '' ] );

        $club_player_repo = $this->createMock( Registration_Repository_Interface::class );
        $player_repo      = $this->createMock( Player_Repository::class );
        $club_repo        = $this->createMock( Club_Repository::class );
        $player_service   = $this->createStub( Player_Service::class );
        $mailer           = $this->createStub( Mailer_Interface::class );
        $dispatcher       = $this->createMock( Domain_Event_Dispatcher_Interface::class );

        $club = $this->createStub( Club::class );
        $club_repo->expects( $this->once() )->method( 'find_by_id' )->with( 5 )->willReturn( $club );

        $player_data = (object) [ 'id' => 20, 'display_name' => 'Jane Doe' ];
        $player      = new Player( Player_Hydration_DTO::from_object( $player_data ) );
        $player_service->method( 'validate_player' )->willReturn( $player_data );
        $player_repo->expects( $this->once() )->method( 'find' )->with( 20 )->willReturn( $player );

        $club_player_repo->expects( $this->once() )->method( 'find_by_club_and_player' )->with( 5, 20 )->willReturn( null );
        $club_player_repo->expects( $this->once() )->method( 'save' );

        $dispatched_events = [];
        $dispatcher->expects( $this->once() )
            ->method( 'dispatch' )
            ->willReturnCallback(
                function ( Domain_Event_Interface $event ) use ( &$dispatched_events ) {
                    $dispatched_events[] = $event;
                }
            );

        $service = new Registration_Service(
            option_service: $app,
            club_player_repository: $club_player_repo,
            player_repository: $player_repo,
            club_repository: $club_repo,
            player_service: $player_service,
            mailer: $mailer,
            clock: $this->createStub( Clock_Interface::class ),
            event_dispatcher: $dispatcher
        );

        $msg = $service->register_player_to_club( 5, 1, [] );

        $this->assertSame( 'Player registration pending', $msg );
        $this->assertCount( 1, $dispatched_events );
        $this->assertInstanceOf( Club_Player_Registered_Event::class, $dispatched_events[0] );
        $this->assertSame( 5, $dispatched_events[0]->club_id );
        $this->assertSame( 20, $dispatched_events[0]->player_id );
        $this->assertSame( 1, $dispatched_events[0]->registered_by_user_id );
        $this->assertSame( 'pending', $dispatched_events[0]->status );
    }

    public function test_register_player_to_club_dispatches_approved_event_when_confirmation_is_auto(): void {
        $app = $this->createStub( Option_Service::class );
        $app->method( 'get_options' )->willReturn( [ 'rosterConfirmation' => 'auto', 'rosterConfirmationEmail' => '' ] );

        $club_player_repo = $this->createMock( Registration_Repository_Interface::class );
        $player_repo      = $this->createMock( Player_Repository::class );
        $club_repo        = $this->createMock( Club_Repository::class );
        $player_service   = $this->createStub( Player_Service::class );
        $mailer           = $this->createStub( Mailer_Interface::class );
        $dispatcher       = $this->createMock( Domain_Event_Dispatcher_Interface::class );

        $club = $this->createStub( Club::class );
        $club_repo->expects( $this->once() )->method( 'find_by_id' )->with( 5 )->willReturn( $club );

        $player_data = (object) [ 'id' => 20, 'display_name' => 'Jane Doe' ];
        $player      = new Player( Player_Hydration_DTO::from_object( $player_data ) );
        $player_service->method( 'validate_player' )->willReturn( $player_data );
        $player_repo->expects( $this->once() )->method( 'find' )->with( 20 )->willReturn( $player );

        $club_player_repo->expects( $this->once() )->method( 'find_by_club_and_player' )->with( 5, 20 )->willReturn( null );

        $created_registration = Club_Player::from_object(
            (object) [
                'id'             => 100,
                'club_id'        => 5,
                'player_id'      => 20,
                'status'         => 'pending',
                'requested_date' => '2026-01-01',
                'requested_user' => 1,
            ]
        );

        $club_player_repo->expects( $this->once() )->method( 'find' )->with( 0 )->willReturn( $created_registration );
        // Saved twice: once initially, once upon approval
        $club_player_repo->expects( $this->exactly( 2 ) )->method( 'save' );

        $dispatched_events = [];
        $dispatcher->expects( $this->once() )
            ->method( 'dispatch' )
            ->willReturnCallback(
                function ( Domain_Event_Interface $event ) use ( &$dispatched_events ) {
                    $dispatched_events[] = $event;
                }
            );

        $service = new Registration_Service(
            option_service: $app,
            club_player_repository: $club_player_repo,
            player_repository: $player_repo,
            club_repository: $club_repo,
            player_service: $player_service,
            mailer: $mailer,
            clock: $this->createStub( Clock_Interface::class ),
            event_dispatcher: $dispatcher
        );

        $msg = $service->register_player_to_club( 5, 1, [] );

        $this->assertSame( 'Player added to club', $msg );
        $this->assertCount( 1, $dispatched_events );
        $this->assertInstanceOf( Club_Player_Registered_Event::class, $dispatched_events[0] );
        $this->assertSame( 5, $dispatched_events[0]->club_id );
        $this->assertSame( 20, $dispatched_events[0]->player_id );
        $this->assertSame( 1, $dispatched_events[0]->registered_by_user_id );
        $this->assertSame( 'approved', $dispatched_events[0]->status );
    }

    public function test_approve_registration_stamps_the_injected_clock_time(): void {
        $registration = Club_Player::from_object( (object) [ 'id' => 100, 'club_id' => 5, 'player_id' => 20, 'status' => 'pending' ] );

        $club_player_repo = $this->createMock( Registration_Repository_Interface::class );
        $club_player_repo->expects( $this->once() )->method( 'find' )->with( 100 )->willReturn( $registration );
        $club_player_repo->expects( $this->once() )->method( 'save' )->with( $registration );

        $service = $this->service_with_clock( $club_player_repo, new Fixed_Clock( '2026-03-01 12:34:56' ) );

        $service->approve_registration( 100, 7 );

        $this->assertSame( 'approved', $registration->get_status() );
        $this->assertSame( 7, $registration->created_user );
        $this->assertSame( '2026-03-01 12:34:56', $registration->created_date );
    }

    /**
     * Removal stamps the removing user and the injected clock time
     */
    public function test_remove_registration_stamps_the_injected_clock_time(): void {
        $registration = Club_Player::from_object( (object) [ 'id' => 100, 'club_id' => 5, 'player_id' => 20, 'status' => 'pending' ] );

        $club_player_repo = $this->createMock( Registration_Repository_Interface::class );
        $club_player_repo->expects( $this->once() )->method( 'find' )->with( 100 )->willReturn( $registration );
        $club_player_repo->expects( $this->once() )->method( 'save' )->with( $registration );

        $service = $this->service_with_clock( $club_player_repo, new Fixed_Clock( '2026-07-15 08:00:00' ) );

        $service->remove_registration( 100, 9 );

        $this->assertTrue( $registration->is_removed() );
        $this->assertSame( 9, $registration->removed_user );
        $this->assertSame( '2026-07-15 08:00:00', $registration->removed_date );
    }

    private function service_with_clock( Registration_Repository_Interface $club_player_repo, Fixed_Clock $clock ): Registration_Service {
        return new Registration_Service(
            option_service: $this->createStub( Option_Service::class ),
            club_player_repository: $club_player_repo,
            player_repository: $this->createStub( Player_Repository::class ),
            club_repository: $this->createStub( Club_Repository::class ),
            player_service: $this->createStub( Player_Service::class ),
            mailer: $this->createStub( Mailer_Interface::class ),
            clock: $clock,
            event_dispatcher: null
        );
    }

    public function test_is_player_registered_true_when_row_found_and_false_when_null(): void {
        $row  = $this->createStub( Club_Player::class );
        $repo = $this->createMock( Registration_Repository_Interface::class );
        $repo->expects( $this->exactly( 2 ) )->method( 'find_by_club_and_player' )
            ->willReturnCallback( static fn( int $club, int $player ) => ( 5 === $club && 7 === $player ) ? $row : null );
        $service = $this->service_with_clock( $repo, new Fixed_Clock( '2027-01-01 10:00:00' ) );

        $this->assertTrue( $service->is_player_registered( 5, 7 ) );
        $this->assertFalse( $service->is_player_registered( 5, 8 ) );
    }

    /**
     * Build a service for the playerId branch.
     *
     * @return array{0: Registration_Service, 1: \PHPUnit\Framework\MockObject\MockObject, 2: \PHPUnit\Framework\MockObject\MockObject, 3: \PHPUnit\Framework\MockObject\MockObject}
     */
    private function build_existing_player_service( ?Player $found, bool $already_registered ): array {
        $app = $this->createStub( Option_Service::class );
        $app->method( 'get_options' )->willReturn( [ 'rosterConfirmation' => 'manual', 'rosterConfirmationEmail' => '' ] );
        $club_player_repo = $this->createMock( Registration_Repository_Interface::class );
        $player_repo      = $this->createStub( Player_Repository::class );
        $club_repo        = $this->createStub( Club_Repository::class );
        $player_service   = $this->createMock( Player_Service::class );
        $club_repo->method( 'find_by_id' )->willReturn( $this->createStub( Club::class ) );
        $player_repo->method( 'find' )->willReturn( $found );
        $club_player_repo->method( 'find_by_club_and_player' )->willReturn( $already_registered ? $this->createStub( Club_Player::class ) : null );
        $service = new Registration_Service(
            option_service: $app,
            club_player_repository: $club_player_repo,
            player_repository: $player_repo,
            club_repository: $club_repo,
            player_service: $player_service,
            mailer: $this->createStub( Mailer_Interface::class ),
            clock: $this->createStub( Clock_Interface::class ),
            event_dispatcher: $this->createStub( Domain_Event_Dispatcher_Interface::class )
        );
        return [ $service, $player_service, $club_player_repo, $player_repo ];
    }

    private function existing_player(): Player {
        return new Player( Player_Hydration_DTO::from_object( (object) [ 'id' => 20, 'display_name' => 'Jane Doe' ] ) );
    }

    public function test_register_with_player_id_updates_and_does_not_add(): void {
        [ $service, $player_service, $club_player_repo ] = $this->build_existing_player_service( $this->existing_player(), false );
        $validated = (object) [ 'id' => 20, 'firstname' => 'Jane' ];
        $player_service->expects( $this->once() )->method( 'validate_player' )->willReturn( $validated );
        $player_service->expects( $this->never() )->method( 'add_player' );
        $player_service->expects( $this->once() )->method( 'update_player' )->with( 20, $validated );
        $club_player_repo->expects( $this->once() )->method( 'save' );

        $this->assertSame( 'Player registration pending', $service->register_player_to_club( 5, 1, [ 'playerId' => '20' ] ) );
    }

    public function test_register_with_player_id_treats_no_changes_as_success(): void {
        [ $service, $player_service, $club_player_repo ] = $this->build_existing_player_service( $this->existing_player(), false );
        $player_service->method( 'validate_player' )->willReturn( (object) [ 'id' => 20 ] );
        $player_service->expects( $this->never() )->method( 'add_player' );
        $player_service->method( 'update_player' )->willThrowException( new \Racketmanager\Domain\Player\Exceptions\Player_Not_Updated_Exception( 'No changes to update', \Racketmanager\Domain\Player\Exceptions\Player_Not_Updated_Exception::NO_CHANGES ) );
        $club_player_repo->expects( $this->once() )->method( 'save' );

        $this->assertSame( 'Player registration pending', $service->register_player_to_club( 5, 1, [ 'playerId' => 20 ] ) );
    }

    public function test_register_with_unknown_player_id_throws_not_found(): void {
        [ $service, $player_service, $club_player_repo ] = $this->build_existing_player_service( null, false );
        $player_service->expects( $this->never() )->method( 'validate_player' );
        $player_service->expects( $this->never() )->method( 'update_player' );
        $club_player_repo->expects( $this->never() )->method( 'save' );

        $this->expectException( \Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception::class );
        $service->register_player_to_club( 5, 1, [ 'playerId' => 99 ] );
    }

    public function test_register_with_player_id_already_in_club_rejected_before_update(): void {
        [ $service, $player_service, $club_player_repo ] = $this->build_existing_player_service( $this->existing_player(), true );
        $player_service->method( 'validate_player' )->willReturn( (object) [ 'id' => 20 ] );
        $player_service->expects( $this->never() )->method( 'update_player' );
        $player_service->expects( $this->never() )->method( 'add_player' );
        $club_player_repo->expects( $this->never() )->method( 'save' );

        $this->expectException( \Racketmanager\Domain\Player\Exceptions\Player_Already_Registered_Exception::class );
        $service->register_player_to_club( 5, 1, [ 'playerId' => 20 ] );
    }

    public function test_register_with_player_id_propagates_real_update_failure(): void {
        [ $service, $player_service, $club_player_repo ] = $this->build_existing_player_service( $this->existing_player(), false );
        $player_service->expects( $this->once() )->method( 'validate_player' )->willReturn( (object) [ 'id' => 20 ] );
        $player_service->expects( $this->once() )->method( 'update_player' )->willThrowException( new \Racketmanager\Domain\Player\Exceptions\Player_Not_Updated_Exception( 'Email in use' ) );
        $club_player_repo->expects( $this->never() )->method( 'save' );

        $this->expectException( \Racketmanager\Domain\Player\Exceptions\Player_Not_Updated_Exception::class );
        $service->register_player_to_club( 5, 1, [ 'playerId' => 20 ] );
    }

    public function test_register_with_player_id_fills_blank_fields_from_stored_player(): void {
        $stored = new Player( Player_Hydration_DTO::from_object( (object) [ 'id' => 20, 'display_name' => 'Jane Doe', 'user_email' => 'jane@example.com', 'contactno' => '0123', 'btm' => '555' ] ) );
        [ $service, $player_service, $club_player_repo ] = $this->build_existing_player_service( $stored, false );
        $club_player_repo->expects( $this->once() )->method( 'save' );
        $player_service->expects( $this->once() )->method( 'validate_player' )
            ->with( $this->callback( static fn( array $r ): bool => 'jane@example.com' === $r['email'] && '0123' === $r['contactno'] && 20 === $r['playerId'] && ! isset( $r['locked'] ) ) )
            ->willReturn( (object) [ 'id' => 20 ] );

        $service->register_player_to_club( 5, 1, [ 'playerId' => 20, 'btm' => '555', 'email' => '' ] );
    }

    public function test_register_with_player_id_rejects_btm_mismatch(): void {
        $stored = new Player( Player_Hydration_DTO::from_object( (object) [ 'id' => 20, 'display_name' => 'Jane Doe', 'btm' => '555' ] ) );
        [ $service, $player_service, $club_player_repo ] = $this->build_existing_player_service( $stored, false );
        $player_service->expects( $this->never() )->method( 'update_player' );
        $club_player_repo->expects( $this->never() )->method( 'save' );

        $this->expectException( \Racketmanager\Domain\Shared\Validation_Failed_Exception::class );
        $service->register_player_to_club( 5, 1, [ 'playerId' => 20, 'btm' => '999' ] );
    }
}
