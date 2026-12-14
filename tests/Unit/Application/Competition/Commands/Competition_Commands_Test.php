<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Commands;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Commands\Submit_Cup_Entry_Command;
use Racketmanager\Application\Competition\Commands\Submit_Cup_Entry_Handler;
use Racketmanager\Application\Competition\Commands\Submit_Club_Entry_Authorizer;
use Racketmanager\Application\Competition\Commands\Submit_League_Entry_Command;
use Racketmanager\Application\Competition\Commands\Submit_League_Entry_Handler;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Competition\Queries\Club_Entry_Selection_Service;
use Racketmanager\Application\Club\Ports\Club_Service_Interface;
use Racketmanager\Application\Player\Ports\Player_Club_Association_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Request\Competition\Competition_Request_Parser;
use Racketmanager\Application\Competition\DTO\Cup_Entry_Request_DTO;
use Racketmanager\Application\Competition\DTO\League_Entry_Request_DTO;
use Racketmanager\Domain\Shared\Not_Permitted_Exception;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Competition_Commands_Test extends TestCase {

    public function test_submit_parsers_ignore_spoofed_identity_and_use_server_identity(): void {
        $post = [ 'clubId' => '45', 'user_id' => 999, 'is_admin' => true ];
        foreach ( [
            Competition_Request_Parser::submit_league_entry( $post, 7, false ),
            Competition_Request_Parser::submit_cup_entry( $post, 7, false ),
        ] as $command ) {
            $this->assertSame( 7, $command->user_id );
            $this->assertFalse( $command->is_admin );
            $this->assertSame( 7, $command->to_request_dto()->user_id );
            $this->assertFalse( $command->to_request_dto()->is_admin );
        }
    }

    public function test_unauthorised_club_submission_does_not_enter_or_withdraw_teams(): void {
        $service = $this->createMock( Competition_Entry_Service_Interface::class );
        $service->expects( $this->never() )->method( 'request_league_entry' );
        $service->expects( $this->never() )->method( 'request_cup_entry' );
        $players = $this->createStub( Player_Club_Association_Interface::class );
        $players->method( 'find_all_associated_clubs' )->willReturn( [] );
        $authorizer = $this->authorizer( $players );

        foreach ( [
            [ new Submit_League_Entry_Handler( $service, $authorizer ), new Submit_League_Entry_Command( 1, '2026', 45, null, true, missed_event_ids: [ 10 ], user_id: 7 ) ],
            [ new Submit_Cup_Entry_Handler( $service, $authorizer ), new Submit_Cup_Entry_Command( 1, '2026', 45, true, null, user_id: 7 ) ],
        ] as [ $handler, $command ] ) {
            try {
                $handler->handle( $command );
                $this->fail( 'Expected Not_Permitted_Exception' );
            } catch ( Not_Permitted_Exception $e ) {
                $this->assertSame( 'User not authorised for club entry for this competition', $e->getMessage() );
                $this->assertSame( 'club', $e->field );
            }
        }
    }

    public function test_admin_cannot_submit_entry_for_non_affiliated_club(): void {
        $service = $this->createMock( Competition_Entry_Service_Interface::class );
        $service->expects( $this->never() )->method( 'request_league_entry' );
        $service->expects( $this->never() )->method( 'request_cup_entry' );
        $players = $this->createStub( Player_Club_Association_Interface::class );
        $clubs = $this->createMock( Club_Service_Interface::class );
        $clubs->expects( $this->exactly( 2 ) )->method( 'get_clubs' )
            ->with( [ 'type' => 'affiliated', 'club' => 99, 'count' => true ] )->willReturn( 0 );
        $authorizer = $this->authorizer( $players, $clubs );

        foreach ( [
            [ new Submit_League_Entry_Handler( $service, $authorizer ), new Submit_League_Entry_Command( 1, '2026', 99, null, true, user_id: 1, is_admin: true ) ],
            [ new Submit_Cup_Entry_Handler( $service, $authorizer ), new Submit_Cup_Entry_Command( 1, '2026', 99, true, null, user_id: 1, is_admin: true ) ],
        ] as [ $handler, $command ] ) {
            try {
                $handler->handle( $command );
                $this->fail( 'Expected Not_Permitted_Exception' );
            } catch ( Not_Permitted_Exception $e ) {
                $this->assertSame( 'User not authorised for club entry for this competition', $e->getMessage() );
                $this->assertSame( 'club', $e->field );
            }
        }
    }

    public function test_user_without_player_record_gets_authorisation_error(): void {
        $service = $this->createMock( Competition_Entry_Service_Interface::class );
        $service->expects( $this->never() )->method( 'request_league_entry' );
        $service->expects( $this->never() )->method( 'request_cup_entry' );
        $players = $this->createStub( Player_Club_Association_Interface::class );
        $players->method( 'find_all_associated_clubs' )->willThrowException( new Player_Not_Found_Exception( 'Player not found' ) );
        $authorizer = $this->authorizer( $players );

        foreach ( [
            [ new Submit_League_Entry_Handler( $service, $authorizer ), new Submit_League_Entry_Command( 1, '2026', 45, null, true, user_id: 88, is_admin: false ) ],
            [ new Submit_Cup_Entry_Handler( $service, $authorizer ), new Submit_Cup_Entry_Command( 1, '2026', 45, true, null, user_id: 88, is_admin: false ) ],
        ] as [ $handler, $command ] ) {
            try {
                $handler->handle( $command );
                $this->fail( 'Expected Not_Permitted_Exception' );
            } catch ( Not_Permitted_Exception $e ) {
                $this->assertSame( 'User not authorised for club entry for this competition', $e->getMessage() );
                $this->assertSame( 'club', $e->field );
            }
        }
    }

    private function authorizer( Player_Club_Association_Interface $players, ?Club_Service_Interface $clubs = null ): Submit_Club_Entry_Authorizer {
        $settings = $this->createStub( Settings_Service_Interface::class );
        $settings->method( 'get_field' )->willReturn( 'secretary' );
        return new Submit_Club_Entry_Authorizer(
            new Club_Entry_Selection_Service( $clubs ?? $this->createStub( Club_Service_Interface::class ), $players ),
            $settings
        );
    }

    public function test_match_secretary_and_admin_may_submit_their_own_club_entries(): void {
        $players = $this->createMock( Player_Club_Association_Interface::class );
        $players->expects( $this->once() )->method( 'find_all_associated_clubs' )
            ->with( 7, 'secretary', 45 )->willReturn( [ (object) [ 'id' => 45 ] ] );
        $clubs = $this->createMock( Club_Service_Interface::class );
        $clubs->expects( $this->once() )->method( 'get_clubs' )
            ->with( [ 'type' => 'affiliated', 'club' => 45, 'count' => true ] )->willReturn( 1 );
        $authorizer = $this->authorizer( $players, $clubs );
        $service = $this->createMock( Competition_Entry_Service_Interface::class );
        $service->expects( $this->once() )->method( 'request_league_entry' )->willReturn( true );
        $service->expects( $this->once() )->method( 'request_cup_entry' )->willReturn( true );

        $this->assertTrue(
            ( new Submit_League_Entry_Handler( $service, $authorizer ) )->handle(
                new Submit_League_Entry_Command( 1, '2026', 45, null, true, user_id: 7 )
            )
        );
        $this->assertTrue(
            ( new Submit_Cup_Entry_Handler( $service, $authorizer ) )->handle(
                new Submit_Cup_Entry_Command( 1, '2026', 45, true, null, user_id: 9, is_admin: true )
            )
        );
    }

    public function test_submit_cup_entry_command_from_post_and_to_request_dto(): void {
        $post = [
            'competitionId'  => '12',
            'season'         => '2026',
            'clubId'         => '45',
            'commentDetails' => 'Cup entry notes',
            'acceptance'     => '1',
            'event'          => [ '101' ],
            'team'           => [ '101' => '501' ],
            'captain'        => [ '101' => 'John Doe' ],
            'captainId'      => [ '101' => '701' ],
            'contactno'      => [ '101' => '0123456789' ],
            'contactemail'   => [ '101' => 'john@example.com' ],
            'matchday'       => [ '101' => '2' ],
            'matchtime'      => [ '101' => '18:30' ],
        ];

        $command = Competition_Request_Parser::submit_cup_entry( $post );

        $this->assertSame( 12, $command->competition_id );
        $this->assertSame( '2026', $command->season );
        $this->assertSame( 45, $command->club_id );
        $this->assertSame( 'Cup entry notes', $command->comments );
        $this->assertTrue( $command->acceptance );
        $this->assertArrayHasKey( 101, $command->events_entered );
        $this->assertSame( 501, $command->events_entered[101]->team_id );
        $this->assertSame( 'John Doe', $command->events_entered[101]->captain );
        $this->assertSame( 701, $command->events_entered[101]->captain_id );
        $this->assertSame( '0123456789', $command->events_entered[101]->phone );
        $this->assertSame( 'john@example.com', $command->events_entered[101]->email );
        $this->assertSame( 2, $command->events_entered[101]->match_day );
        $this->assertSame( '18:30', $command->events_entered[101]->match_time );

        $dto = $command->to_request_dto();
        $this->assertInstanceOf( Cup_Entry_Request_DTO::class, $dto );
        $this->assertSame( 12, $dto->competition_id );
        $this->assertSame( '2026', $dto->season );
        $this->assertSame( 45, $dto->club_id );
        $this->assertSame( 'Cup entry notes', $dto->comments );
        $this->assertTrue( $dto->acceptance );
        $this->assertSame( $command->events_entered, $dto->events_entered );
    }

    public function test_submit_cup_entry_command_defaults_when_post_fields_are_missing(): void {
        $command = Competition_Request_Parser::submit_cup_entry( [] );

        $this->assertNull( $command->competition_id );
        $this->assertNull( $command->season );
        $this->assertNull( $command->club_id );
        $this->assertFalse( $command->acceptance );
        $this->assertNull( $command->comments );
        $this->assertSame( [], $command->events_entered );
    }

    public function test_submit_cup_entry_command_unslashes_tagged_comment_input(): void {
        $command = Competition_Request_Parser::submit_cup_entry(
            [
                'commentDetails' => addslashes( "<b>Cup's entry</b>" ),
            ]
        );

        $this->assertSame( "<b>Cup's entry</b>", $command->comments );
    }

    public function test_submit_cup_entry_command_pure_instantiation(): void {
        $entry_row = (object) [ 'team_id' => 99 ];
        $command   = new Submit_Cup_Entry_Command(
            competition_id: 5,
            season: '2025',
            club_id: 10,
            acceptance: false,
            comments: 'Direct command',
            events_entered: [ 1 => $entry_row ]
        );

        $this->assertSame( 5, $command->competition_id );
        $this->assertSame( '2025', $command->season );
        $this->assertSame( 10, $command->club_id );
        $this->assertFalse( $command->acceptance );
        $this->assertSame( 'Direct command', $command->comments );
        $this->assertSame( [ 1 => $entry_row ], $command->events_entered );

        $dto = $command->to_request_dto();
        $this->assertSame( 5, $dto->competition_id );
        $this->assertSame( '2025', $dto->season );
        $this->assertSame( 10, $dto->club_id );
        $this->assertFalse( $dto->acceptance );
        $this->assertSame( 'Direct command', $dto->comments );
        $this->assertSame( [ 1 => $entry_row ], $dto->events_entered );
    }

    public function test_submit_cup_entry_handler_delegates_to_service(): void {
        $service = $this->createMock( Competition_Entry_Service_Interface::class );
        $service->expects( $this->once() )
            ->method( 'request_cup_entry' )
            ->with( $this->isInstanceOf( Cup_Entry_Request_DTO::class ) )
            ->willReturn( true );

        $players = $this->createStub( Player_Club_Association_Interface::class );
        $players->method( 'find_all_associated_clubs' )->willReturn( [ (object) [ 'id' => 2 ] ] );
        $handler = new Submit_Cup_Entry_Handler( $service, $this->authorizer( $players ) );
        $command = new Submit_Cup_Entry_Command(
            competition_id: 1,
            season: '2026',
            club_id: 2,
            acceptance: true,
            comments: 'Cup test',
            user_id: 7
        );

        $result = $handler->handle( $command );
        $this->assertTrue( $result );
    }

    public function test_submit_cup_entry_handler_propagates_validation_failure(): void {
        $error   = new Validation_Failed_Exception( array( 'invalid_entry' => 'Cup entry closed' ) );
        $service = $this->createMock( Competition_Entry_Service_Interface::class );
        $service->expects( $this->once() )
            ->method( 'request_cup_entry' )
            ->willThrowException( $error );

        $players = $this->createStub( Player_Club_Association_Interface::class );
        $players->method( 'find_all_associated_clubs' )->willReturn( [ (object) [ 'id' => 2 ] ] );
        $handler = new Submit_Cup_Entry_Handler( $service, $this->authorizer( $players ) );
        $command = new Submit_Cup_Entry_Command(
            competition_id: 1,
            season: '2026',
            club_id: 2,
            acceptance: true,
            comments: null,
            user_id: 7
        );

        try {
            $handler->handle( $command );
            $this->fail( 'Expected Validation_Failed_Exception' );
        } catch ( Validation_Failed_Exception $e ) {
            $this->assertSame( $error, $e );
        }
    }

    public function test_submit_league_entry_command_from_post_and_to_request_dto(): void {
        $post = [
            'competitionId'      => '20',
            'season'             => '2026',
            'clubId'             => '30',
            'commentDetails'     => 'League comments',
            'acceptance'         => '1',
            'numCourtsAvailable' => '4',
            'competition_events' => '10,20,30',
            'event'              => [ '10', '20' ],
            'event_teams'        => [
                '10' => '101,102',
                '20' => '201',
            ],
            'teamEvent'          => [
                '10' => [ '101' ],
                '20' => [ '201' ],
            ],
            'teamEventTitle'     => [
                '10' => [ '101' => 'Team 1' ],
                '20' => [ '201' => 'Team 2' ],
            ],
            'teamEventLeague'    => [
                '10' => [ '101' => '1' ],
                '20' => [ '201' => '2' ],
            ],
            'captain'            => [
                '10' => [ '101' => 'Cap 1' ],
                '20' => [ '201' => 'Cap 2' ],
            ],
            'captainId'          => [
                '10' => [ '101' => '11' ],
                '20' => [ '201' => '22' ],
            ],
            'contactno'          => [
                '10' => [ '101' => '1111' ],
                '20' => [ '201' => '2222' ],
            ],
            'contactemail'       => [
                '10' => [ '101' => 'c1@example.com' ],
                '20' => [ '201' => 'c2@example.com' ],
            ],
            'matchday'           => [
                '10' => [ '101' => '6' ],
                '20' => [ '201' => '0' ],
            ],
            'matchtime'          => [
                '10' => [ '101' => '10:00' ],
                '20' => [ '201' => '14:00' ],
            ],
        ];

        $command = Competition_Request_Parser::submit_league_entry( $post );

        $this->assertSame( 20, $command->competition_id );
        $this->assertSame( '2026', $command->season );
        $this->assertSame( 30, $command->club_id );
        $this->assertSame( 'League comments', $command->comments );
        $this->assertTrue( $command->acceptance );
        $this->assertSame( 4, $command->num_courts_available );
        $this->assertArrayHasKey( 10, $command->events_entered );
        $this->assertArrayHasKey( 20, $command->events_entered );
        $this->assertSame( [ 2 => 30 ], $command->missed_event_ids ); // event 30 not selected
        $this->assertSame( [ 10 => [ 102 ] ], $command->missed_team_ids ); // team 102 missed in event 10

        $dto = $command->to_request_dto();
        $this->assertInstanceOf( League_Entry_Request_DTO::class, $dto );
        $this->assertSame( 20, $dto->competition_id );
        $this->assertSame( '2026', $dto->season );
        $this->assertSame( 30, $dto->club_id );
        $this->assertSame( 'League comments', $dto->comments );
        $this->assertTrue( $dto->acceptance );
        $this->assertSame( 4, $dto->num_courts_available );
        $this->assertSame( $command->events_entered, $dto->events_entered );
        $this->assertSame( $command->missed_event_ids, $dto->missed_event_ids );
        $this->assertSame( $command->missed_team_ids, $dto->missed_team_ids );
    }

    public function test_submit_league_entry_command_defaults_when_post_fields_are_missing(): void {
        $command = Competition_Request_Parser::submit_league_entry( [] );

        $this->assertNull( $command->competition_id );
        $this->assertNull( $command->season );
        $this->assertNull( $command->club_id );
        $this->assertNull( $command->comments );
        $this->assertFalse( $command->acceptance );
        $this->assertNull( $command->num_courts_available );
        $this->assertSame( [], $command->events_entered );
        $this->assertSame( [], $command->missed_event_ids );
        $this->assertSame( [], $command->missed_team_ids );
        $this->assertSame( [], $command->empty_event_ids );
    }

    public function test_submit_league_entry_command_unslashes_and_strips_tagged_comment_input(): void {
        $command = Competition_Request_Parser::submit_league_entry(
            [
                'commentDetails' => addslashes( "<b>League's entry</b>" ),
            ]
        );

        $this->assertSame( "League's entry", $command->comments );
    }

    public function test_submit_league_entry_handler_delegates_to_service(): void {
        $service = $this->createMock( Competition_Entry_Service_Interface::class );
        $service->expects( $this->once() )
            ->method( 'request_league_entry' )
            ->with( $this->isInstanceOf( League_Entry_Request_DTO::class ) )
            ->willReturn( true );

        $players = $this->createStub( Player_Club_Association_Interface::class );
        $players->method( 'find_all_associated_clubs' )->willReturn( [ (object) [ 'id' => 20 ] ] );
        $handler = new Submit_League_Entry_Handler( $service, $this->authorizer( $players ) );
        $command = new Submit_League_Entry_Command(
            competition_id: 10,
            season: '2026',
            club_id: 20,
            comments: 'League test',
            acceptance: true,
            num_courts_available: 3,
            user_id: 7
        );

        $result = $handler->handle( $command );
        $this->assertTrue( $result );
    }
}
