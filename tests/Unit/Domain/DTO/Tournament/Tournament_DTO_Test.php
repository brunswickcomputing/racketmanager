<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\DTO\Tournament;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Tournament\Tournament_Information_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Overview_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Player_Event_Details_DTO;
use stdClass;

class Tournament_DTO_Test extends TestCase {

    public function test_tournament_information_dto_construct_and_from(): void {
        $dto_null = new Tournament_Information_DTO();
        $this->assertNull( $dto_null->entry_events );
        $this->assertNull( $dto_null->parking );
        $this->assertNull( $dto_null->catering );
        $this->assertNull( $dto_null->photography );
        $this->assertNull( $dto_null->spectators );
        $this->assertNull( $dto_null->referee );
        $this->assertNull( $dto_null->match_format );
        $this->assertSame( array(), $dto_null->extra );

        $this->assertNull( Tournament_Information_DTO::from( null ) );

        $same_dto = Tournament_Information_DTO::from( $dto_null );
        $this->assertSame( $dto_null, $same_dto );

        $data_array = array(
            'entry_events' => array( '10', '20', 10 ),
            'parking'      => 'Free on site',
            'catering'     => 'Cafe open',
            'photography'  => 'Allowed',
            'spectators'   => 'Welcome',
            'referee'      => 'Jane Smith',
            'match_format' => 'Best of 3',
            'custom_note'  => 'Extra field value',
        );

        $from_array = Tournament_Information_DTO::from( $data_array );
        $this->assertInstanceOf( Tournament_Information_DTO::class, $from_array );
        $this->assertSame( array( 10, 20 ), $from_array->entry_events );
        $this->assertSame( 'Free on site', $from_array->parking );
        $this->assertSame( 'Cafe open', $from_array->catering );
        $this->assertSame( 'Allowed', $from_array->photography );
        $this->assertSame( 'Welcome', $from_array->spectators );
        $this->assertSame( 'Jane Smith', $from_array->referee );
        $this->assertSame( 'Best of 3', $from_array->match_format );
        $this->assertSame( 'Extra field value', $from_array->custom_note );
        $this->assertTrue( isset( $from_array->custom_note ) );
        $this->assertFalse( isset( $from_array->non_existent_key ) );
        $this->assertNull( $from_array->non_existent_key );

        $data_obj = (object) $data_array;
        $from_obj = Tournament_Information_DTO::from( $data_obj );
        $this->assertInstanceOf( Tournament_Information_DTO::class, $from_obj );
        $this->assertSame( array( 10, 20 ), $from_obj->entry_events );
        $this->assertSame( 'Best of 3', $from_obj->match_format );
    }

    public function test_tournament_information_dto_match_format_alias(): void {
        $dto = new Tournament_Information_DTO();
        $this->assertFalse( isset( $dto->matchFormat ) );
        $this->assertNull( $dto->matchFormat );

        $dto->matchFormat = 'Tiebreak at 6-6';
        $this->assertTrue( isset( $dto->matchFormat ) );
        $this->assertSame( 'Tiebreak at 6-6', $dto->matchFormat );
        $this->assertSame( 'Tiebreak at 6-6', $dto->match_format );

        $dto_from_alias = Tournament_Information_DTO::from( array( 'matchFormat' => 'Fast4' ) );
        $this->assertSame( 'Fast4', $dto_from_alias->match_format );
        $this->assertSame( 'Fast4', $dto_from_alias->matchFormat );
    }

    public function test_tournament_information_dto_json_serialize_and_round_trip(): void {
        $dto = new Tournament_Information_DTO( array(
            'entry_events' => array( 5, 8 ),
            'parking'      => 'Gate B',
            'custom_meta'  => 'Saved data',
        ) );

        $serialized = $dto->jsonSerialize();

        $this->assertSame( array( 5, 8 ), $serialized['entry_events'] );
        $this->assertSame( 'Gate B', $serialized['parking'] );
        $this->assertSame( 'Saved data', $serialized['custom_meta'] );
        $this->assertArrayNotHasKey( 'catering', $serialized );
        $this->assertArrayNotHasKey( 'photography', $serialized );
        $this->assertArrayNotHasKey( 'spectators', $serialized );
        $this->assertArrayNotHasKey( 'referee', $serialized );
        $this->assertArrayNotHasKey( 'match_format', $serialized );

        $json = json_encode( $dto );
        $this->assertIsString( $json );
        $this->assertStringNotContainsString( '"catering":null', $json );

        $decoded = json_decode( $json, true );
        $rehydrated = Tournament_Information_DTO::from( $decoded );
        $this->assertSame( array( 5, 8 ), $rehydrated->entry_events );
        $this->assertSame( 'Gate B', $rehydrated->parking );
        $this->assertSame( 'Saved data', $rehydrated->custom_meta );
        $this->assertNull( $rehydrated->catering );

        // Empty entry_events array is preserved
        $empty_events_dto = new Tournament_Information_DTO( array( 'entry_events' => array() ) );
        $empty_serialized = $empty_events_dto->jsonSerialize();
        $this->assertArrayHasKey( 'entry_events', $empty_serialized );
        $this->assertSame( array(), $empty_serialized['entry_events'] );
    }

