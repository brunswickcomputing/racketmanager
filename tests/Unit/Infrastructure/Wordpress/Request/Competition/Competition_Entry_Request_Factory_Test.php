<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Competition;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\DTO\Cup_Entry_Request_DTO;
use Racketmanager\Application\Competition\DTO\League_Entry_Request_DTO;
use Racketmanager\Infrastructure\Wordpress\Request\Competition\Competition_Entry_Request_Factory;

/**
 * Characterisation tests for parsing raw cup/league entry submissions.
 */
final class Competition_Entry_Request_Factory_Test extends TestCase {

    public function test_cup_empty_data_uses_explicit_values(): void {
        $dto = Competition_Entry_Request_Factory::cup( [], competition_id: 4, season: '2025', club_id: 9, acceptance: true, comments: 'c', events_entered: [ 1 => 'x' ], user_id: 3, is_admin: true );

        self::assertEquals( new Cup_Entry_Request_DTO( 4, '2025', 9, true, 'c', [ 1 => 'x' ], 3, true ), $dto );
    }

    public function test_cup_parses_camel_case_slashes_negative_ids_and_rows(): void {
        $dto = Competition_Entry_Request_Factory::cup(
            [
                'competitionId'  => '-7',
                'competition_id' => '99',
                'club_id'        => '12',
                'season'         => "O\\'Neil",
                'commentDetails' => 'hi',
                'acceptance'     => '1',
                'event'          => [ '5', '0x', [ 'bad' ] ],
                'team'           => [ 5 => '-33' ],
                'captain'        => [ 5 => 'Cap' ],
                'captainId'      => [ 5 => ' 42 ' ],
                'contactno'      => [ 5 => '0123' ],
                'contactemail'   => [ 5 => 'a@b.com' ],
                'matchday'       => [ 5 => '2' ],
                'matchtime'      => [ 5 => '19:00' ],
            ],
            competition_id: 1,
            user_id: 8
        );

        self::assertSame( 7, $dto->competition_id );
        self::assertSame( 12, $dto->club_id );
        self::assertSame( "O'Neil", $dto->season );
        self::assertSame( 'hi', $dto->comments );
        self::assertTrue( $dto->acceptance );
        self::assertSame( 8, $dto->user_id );
        self::assertSame( [ 5, '0x', 'invalid_event' ], array_keys( $dto->events_entered ) );
        $row = $dto->events_entered[5];
        self::assertSame( 33, $row->team_id );
        self::assertSame( 'Cap', $row->captain );
        self::assertSame( 42, $row->captain_id );
        self::assertSame( 'a@b.com', $row->email );
        self::assertSame( 2, $row->match_day );
        self::assertSame( '19:00', $row->match_time );
    }

    public function test_cup_captain_id_variants(): void {
        $dto = Competition_Entry_Request_Factory::cup(
            [
                'event'     => [ '1', '2', '3' ],
                'captainId' => [ 1 => [ 'x' ], 2 => 'abc', 3 => '' ],
            ]
        );

        self::assertSame( 'invalid', $dto->events_entered[1]->captain_id );
        self::assertSame( 'abc', $dto->events_entered[2]->captain_id );
        self::assertNull( $dto->events_entered[3]->captain_id );
    }

    public function test_league_empty_data_uses_explicit_values(): void {
        $dto = Competition_Entry_Request_Factory::league( [], competition_id: 2, num_courts_available: 3, missed_event_ids: [ 4 ], missed_team_ids: [ 4 => [ 5 ] ], empty_event_ids: [ 6 ], is_admin: true );

        self::assertEquals( new League_Entry_Request_DTO( competition_id: 2, num_courts_available: 3, missed_event_ids: [ 4 ], missed_team_ids: [ 4 => [ 5 ] ], empty_event_ids: [ 6 ], is_admin: true ), $dto );
    }

    public function test_league_parses_snake_case_rows_and_derived_ids(): void {
        $dto = Competition_Entry_Request_Factory::league(
            [
                'competition_id'       => '11',
                'club_id'              => '-3',
                'num_courts_available' => '4',
                'comments'             => "a\\'b",
                'competition_events'   => '1,2,3,bad',
                'event'                => [ '1', '2' ],
                'teamEvent'            => [ 1 => [ '10' ] ],
                'event_teams'          => [ 1 => '10,20' ],
                'teamEventTitle'       => [ 1 => [ 10 => '<i>T1</i>' ] ],
                'teamEventLeague'      => [ 1 => [ 10 => '-6' ] ],
                'captainId'            => [ 1 => [ 10 => '7' ] ],
                'contactemail'         => [ 1 => [ 10 => 'x@y.com' ] ],
            ]
        );

        self::assertSame( 11, $dto->competition_id );
        self::assertSame( -3, $dto->club_id );
        self::assertSame( 4, $dto->num_courts_available );
        self::assertSame( "a'b", $dto->comments );
        self::assertSame( [ 2 => 3 ], $dto->missed_event_ids );
        self::assertSame( [ 1 => [ 20 ] ], $dto->missed_team_ids );
        self::assertSame( [ 2 ], $dto->empty_event_ids );
        $row = $dto->events_entered[1][10];
        self::assertSame( 'T1', $row->team_name );
        self::assertSame( 6, $row->league_id );
        self::assertSame( 7, $row->captain_id );
        self::assertSame( 'x@y.com', $row->email );
    }
}
