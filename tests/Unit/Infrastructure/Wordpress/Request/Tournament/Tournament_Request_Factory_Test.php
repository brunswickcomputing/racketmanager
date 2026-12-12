<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Tournament;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory;

final class Tournament_Request_Factory_Test extends TestCase {

    public function test_information_unslashes_and_sanitises(): void {
        $dto = Tournament_Request_Factory::information( [ 'parking' => "Car\\'s <b>park</b>", 'catering' => '', 'photography' => '', 'spectators' => '', 'referee' => '', 'matchFormat' => 'best of 3' ] );

        self::assertSame( "Car's park", $dto->parking );
        self::assertSame( 'best of 3', $dto->match_format );
        self::assertSame( '', $dto->catering );
        self::assertSame( '', $dto->referee );
    }

    public function test_finals_config_parses_and_defaults(): void {
        $dto = Tournament_Request_Factory::finals_config( [ 'numCourtsAvailable' => '4x', 'startTime' => '10:00', 'timeIncrement' => "00:30\\" ] );
        self::assertSame( 4, $dto->num_courts );
        self::assertSame( '10:00', $dto->start_time );
        self::assertSame( '00:30', $dto->time_increment );

        $empty = Tournament_Request_Factory::finals_config( [] );
        self::assertNull( $empty->num_courts );
        self::assertNull( $empty->start_time );
        self::assertNull( $empty->time_increment );
    }

    public function test_finals_defaults_without_courts(): void {
        $dto = Tournament_Request_Factory::finals( [ 'tournamentId' => '9x' ] );

        self::assertSame( 9, $dto->tournament_id );
        self::assertSame( '10:00:00', $dto->start_time );
        self::assertSame( [], $dto->court_schedules );
    }

    public function test_championship_rounds_casts_and_sanitises(): void {
        $dto = Tournament_Request_Factory::championship_rounds(
            [ 'season' => '2026', 'rounds' => [ '2' => [ 'key' => '<i>final</i>', 'num_matches' => '1', 'round' => '3', 'match_date' => '2026-07-01' ] ] ]
        );

        self::assertSame( 2026, $dto->season );
        self::assertSame( [ 2 ], array_keys( $dto->rounds ) );
        self::assertSame( 'final', $dto->rounds[2]->key );
        self::assertSame( 1, $dto->rounds[2]->num_matches );
        self::assertSame( 3, $dto->rounds[2]->level );
        self::assertSame( '2026-07-01', $dto->rounds[2]->date );
        self::assertSame( 0, Tournament_Request_Factory::championship_rounds( [] )->season );
        self::assertSame( [], Tournament_Request_Factory::championship_rounds( [] )->rounds );
    }

    public function test_tournament_fees_default_to_null_and_parse(): void {
        $empty = Tournament_Request_Factory::tournament( [] );
        self::assertNull( $empty->id );
        self::assertNull( $empty->name );
        self::assertNull( $empty->entry_events );
        self::assertNull( $empty->fees->competition );
        self::assertNull( $empty->fees->event );
        self::assertNull( $empty->fees->id );

        $dto = Tournament_Request_Factory::tournament( [ 'tournament_id' => '-4', 'tournamentName' => "Summer\\'s Open", 'feeCompetition' => '12.5', 'feeId' => '3' ] );
        self::assertSame( 4, $dto->id );
        self::assertSame( "Summer's Open", $dto->name );
        self::assertSame( 12.5, $dto->fees->competition );
        self::assertSame( 3, $dto->fees->id );
    }

    /**
     * Court names and per-court start times cannot be driven through finals() under the stubs because the
     * legacy dual read of courtStartTime (see below) makes the array input fail; the slot mapping is pinned directly.
     */
    public function test_finals_slot_mapping_skips_non_positive_fixtures_and_casts_keys(): void {
        $map   = new \ReflectionMethod( Tournament_Request_Factory::class, 'map_slots' );
        $data  = [
            'match'     => [ 1 => [ '0' => '15', '1' => '0', '2' => 'bad', '3' => '-2', '4' => '22' ], 2 => [] ],
            'matchtime' => [ 1 => [ '0' => '660', '4' => '720x' ] ],
        ];
        $slots = $map->invoke( null, $data, 1 );

        self::assertSame( [ 0, 4 ], array_keys( $slots ) );
        self::assertSame( [ 15, 660 ], array_values( get_object_vars( $slots[0] ) ) );
        self::assertSame( [ 22, 720 ], array_values( get_object_vars( $slots[4] ) ) );
        self::assertSame( [], $map->invoke( null, $data, 2 ) );
        self::assertSame( [], $map->invoke( null, $data, 3 ) );
    }

    public function test_finals_court_mapping_sanitises_name_and_attaches_time_and_slots(): void {
        $map       = new \ReflectionMethod( Tournament_Request_Factory::class, 'map_courts' );
        $schedules = $map->invoke(
            null,
            [
                'court'          => [ '1' => '<b>C1</b>', '2' => 'Centre' ],
                'courtStartTime' => [ 1 => '11:00', 2 => '12:30' ],
                'match'          => [ 1 => [ 0 => '15' ], 2 => [ 0 => '0', 3 => '22' ] ],
                'matchtime'      => [ 1 => [ 0 => '660' ], 2 => [ 3 => '720' ] ],
            ]
        );

        self::assertSame( [ 1, 2 ], array_keys( $schedules ) );
        self::assertSame( 'C1', $schedules[1]->name );
        self::assertSame( '11:00', $schedules[1]->start_time );
        self::assertSame( [ 0 ], array_keys( $schedules[1]->slots ) );
        self::assertSame( [ 15, 660 ], array_values( get_object_vars( $schedules[1]->slots[0] ) ) );
        self::assertSame( 'Centre', $schedules[2]->name );
        self::assertSame( '12:30', $schedules[2]->start_time );
        self::assertSame( [ 3 ], array_keys( $schedules[2]->slots ) );
        self::assertSame( [ 22, 720 ], array_values( get_object_vars( $schedules[2]->slots[3] ) ) );
        self::assertSame( [], $map->invoke( null, [] ) );
    }

    /**
     * Legacy dual read of courtStartTime: an array of per-court times is also read as the top-level
     * start_time. Under the test stubs sanitize_text_field() returns the array unchanged, so the typed
     * DTO rejects it (as the original DTO did); in WordPress the sanitiser yields an empty string.
     */
    public function test_finals_legacy_court_start_time_array_is_read_as_start_time(): void {
        $this->expectException( \TypeError::class );
        Tournament_Request_Factory::finals( [ 'court' => [ 1 => 'C1' ], 'courtStartTime' => [ 1 => '11:00' ] ] );
    }

    public function test_entry_tournament_events_must_be_a_string(): void {
        $dto = Tournament_Request_Factory::entry( [ 'tournamentId' => '1', 'tournamentEvents' => '3,4,x', 'event' => [ '3' ] ] );
        self::assertSame( [ 4 ], $dto->missed_event_ids );

        $this->expectException( \TypeError::class );
        Tournament_Request_Factory::entry( [ 'tournamentId' => '1', 'tournamentEvents' => [ 3, 4 ] ] );
    }
}