    public function test_tournament_overview_dto_construct_and_from_object(): void {
        $this->expectException( InvalidArgumentException::class );
        new Tournament_Overview_DTO( array( 'id' => 0 ) );
    }

    public function test_tournament_overview_dto_negative_id_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        new Tournament_Overview_DTO( array( 'id' => -10 ) );
    }

    public function test_tournament_overview_dto_from_object_valid_and_null(): void {
        $this->assertNull( Tournament_Overview_DTO::from_object( null ) );
        $this->assertNull( Tournament_Overview_DTO::from_object( array() ) );
        $this->assertNull( Tournament_Overview_DTO::from_object( array( 'id' => 0 ) ) );
        $this->assertNull( Tournament_Overview_DTO::from_object( (object) array( 'id' => -1 ) ) );

        $row = (object) array(
            'id'               => '42',
            'tournament_name'  => 'Annual Championship',
            'season'           => '2026',
            'competition_name' => 'Main Event',
            'competition_code' => 'AC26',
            'age_group'        => 'Open',
            'date_start'       => '2026-06-01',
            'date_end'         => '2026-06-10',
            'date_closing'     => '2026-05-20',
            'date_withdrawal'  => '2026-05-25',
            'date_open'        => '2026-05-01',
            'venue_name'       => 'Centre Court',
            'phase'            => 'Round Robin',
            'num_events'       => '4',
            'num_entries'      => '64',
        );

        $dto = Tournament_Overview_DTO::from_object( $row );
        $this->assertInstanceOf( Tournament_Overview_DTO::class, $dto );
        $this->assertSame( 42, $dto->id );
        $this->assertSame( 'Annual Championship', $dto->name );
        $this->assertSame( '2026', $dto->season );
        $this->assertSame( 'Main Event', $dto->competition_name );
        $this->assertSame( 'AC26', $dto->competition_code );
        $this->assertSame( 'Open', $dto->age_group );
        $this->assertSame( '2026-06-01', $dto->date_start );
        $this->assertSame( '2026-06-10', $dto->date_end );
        $this->assertSame( '2026-05-20', $dto->date_closing );
        $this->assertSame( '2026-05-25', $dto->date_withdrawal );
        $this->assertSame( '2026-05-01', $dto->date_open );
        $this->assertSame( 'Centre Court', $dto->venue_name );
        $this->assertSame( 'Round Robin', $dto->phase );
        $this->assertSame( 4, $dto->num_events );
        $this->assertSame( 64, $dto->num_entries );
    }

    public function test_tournament_player_event_details_dto_validation_and_mapping(): void {
        $this->expectException( InvalidArgumentException::class );
        new Tournament_Player_Event_Details_DTO( team_id: 0 );
    }

    public function test_tournament_player_event_details_dto_negative_team_id_throws(): void {
        $this->expectException( InvalidArgumentException::class );
        new Tournament_Player_Event_Details_DTO( team_id: -5 );
    }

    public function test_tournament_player_event_details_dto_from_object(): void {
        $this->assertNull( Tournament_Player_Event_Details_DTO::from_object( null ) );
        $this->assertNull( Tournament_Player_Event_Details_DTO::from_object( array() ) );
        $this->assertNull( Tournament_Player_Event_Details_DTO::from_object( array( 'team_id' => 0 ) ) );

        $data = array(
            'team_id'       => '15',
            'partner_id'    => '25',
            'partner_name'  => 'Alice Partner',
            'partner_email' => 'alice@example.test',
        );

        $dto = Tournament_Player_Event_Details_DTO::from_object( $data );
        $this->assertInstanceOf( Tournament_Player_Event_Details_DTO::class, $dto );
        $this->assertSame( 15, $dto->team_id );
        $this->assertSame( 25, $dto->partner_id );
        $this->assertSame( 'Alice Partner', $dto->partner_name );
        $this->assertSame( 'alice@example.test', $dto->partner_email );

        $dto_object = Tournament_Player_Event_Details_DTO::from_object( (object) $data );
        $this->assertInstanceOf( Tournament_Player_Event_Details_DTO::class, $dto_object );
        $this->assertSame( 15, $dto_object->team_id );
    }
}
