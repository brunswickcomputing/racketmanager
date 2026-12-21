<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Tournament_Message_Lookup;
use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Shared\Exceptions\Database_Operation_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Domain\Shared\Date_Util;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Application\Tournament\DTO\Tournament_Finals_Config_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Request_DTO;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Repositories\Charge_Repository;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Player_Stats_Service;
use Racketmanager\Services\Tournament_Service;

require_once __DIR__ . '/../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Service_Test extends TestCase {

    private function capture_validation( callable $operation ): ?Validation_Failed_Exception {
        try {
            $operation();
        } catch ( Validation_Failed_Exception $e ) {
            return $e;
        }
        return null;
    }

    public function test_add_tournament_accepts_integer_venue_and_reaches_persistence(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->expects( self::once() )
            ->method( 'save_with_charge' )
            ->willThrowException( new Database_Operation_Exception( 'Persistence reached' ) );

        $result = $this->capture_validation( fn() => $this->make_tournament_service( $repository )->add_tournament( $this->make_tournament_request( 12 ) ) );

        self::assertInstanceOf( Validation_Failed_Exception::class, $result );
        self::assertSame( 'database_error', array_key_first( $result->errors ) );
    }

    public function test_add_tournament_rejects_missing_venue(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->expects( self::never() )->method( 'save_with_charge' );

        $result = $this->capture_validation( fn() => $this->make_tournament_service( $repository )->add_tournament( $this->make_tournament_request( null ) ) );

        self::assertInstanceOf( Validation_Failed_Exception::class, $result );
        self::assertSame( 'venue', array_key_first( $result->errors ) );
        self::assertSame( [ 'venue_required' ], $result->messages );
    }

    public function test_add_tournament_surfaces_every_field_error_in_raised_order(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->expects( self::never() )->method( 'save_with_charge' );

        $result = $this->capture_validation(
            fn() => $this->make_tournament_service( $repository )->add_tournament(
                Tournament_Request_Factory::tournament(
                    [
                        'tournamentName' => '',
                        'competition_id' => 1,
                        'season'         => '2026',
                        'venue'          => null,
                        'grade'          => '',
                        'num_entries'    => 32,
                        'dateOpen'       => '2026-01-01',
                        'dateClose'      => '2026-01-10',
                        'dateWithdraw'   => '2026-01-15',
                        'dateStart'      => '2026-02-01',
                        'dateEnd'        => '2026-02-10',
                    ]
                )
            )
        );

        self::assertInstanceOf( Validation_Failed_Exception::class, $result );
        self::assertSame( [ 'tournamentName', 'venue', 'grade' ], array_keys( $result->errors ) );
        self::assertSame(
            [ 'name_required', 'venue_required', 'grade_required' ],
            $result->messages
        );
        self::assertSame( 400, $result->getCode() );
    }

    public function test_set_tournament_information_propagates_tournament_not_found(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->method( 'find_by_id' )->willReturn( null );
        $repository->expects( self::never() )->method( 'save' );

        $this->expectException( Tournament_Not_Found_Exception::class );

        $this->make_tournament_service( $repository )->set_tournament_information( 5, new \Racketmanager\Application\Tournament\DTO\Tournament_Information_Request_DTO() );
    }

    public function test_set_tournament_information_returns_repository_save_result(): void {
        foreach ( [ true, false ] as $saved ) {
            $repository = $this->createMock( Tournament_Repository_Interface::class );
            $repository->method( 'find_by_id' )->willReturn( new Tournament() );
            $repository->expects( self::once() )->method( 'save' )->willReturn( $saved );

            $result = $this->make_tournament_service( $repository )->set_tournament_information( 5, new \Racketmanager\Application\Tournament\DTO\Tournament_Information_Request_DTO( parking: 'Car park' ) );

            self::assertSame( $saved, $result );
        }
    }

    public function test_add_tournament_maps_invalid_date_order_to_validation_exception_without_saving(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->expects( self::never() )->method( 'save_with_charge' );

        $result = $this->capture_validation(
            fn() => $this->make_tournament_service( $repository )->add_tournament(
                Tournament_Request_Factory::tournament(
                    [
                        'tournamentName' => 'Tournament Test',
                        'competition_id' => 1,
                        'season'         => '2026',
                        'venue'          => 12,
                        'grade'          => '3',
                        'num_entries'    => 32,
                        'dateOpen'       => '2026-06-01',
                        'dateClose'      => '2026-07-15',
                        'dateWithdraw'   => '2026-07-20',
                        'dateStart'      => '2026-06-01',
                        'dateEnd'        => '2026-06-10',
                    ]
                )
            )
        );

        self::assertInstanceOf( Validation_Failed_Exception::class, $result );
        self::assertSame( 'date_start', array_key_first( $result->errors ) );
        self::assertSame( 'Start date must be after withdrawal date', $result->errors['date_start'] );
    }

    public function test_add_tournament_maps_equal_dates_to_field_specific_validation_exception(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->expects( self::never() )->method( 'save_with_charge' );

        $result = $this->capture_validation(
            fn() => $this->make_tournament_service( $repository )->add_tournament(
                Tournament_Request_Factory::tournament(
                    [
                        'tournamentName' => 'Tournament Test',
                        'competition_id' => 1,
                        'season'         => '2026',
                        'venue'          => 12,
                        'grade'          => '3',
                        'num_entries'    => 32,
                        'dateOpen'       => '2026-06-01',
                        'dateClose'      => '2026-06-01',
                        'dateWithdraw'   => '2026-07-20',
                        'dateStart'      => '2026-08-01',
                        'dateEnd'        => '2026-08-10',
                    ]
                )
            )
        );

        self::assertInstanceOf( Validation_Failed_Exception::class, $result );
        self::assertSame( 'date_closing', array_key_first( $result->errors ) );
        self::assertSame( 'Closing date must be after open date', $result->errors['date_closing'] );
    }

    public function test_add_tournament_maps_malformed_calendar_date_to_field_specific_validation_exception_without_saving(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->expects( self::never() )->method( 'save_with_charge' );

        $result = $this->capture_validation(
            fn() => $this->make_tournament_service( $repository )->add_tournament(
                Tournament_Request_Factory::tournament(
                    [
                        'tournamentName' => 'Tournament Test',
                        'competition_id' => 1,
                        'season'         => '2026',
                        'venue'          => 12,
                        'grade'          => '3',
                        'num_entries'    => 32,
                        'dateOpen'       => '2026-02-01',
                        'dateClose'      => '2026-02-30',
                        'dateWithdraw'   => '2026-03-01',
                        'dateStart'      => '2026-03-10',
                        'dateEnd'        => '2026-03-20',
                    ]
                )
            )
        );

        self::assertInstanceOf( Validation_Failed_Exception::class, $result );
        self::assertSame( 'date_closing', array_key_first( $result->errors ) );
        self::assertSame( 'date_format_invalid', $result->errors['date_closing'] );
        self::assertSame( 'date_format_invalid', $result->codes['date_closing'] );
        self::assertSame( array( 'type' => 'closing' ), $result->contexts['date_closing'] );
    }

    public function test_update_tournament_accepts_integer_venue_and_reaches_persistence(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 42 )
            ->willReturn( $this->createStub( Tournament::class ) );
        $repository->expects( self::once() )
            ->method( 'save_with_charge' )
            ->willThrowException( new Database_Operation_Exception( 'Persistence reached' ) );

        $result = $this->capture_validation( fn() => $this->make_tournament_service( $repository )->update_tournament( $this->make_tournament_request( 12, 42 ) ) );

        self::assertInstanceOf( Validation_Failed_Exception::class, $result );
        self::assertSame( 'database_error', array_key_first( $result->errors ) );
    }

    public function test_update_tournament_rejects_missing_venue(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 42 )
            ->willReturn( $this->createStub( Tournament::class ) );
        $repository->expects( self::never() )->method( 'save_with_charge' );

        $result = $this->capture_validation( fn() => $this->make_tournament_service( $repository )->update_tournament( $this->make_tournament_request( null, 42 ) ) );

        self::assertInstanceOf( Validation_Failed_Exception::class, $result );
        self::assertSame( 'venue', array_key_first( $result->errors ) );
        self::assertSame( [ 'venue_required' ], $result->messages );
        self::assertSame( array( 'venue' => 'venue_required' ), $result->codes );
    }

    public function test_update_tournament_rejects_unavailable_entry_events_without_saving(): void {
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $tournament            = $this->make_entry_tournament( null );
        $tournament->set_id( 42 );
        $tournament_repository->expects( self::atLeastOnce() )->method( 'find_by_id' )->with( 42 )->willReturn( $tournament );
        $tournament_repository->expects( self::never() )->method( 'save_with_charge' );

        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->method( 'get_by_id' )->willReturn( $this->createStub( \Racketmanager\Domain\Competition\Competition::class ) );
        $competition_service->expects( self::atLeastOnce() )->method( 'get_events_for_competition' )
            ->with( 1, '2026' )
            ->willReturn( array( (object) array( 'id' => 101 ) ) );

        $result = $this->capture_validation(
            fn() => $this->make_entry_service( $competition_service, $tournament_repository )
            ->update_tournament( $this->make_tournament_request( 12, 42, array( 999 ) ) )
        );

        self::assertInstanceOf( Validation_Failed_Exception::class, $result );
        self::assertSame( 'tournament_entry_events', array_key_first( $result->errors ) );
    }

    public function test_update_tournament_passes_valid_and_empty_entry_event_allowlists_to_repository(): void {
        foreach ( array( array( 101 ), array() ) as $entry_events ) {
            $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
            $tournament            = $this->make_entry_tournament( null );
            $tournament->set_id( 42 );
            $tournament_repository->expects( self::atLeastOnce() )->method( 'find_by_id' )->with( 42 )->willReturn( $tournament );
            $tournament_repository->expects( self::once() )
                ->method( 'save_with_charge' )
                ->with(
                    self::callback(
                        static function ( Tournament $saved_tournament ) use ( $entry_events ): bool {
                            self::assertSame( $entry_events, $saved_tournament->get_allowlist_event_ids( true ) );
                            return true;
                        }
                    ),
                    self::anything(),
                    self::anything()
                )
                ->willThrowException( new Database_Operation_Exception( 'Persistence reached' ) );

            $competition_service = $this->createMock( Competition_Service::class );
            $competition_service->method( 'get_by_id' )->willReturn( $this->createStub( \Racketmanager\Domain\Competition\Competition::class ) );
            $competition_service->expects( self::atLeastOnce() )->method( 'get_events_for_competition' )
                ->with( 1, '2026' )
                ->willReturn( array( (object) array( 'id' => 101 ) ) );

            $result = $this->capture_validation(
                fn() => $this->make_entry_service( $competition_service, $tournament_repository )
                ->update_tournament( $this->make_tournament_request( 12, 42, $entry_events ) )
            );

            self::assertInstanceOf( Validation_Failed_Exception::class, $result );
            self::assertSame( 'database_error', array_key_first( $result->errors ) );
        }
    }

    public function test_bulk_remove_tournaments_success(): void {
        $repo    = $this->createMock( Tournament_Repository_Interface::class );
        $service = $this->get_mocked_service( $repo );

        $service->expects( self::exactly( 2 ) )
                ->method( 'remove_tournament' )
                ->willReturnMap(
                    [
                        [ 123, true ],
                        [ 456, true ],
                    ]
                );

        $result = $service->bulk_remove_tournaments( [ 123, 456 ] );

        $expected_message = Tournament_Message_Lookup::tournament_deleted( 123 ) . '<br>' . Tournament_Message_Lookup::tournament_deleted( 456 );
        self::assertEquals( $expected_message, $result['message'] );
        self::assertFalse( $result['message_type'] );
    }

    public function test_notify_finalists_for_tournament_throws_when_confirmation_email_is_empty(): void {
        $option_service = $this->createMock( Option_Service::class );
        $option_service->expects( self::once() )
            ->method( 'get_confirmation_email' )
            ->with( 'tournament' )
            ->willReturn( '' );

        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( self::never() )->method( 'send' );

        $service = $this->get_finalist_notification_service( $mailer, $option_service, [ $this->make_finalist( 'Jane Doe', 'jane.doe@example.com' ) ] );

        $this->expectException( Invalid_Argument_Exception::class );

        $service->notify_finalists_for_tournament( 1 );
    }

    public function test_notify_finalists_for_tournament_sends_from_confirmation_email(): void {
        $option_service = $this->createMock( Option_Service::class );
        $option_service->expects( self::once() )
            ->method( 'get_confirmation_email' )
            ->with( 'tournament' )
            ->willReturn( 'tournament@example.com' );

        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( self::once() )
            ->method( 'send' )
            ->with(
                'Jane Doe <jane.doe@example.com>',
                self::anything(),
                self::anything(),
                self::callback( fn( array $headers ) => str_contains( implode( "\n", $headers ), 'Tournament Secretary <tournament@example.com>' ) )
            );

        $service = $this->get_finalist_notification_service( $mailer, $option_service, [ $this->make_finalist( 'Jane Doe', 'jane.doe@example.com' ) ] );

        self::assertTrue( $service->notify_finalists_for_tournament( 1 ) );
    }

    private function make_finalist( string $display_name, string $email ): Player {
        return Player_Test_Factory::create( display_name: $display_name, email: $email );
    }

    private function get_finalist_notification_service( Mailer_Interface $mailer, Option_Service $option_service, array $finalists ): MockObject|Tournament_Service {
        $tournament       = $this->createStub( Tournament::class );
        $tournament->method( 'get_name' )->willReturn( 'Spring Open' );
        $tournament->method( 'get_id' )->willReturn( 1 );
        $tournament->method( 'get_start_time' )->willReturn( '2026-06-01 10:00:00' );
        $tournament->method( 'get_time_increment' )->willReturn( '00:30:00' );
        $tournament->method( 'get_order_of_play' )->willReturn( [] );

        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $tournament_repository->method( 'find_finalists_for_tournament' )->willReturn( $finalists );

        $view_renderer = $this->createStub( View_Renderer_Interface::class );
        $view_renderer->method( 'render_to_string' )->willReturn( 'finalists email body' );

        $service = $this->getMockBuilder( Tournament_Service::class )
            ->setConstructorArgs(
                [
                    $view_renderer,
                    $tournament_repository,
                    $this->createMock( Charge_Repository::class ),
                    $this->createMock( Event_Repository_Interface::class ),
                    $this->createMock( Fixture_Service::class ),
                    $this->createMock( League_Team_Repository_Interface::class ),
                    $this->createMock( Tournament_Entry_Repository_Interface::class ),
                    $this->createMock( Competition_Service::class ),
                    $this->createMock( Player_Service::class ),
                    $this->createMock( Player_Stats_Service::class ),
                    $this->createMock( Club_Service::class ),
                    $this->createMock( Finance_Service::class ),
                    $this->createMock( League_Service::class ),
                    $mailer,
                    $option_service,
                    $this->createMock( \Racketmanager\Domain\Ports\Clock_Interface::class ),
                    null,
                ]
            )
            ->onlyMethods( [ 'get_tournament' ] )
            ->getMock();
        $service->expects( self::once() )->method( 'get_tournament' )->willReturn( $tournament );

        return $service;
    }

    private function get_mocked_service( $tournament_repository ): MockObject|Tournament_Service {
        return $this->getMockBuilder( Tournament_Service::class )
                    ->setConstructorArgs(
                        [
                            $this->createMock( View_Renderer_Interface::class ),
                            $tournament_repository,
                            $this->createMock( Charge_Repository::class ),
                            $this->createMock( Event_Repository_Interface::class ),
                            $this->createMock( Fixture_Service::class ),
                            $this->createMock( League_Team_Repository_Interface::class ),
                            $this->createMock( Tournament_Entry_Repository_Interface::class ),
                            $this->createMock( Competition_Service::class ),
                            $this->createMock( Player_Service::class ),
                            $this->createMock( Player_Stats_Service::class ),
                            $this->createMock( Club_Service::class ),
                            $this->createMock( Finance_Service::class ),
                            $this->createMock( League_Service::class ),
                            $this->createMock( Mailer_Interface::class ),
                            $this->createMock( Option_Service::class ),
                            $this->createMock( \Racketmanager\Domain\Ports\Clock_Interface::class ),
                        ]
                    )
                    ->onlyMethods( [ 'remove_tournament' ] )
                    ->getMock();
    }

    private function call_service( object $target, string $method, mixed ...$args ): mixed {
        try {
            return $target->$method( ...$args );
        } catch ( \Racketmanager\Domain\Shared\Validation_Failed_Exception $e ) {
            return $e;
        }
    }

    public function test_finals_plan_validation_returns_field_coded_errors(): void {
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $tournament_repository->method( 'find_by_id' )->willReturn( $this->createStub( Tournament::class ) );
        $service = $this->get_mocked_service( $tournament_repository );

        $result = $this->call_service( $service, 'set_finals_config_for_tournament', 3, Tournament_Request_Factory::finals_config( [] ) );

        self::assertInstanceOf( \Racketmanager\Domain\Shared\Validation_Failed_Exception::class, $result );
        self::assertSame( [ 'start_time', 'numCourtsAvailable', 'timeIncrement' ], array_keys( $result->errors ) );
        self::assertSame(
            [
                'start_time_must_be_specified',
                'you_must_specify_the_number_of_courts_available',
                'time_increment_must_be_specified',
            ],
            $result->messages
        );
    }

    public function test_bulk_remove_tournaments_with_not_found(): void {
        $repo    = $this->createMock( Tournament_Repository_Interface::class );
        $service = $this->get_mocked_service( $repo );

        $service->expects( self::exactly( 2 ) )
                ->method( 'remove_tournament' )
                ->willReturnCallback(
                    function ( $id ) {
                        if ( 123 === $id ) {
                              return true;
                        }
                        throw new Tournament_Not_Found_Exception( "Not found $id" ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                    }
                );

        $result = $service->bulk_remove_tournaments( [ 123, 456 ] );

        $expected_message = Tournament_Message_Lookup::tournament_deleted( 123 ) . '<br>Not found 456';
        self::assertEquals( $expected_message, $result['message'] );
        self::assertTrue( $result['message_type'] );
    }

    public function test_tournament_scheduling_preserves_dates_arguments_and_clears_previous_events(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 42 );
        $tournament->method( 'get_open_date' )->willReturn( '2026-04-15' );
        $tournament->method( 'get_closing_date' )->willReturn( '2026-04-20' );
        $tournament->method( 'get_end_date' )->willReturn( '2026-04-25' );
        $service = $this->get_mocked_service( $this->createMock( Tournament_Repository_Interface::class ) );

        $cleared_events = array();
        $GLOBALS['wp_stubs_next_scheduled_callback'] = static fn(): int => 1700000000;
        $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] = static function ( string $hook, array $args ) use ( &$cleared_events ): int {
            $cleared_events[] = array( $hook, $args );
            return 1;
        };
        $previous_events = $GLOBALS['wp_scheduled_events'] ?? null;
        $GLOBALS['wp_scheduled_events'] = array();

        try {
            ( new \ReflectionMethod( Tournament_Service::class, 'schedule_tournament_emails' ) )->invoke( $service, $tournament );
            ( new \ReflectionMethod( Tournament_Service::class, 'schedule_tournament_ratings' ) )->invoke( $service, $tournament );

            self::assertSame(
                array(
                    array( Wp_Scheduler::get_schedule_date( '2026-04-15' ), 'rm_notify_tournament_entry_open', array( 42 ), false ),
                    array( Wp_Scheduler::get_schedule_date( Date_Util::amend_date( '2026-04-20', 7, '-' ) ), 'rm_notify_tournament_entry_reminder', array( 42 ), false ),
                    array( Wp_Scheduler::get_schedule_date( Date_Util::amend_date( '2026-04-25', 5, '-' ) ), 'rm_notify_tournament_finalists', array( 42 ), false ),
                    array( Wp_Scheduler::get_schedule_date( Date_Util::amend_date( '2026-04-20', 1 ) ), 'rm_calculate_tournament_ratings', array( 42 ), false ),
                ),
                array_map(
                    static fn( array $event ): array => array( $event['timestamp'], $event['hook'], $event['args'], $event['wp_error'] ),
                    $GLOBALS['wp_scheduled_events']
                )
            );
            self::assertSame(
                array(
                    array( 'rm_notify_tournament_entry_open', array( 42 ) ),
                    array( 'rm_notify_tournament_entry_reminder', array( 42 ) ),
                    array( 'rm_notify_tournament_finalists', array( 42 ) ),
                    array( 'rm_calculate_tournament_ratings', array( 42 ) ),
                ),
                $cleared_events
            );
        } finally {
            unset( $GLOBALS['wp_stubs_next_scheduled_callback'], $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] );
            if ( null === $previous_events ) {
                unset( $GLOBALS['wp_scheduled_events'] );
            } else {
                $GLOBALS['wp_scheduled_events'] = $previous_events;
            }
        }
    }

    private function make_entry_event( int $id, string $name, int $competition_id = 10, array $seasons = [ '2026' => [ 'name' => '2026' ] ] ): \Racketmanager\Domain\Competition\Event {
        $event                 = ( new \ReflectionClass( \Racketmanager\Domain\Competition\Event::class ) )->newInstanceWithoutConstructor();
        $event->set_id( $id );
        $event->set_name( $name );
        $event->set_competition_id( $competition_id );
        $event->set_seasons( $seasons );

        return $event;
    }

    private function make_entry_tournament( ?array $information ): \Racketmanager\Domain\Tournament\Tournament {
        $competition = \Racketmanager\Tests\Helpers\Competition_Test_Factory::create(
            id: 10,
            name: 'Tournament Comp',
            type: \Racketmanager\Domain\Competition\Competition_Type::TOURNAMENT,
            seasons: [ '2026' => [ 'name' => '2026' ] ]
        );
        $data                 = new \stdClass();
        $data->id             = 1;
        $data->name           = 'Test Tournament';
        $data->competition_id = 10;
        $data->season         = '2026';
        if ( null !== $information ) {
            $data->information = json_encode( $information ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
        }
        $tournament = \Racketmanager\Domain\Tournament\Tournament::from_object( $data );
        $tournament->set_competition( $competition );

        return $tournament;
    }

    private function make_entry_service(
        $competition_service,
        ?Tournament_Repository_Interface $tournament_repository = null,
        ?Tournament_Entry_Repository_Interface $tournament_entry_repository = null
    ): Tournament_Service {
        return new Tournament_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $tournament_repository ?? $this->createMock( Tournament_Repository_Interface::class ),
            $this->createMock( Charge_Repository::class ),
            $this->createMock( Event_Repository_Interface::class ),
            $this->createMock( Fixture_Service::class ),
            $this->createMock( League_Team_Repository_Interface::class ),
            $tournament_entry_repository ?? $this->createMock( Tournament_Entry_Repository_Interface::class ),
            $competition_service,
            $this->createMock( Player_Service::class ),
            $this->createMock( Player_Stats_Service::class ),
            $this->createMock( Club_Service::class ),
            $this->createMock( Finance_Service::class ),
            $this->createMock( League_Service::class ),
            $this->createMock( Mailer_Interface::class ),
            $this->createMock( Option_Service::class ),
            $this->createMock( \Racketmanager\Domain\Ports\Clock_Interface::class )
        );
    }

    private function make_tournament_service( Tournament_Repository_Interface $tournament_repository ): Tournament_Service {
        $competition_service = $this->createStub( Competition_Service::class );
        $competition_service->method( 'get_by_id' )->willReturn( $this->createStub( \Racketmanager\Domain\Competition\Competition::class ) );

        return $this->make_entry_service( $competition_service, $tournament_repository );
    }

    private function make_tournament_request( ?int $venue, ?int $id = null, ?array $entry_events = null ): Tournament_Request_DTO {
        $data = [
            'tournament_id' => $id,
            'tournamentName' => 'Tournament Test',
            'competition_id' => 1,
            'season' => '2026',
            'venue' => $venue,
            'grade' => '3',
            'num_entries' => 32,
            'dateOpen' => '2026-01-01',
            'dateClose' => '2026-01-10',
            'dateWithdraw' => '2026-01-15',
            'dateStart' => '2026-02-01',
            'dateEnd' => '2026-02-10',
        ];
        if ( null !== $entry_events ) {
            $data['tournament_entry_events_set'] = '1';
            $data['tournament_entry_events']     = $entry_events;
        }

        return Tournament_Request_Factory::tournament( $data );
    }

    public function test_get_unavailable_entry_events_resolves_submitted_ids_once_and_rejects_foreign_and_out_of_season(): void {
        $tournament = $this->make_entry_tournament( null );
        $loaded     = [
            $this->make_entry_event( 11, 'Men Doubles' ),
            $this->make_entry_event( 1, 'Foreign Event', 999 ),
            $this->make_entry_event( 12, 'Old Event', 10, [ '2024' => [ 'name' => '2024' ] ] ),
        ];
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::once() )
            ->method( 'get_competition_events' )
            ->with( $tournament->get_competition_object() )
            ->willReturn( $loaded );

        $unavailable = $this->make_entry_service( $competition_service )
            ->get_unavailable_entry_events( $tournament, [ 11, 1, 12, 999999, '11' ] );

        self::assertSame( [ 1, 12, 999999 ], $unavailable );
    }

    public function test_get_unavailable_entry_events_applies_tournament_allowlist_after_resolution(): void {
        $tournament = $this->make_entry_tournament( [ 'entry_events' => [ 11 ] ] );
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->method( 'get_competition_events' )->willReturn(
            [ $this->make_entry_event( 11, 'Men Doubles' ), $this->make_entry_event( 13, 'Ladies Doubles' ) ]
        );

        $unavailable = $this->make_entry_service( $competition_service )->get_unavailable_entry_events( $tournament, [ 11, 13 ] );

        self::assertSame( [ 13 ], $unavailable );
    }

    public function test_get_unavailable_entry_events_rejects_everything_when_no_events_load_or_no_competition(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->method( 'get_competition_events' )->willReturn( [] );
        $service = $this->make_entry_service( $competition_service );

        self::assertSame( [ 11 ], $service->get_unavailable_entry_events( $this->make_entry_tournament( null ), [ 11 ] ) );

        $orphan = \Racketmanager\Domain\Tournament\Tournament::from_object( (object) [ 'id' => 1, 'name' => 'T', 'competition_id' => 10, 'season' => '2026' ] );
        self::assertSame( [ 11 ], $service->get_unavailable_entry_events( $orphan, [ 11 ] ) );
    }

    public function test_get_unavailable_entry_events_skips_loading_when_nothing_submitted(): void {
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::never() )->method( 'get_competition_events' );

        self::assertSame( [], $this->make_entry_service( $competition_service )->get_unavailable_entry_events( $this->make_entry_tournament( null ), [] ) );
    }

    public function test_get_event_details_for_tournament_counts_seeds_from_entries_without_mocking_seed_rules(): void {
        $tournament = $this->make_entry_tournament( null );
        $entries    = [];
        for ( $i = 1; $i <= 12; $i++ ) {
            $entries[] = (object) [
                'team_id'     => $i,
                'team_name'   => 'Team ' . $i,
                'rank'        => $i,
                'rating'      => 1000.0,
                'player_data' => '',
            ];
        }

        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $tournament_repository->method( 'find_event_for_tournament' )->willReturn( $this->make_entry_event( 11, 'Men Doubles' ) );
        $tournament_repository->method( 'find_teams_for_tournament_event' )->willReturn( $entries );

        $details = $this->make_entry_service( $this->createMock( Competition_Service::class ), $tournament_repository )
            ->get_event_details_for_tournament( $tournament, 11 );

        self::assertSame( 11, $details->id );
        self::assertSame( 'Men Doubles', $details->name );
        self::assertCount( 12, $details->entries );
        self::assertSame( 4, $details->num_seeds );
    }

    public function test_get_event_details_for_tournament_returns_zero_seeds_when_event_has_no_entries(): void {
        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $tournament_repository->method( 'find_event_for_tournament' )->willReturn( $this->make_entry_event( 11, 'Men Doubles' ) );
        $tournament_repository->method( 'find_teams_for_tournament_event' )->willReturn( [] );

        $details = $this->make_entry_service( $this->createMock( Competition_Service::class ), $tournament_repository )
            ->get_event_details_for_tournament( $this->make_entry_tournament( null ), 11 );

        self::assertSame( [], $details->entries );
        self::assertSame( 0, $details->num_seeds );
    }

    /**
     * Invoke the private save_tournament_and_fees() against a service whose tournament repository
     * answers save_with_charge() with the given result.
     */
    private function save_tournament_and_fees_with( array $composite_result ): bool {
        $tournament        = new Tournament();
        $charge            = new Charge();
        $charge_repository = $this->createMock( Charge_Repository::class );
        $charge_repository->expects( self::never() )->method( 'save' );

        $tournament_repository = $this->createMock( Tournament_Repository_Interface::class );
        $tournament_repository->expects( self::once() )
            ->method( 'save_with_charge' )
            ->with( self::identicalTo( $tournament ), self::identicalTo( $charge ), self::identicalTo( $charge_repository ) )
            ->willReturn( $composite_result );
        $tournament_repository->expects( self::never() )->method( 'save' );

        $service = new Tournament_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $tournament_repository,
            $charge_repository,
            $this->createMock( Event_Repository_Interface::class ),
            $this->createMock( Fixture_Service::class ),
            $this->createMock( League_Team_Repository_Interface::class ),
            $this->createMock( Tournament_Entry_Repository_Interface::class ),
            $this->createMock( Competition_Service::class ),
            $this->createMock( Player_Service::class ),
            $this->createMock( Player_Stats_Service::class ),
            $this->createMock( Club_Service::class ),
            $this->createMock( Finance_Service::class ),
            $this->createMock( League_Service::class ),
            $this->createMock( Mailer_Interface::class ),
            $this->createMock( Option_Service::class ),
            $this->createMock( \Racketmanager\Domain\Ports\Clock_Interface::class )
        );

        $method = new \ReflectionMethod( $service, 'save_tournament_and_fees' );

        return $method->invoke( $service, $tournament, $charge );
    }

    public function test_save_tournament_and_fees_throws_tournament_message_when_tournament_save_fails(): void {
        $this->expectException( Database_Operation_Exception::class );
        $this->expectExceptionMessageIsOrContains( Tournament_Message_Lookup::tournament_failed_to_save() );

        $this->save_tournament_and_fees_with( [ 'tournament' => false, 'charge' => null ] );
    }

    public function test_save_tournament_and_fees_throws_charge_message_when_charge_save_fails(): void {
        $this->expectException( Database_Operation_Exception::class );
        $this->expectExceptionMessageIsOrContains( Tournament_Message_Lookup::charge_failed_to_save() );

        $this->save_tournament_and_fees_with( [ 'tournament' => 7, 'charge' => false ] );
    }

    public function test_save_tournament_and_fees_reports_updates_when_either_record_changed(): void {
        self::assertTrue( $this->save_tournament_and_fees_with( [ 'tournament' => 7, 'charge' => 9 ] ) );
        self::assertTrue( $this->save_tournament_and_fees_with( [ 'tournament' => 0, 'charge' => 9 ] ) );
        self::assertTrue( $this->save_tournament_and_fees_with( [ 'tournament' => true, 'charge' => 0 ] ) );
        self::assertTrue( $this->save_tournament_and_fees_with( [ 'tournament' => 7, 'charge' => 0 ] ) );
    }

    public function test_save_tournament_and_fees_reports_no_updates_when_both_records_unchanged(): void {
        self::assertFalse( $this->save_tournament_and_fees_with( [ 'tournament' => 0, 'charge' => 0 ] ) );
    }

    public function test_get_players_for_tournament_groups_players_by_surname_initial(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 42 );

        $tournament_repo = $this->createMock( Tournament_Repository_Interface::class );
        $tournament_repo->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 42, 'id' )
            ->willReturn( $tournament );

        $entries = [
            (object) [
                'firstname' => 'Alice',
                'surname'   => 'Baker',
            ],
            (object) [
                'firstname' => 'Charlie',
                'surname'   => 'Adams',
            ],
            (object) [
                'firstname' => 'Bob',
                'surname'   => 'Baker',
            ],
        ];

        $entry_repo = $this->createMock( Tournament_Entry_Repository_Interface::class );
        $entry_repo->expects( self::once() )
            ->method( 'find_by_tournament' )
            ->with( 42, null )
            ->willReturn( $entries );

        $service = $this->make_entry_service( $this->createMock( Competition_Service::class ), $tournament_repo, $entry_repo );
        $grouped = $service->get_players_for_tournament( 42 );

        self::assertIsArray( $grouped );
        self::assertArrayHasKey( 'A', $grouped );
        self::assertArrayHasKey( 'B', $grouped );
        self::assertCount( 1, $grouped['A'] );
        self::assertCount( 2, $grouped['B'] );
        self::assertSame( 'Charlie', $grouped['A'][0]->firstname );
        self::assertSame( 'Adams, Charlie', $grouped['A'][0]->index );
        self::assertSame( 'Alice', $grouped['B'][0]->firstname );
        self::assertSame( 'Baker, Alice', $grouped['B'][0]->index );
        self::assertSame( 'Bob', $grouped['B'][1]->firstname );
        self::assertSame( 'Baker, Bob', $grouped['B'][1]->index );
    }

    public function test_contact_teams_pending_mails_only_pending_entries(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 42 );
        $tournament->method( 'get_name' )->willReturn( 'Open' );

        $tournament_repo = $this->createMock( Tournament_Repository_Interface::class );
        $tournament_repo->expects( self::once() )->method( 'find_by_id' )->with( 42, 'id' )->willReturn( $tournament );
        $tournament_repo->expects( self::never() )->method( 'find_active_players_for_tournament' );

        $entry_repo = $this->createMock( Tournament_Entry_Repository_Interface::class );
        $entry_repo->expects( self::once() )
            ->method( 'find_by_tournament' )
            ->with( 42, 'pending' )
            ->willReturn( [ (object) [ 'display_name' => 'Pat Pending', 'email' => 'pat@example.com' ] ] );

        $option_service = $this->createMock( Option_Service::class );
        $option_service->method( 'get_confirmation_email' )->willReturn( 'tournament@example.com' );
        $option_service->method( 'get_site_name' )->willReturn( 'Club' );

        $mailer = $this->createMock( Mailer_Interface::class );
        $mailer->expects( self::once() )
            ->method( 'send' )
            ->with(
                self::anything(),
                self::anything(),
                'Hello',
                self::callback( fn( array $headers ) => str_contains( implode( "\n", $headers ), 'Pat Pending <pat@example.com>' ) )
            );

        $service = new Tournament_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $tournament_repo,
            $this->createMock( Charge_Repository::class ),
            $this->createMock( Event_Repository_Interface::class ),
            $this->createMock( Fixture_Service::class ),
            $this->createMock( League_Team_Repository_Interface::class ),
            $entry_repo,
            $this->createMock( Competition_Service::class ),
            $this->createMock( Player_Service::class ),
            $this->createMock( Player_Stats_Service::class ),
            $this->createMock( Club_Service::class ),
            $this->createMock( Finance_Service::class ),
            $this->createMock( League_Service::class ),
            $mailer,
            $option_service,
            $this->createMock( \Racketmanager\Domain\Ports\Clock_Interface::class )
        );

        self::assertTrue( $service->contact_teams( 42, 'Hello', false, true ) );
    }

    public function test_get_categorized_players_for_tournament_groups_each_category_by_surname_initial(): void {
        $tournament = $this->createStub( Tournament::class );
        $tournament->method( 'get_id' )->willReturn( 42 );

        $tournament_repo = $this->createMock( Tournament_Repository_Interface::class );
        $tournament_repo->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 42, 'id' )
            ->willReturn( $tournament );

        $entries = [
            (object) [
                'firstname'      => 'Dan',
                'surname'        => 'Pending',
                'status'         => 0,
                'invoice_status' => null,
            ],
            (object) [
                'firstname'      => 'Wendy',
                'surname'        => 'Withdrawn',
                'status'         => 3,
                'invoice_status' => null,
                'invoice_amount' => null,
            ],
            (object) [
                'firstname'      => 'Connie',
                'surname'        => 'Confirmed',
                'status'         => 2,
                'invoice_status' => 'paid',
                'invoice_amount' => 0,
            ],
            (object) [
                'firstname'      => 'Nina',
                'surname'        => 'Nocharge',
                'status'         => 2,
                'invoice_status' => null,
                'invoice_amount' => null,
            ],
            (object) [
                'firstname'      => 'Zara',
                'surname'        => 'Netzero',
                'status'         => 2,
                'invoice_status' => 'unpaid',
                'invoice_amount' => 0,
            ],
            (object) [
                'firstname'      => 'Ursula',
                'surname'        => 'Unpaid',
                'status'         => 2,
                'invoice_status' => 'pending',
                'invoice_amount' => 18.50,
            ],
            (object) [
                'firstname'      => 'Frank',
                'surname'        => 'Refund',
                'status'         => 2,
                'invoice_status' => 'pending',
                'invoice_amount' => -12.50,
            ],
            (object) [
                'firstname'      => 'Rita',
                'surname'        => 'Refund',
                'status'         => 3,
                'invoice_status' => 'pending',
                'invoice_amount' => -5.00,
            ],
        ];

        $entry_repo = $this->createMock( Tournament_Entry_Repository_Interface::class );
        $entry_repo->expects( self::once() )
            ->method( 'find_by_tournament' )
            ->with( 42 )
            ->willReturn( $entries );

        $service     = $this->make_entry_service( $this->createMock( Competition_Service::class ), $tournament_repo, $entry_repo );
        $categorized = $service->get_categorized_players_for_tournament( 42 );

        self::assertIsArray( $categorized );
        self::assertArrayHasKey( 'confirmed', $categorized );
        self::assertArrayHasKey( 'unpaid', $categorized );
        self::assertArrayHasKey( 'refund', $categorized );
        self::assertArrayHasKey( 'pending', $categorized );
        self::assertArrayHasKey( 'withdrawn', $categorized );

        self::assertSame( 'Confirmed, Connie', $categorized['confirmed']['C'][0]->index );
        self::assertCount( 2, $categorized['confirmed']['N'] );
        self::assertSame( 'Netzero, Zara', $categorized['confirmed']['N'][0]->index );
        self::assertSame( 'Nocharge, Nina', $categorized['confirmed']['N'][1]->index );
        self::assertSame( 'Unpaid, Ursula', $categorized['unpaid']['U'][0]->index );
        self::assertCount( 2, $categorized['refund']['R'] );
        self::assertSame( 'Refund, Frank', $categorized['refund']['R'][0]->index );
        self::assertSame( 'Refund, Rita', $categorized['refund']['R'][1]->index );
        self::assertSame( 'Pending, Dan', $categorized['pending']['P'][0]->index );
        self::assertSame( 'Withdrawn, Wendy', $categorized['withdrawn']['W'][0]->index );
        self::assertCount( 1, $categorized['unpaid'] );
    }

    private function overview_dto( array $over = [] ): \Racketmanager\Domain\DTO\Tournament\Tournament_Overview_DTO {
        return new \Racketmanager\Domain\DTO\Tournament\Tournament_Overview_DTO( (object) array_merge( [ 'id' => 1, 'season' => '2026', 'competition_id' => 10, 'num_events' => 0 ], $over ) );
    }

    public function test_get_tournament_overview_counts_scoped_events(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->method( 'find_tournament_overview' )->willReturn( $this->overview_dto() );
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::once() )->method( 'get_by_id' )->with( 10 )->willReturn( $this->createStub( \Racketmanager\Domain\Competition\Competition::class ) );
        $competition_service->expects( self::once() )->method( 'get_frontend_events' )->with( self::anything(), '2026' )
            ->willReturn( [ $this->make_entry_event( 11, 'A' ), $this->make_entry_event( 12, 'B' ) ] );

        self::assertSame( 2, $this->make_entry_service( $competition_service, $repository )->get_tournament_overview( 1 )->num_events );
    }

    public function test_get_tournament_overview_without_competition_is_zero(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->method( 'find_tournament_overview' )->willReturn( $this->overview_dto( [ 'competition_id' => null ] ) );
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::never() )->method( 'get_frontend_events' );

        self::assertSame( 0, $this->make_entry_service( $competition_service, $repository )->get_tournament_overview( 1 )->num_events );
    }

    public function test_get_tournament_overview_with_empty_season_is_zero(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->method( 'find_tournament_overview' )->willReturn( $this->overview_dto( [ 'season' => '' ] ) );
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->expects( self::never() )->method( 'get_frontend_events' );

        self::assertSame( 0, $this->make_entry_service( $competition_service, $repository )->get_tournament_overview( 1 )->num_events );
    }

    public function test_get_tournament_overview_with_missing_competition_is_zero(): void {
        $repository = $this->createMock( Tournament_Repository_Interface::class );
        $repository->method( 'find_tournament_overview' )->willReturn( $this->overview_dto() );
        $competition_service = $this->createMock( Competition_Service::class );
        $competition_service->method( 'get_by_id' )->willThrowException( new \Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception( 'missing' ) );

        self::assertSame( 0, $this->make_entry_service( $competition_service, $repository )->get_tournament_overview( 1 )->num_events );
    }
}
