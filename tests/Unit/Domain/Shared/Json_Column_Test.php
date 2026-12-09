<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Shared\Json_Column;

final class Json_Column_Test extends TestCase {

    public function test_decode_decodes_valid_json_string(): void {
        $data = array( 'age_limit' => 'open', 'age_offset' => 2, 'enabled' => true );
        $json = wp_json_encode( $data );

        $this->assertSame( $data, Json_Column::decode( $json ) );
    }

    public function test_decode_rejects_php_serialized_data_without_unserializing(): void {
        $serialized_array  = 'a:2:{s:9:"age_limit";s:4:"open";s:10:"age_offset";i:2;}';
        $serialized_object = 'O:8:"stdClass":1:{s:3:"foo";s:3:"bar";}';
        $serialized_string = 's:5:"hello";';
        $serialized_int    = 'i:42;';
        $serialized_bool   = 'b:1;';
        $serialized_null   = 'N;';

        $this->assertNull( Json_Column::decode( $serialized_array ) );
        $this->assertNull( Json_Column::decode( $serialized_object ) );
        $this->assertNull( Json_Column::decode( $serialized_string ) );
        $this->assertNull( Json_Column::decode( $serialized_int ) );
        $this->assertNull( Json_Column::decode( $serialized_bool ) );
        $this->assertNull( Json_Column::decode( $serialized_null ) );
    }

    public function test_decode_handles_scalars_empty_and_null(): void {
        $this->assertNull( Json_Column::decode( null ) );
        $this->assertNull( Json_Column::decode( '' ) );
        $this->assertNull( Json_Column::decode( "  \t\n" ) );
        $this->assertSame( 42, Json_Column::decode( 42 ) );
        $this->assertSame( array( 1, 2 ), Json_Column::decode( array( 1, 2 ) ) );
        $this->assertNull( Json_Column::decode( 'not-valid-json' ) );
    }

    public function test_decode_array_returns_array_for_empty_null_and_serialized(): void {
        $this->assertSame( array(), Json_Column::decode_array( null ) );
        $this->assertSame( array(), Json_Column::decode_array( '' ) );
        $this->assertSame( array(), Json_Column::decode_array( '   ' ) );
        $this->assertSame( array(), Json_Column::decode_array( 'a:1:{s:1:"a";i:1;}' ) );
        $this->assertSame( array(), Json_Column::decode_array( 'invalid json' ) );
    }

    public function test_decode_array_decodes_json_array_or_wraps_scalar(): void {
        $this->assertSame( array( 'a' => 1, 'b' => 'text' ), Json_Column::decode_array( '{"a":1,"b":"text"}' ) );
        $this->assertSame( array( 1, 2, 3 ), Json_Column::decode_array( '[1,2,3]' ) );
        $this->assertSame( array( 'already' => 'array' ), Json_Column::decode_array( array( 'already' => 'array' ) ) );
    }

    public function test_unslash_strips_slashes_recursively(): void {
        $value = array(
            'name'   => "O\\'Brien",
            'nested' => array( 'quote' => 'say \\"hi\\"' ),
            'obj'    => (object) array( 'title' => "Men\\'s Singles" ),
        );

        $unslashed = Json_Column::unslash( $value );
        $this->assertSame( "O'Brien", $unslashed['name'] );
        $this->assertSame( 'say "hi"', $unslashed['nested']['quote'] );
        $this->assertSame( "Men's Singles", $unslashed['obj']->title );
    }

    public function test_decode_unslashed_decodes_json_and_unslashes(): void {
        $data = array( 'note' => "Player\\'s match" );
        $json = wp_json_encode( $data );

        $decoded = Json_Column::decode_unslashed( $json );
        $this->assertSame( "Player's match", $decoded['note'] );
    }

    public function test_rejects_serialized_strings(): void {
        $serialized = 'a:1:{s:3:"key";s:3:"val";}';
        $this->assertNull( Json_Column::decode( $serialized ) );
        $this->assertSame( array(), Json_Column::decode_array( $serialized ) );
        $this->assertNull( Json_Column::decode_roster( $serialized ) );
    }

    public function test_decode_roster_decodes_json_and_rejects_serialized_or_invalid(): void {
        $this->assertSame( array( 10, 20 ), Json_Column::decode_roster( wp_json_encode( array( 10, 20 ) ) ) );
        $this->assertSame( array( 10, 20 ), Json_Column::decode_roster( array( 10, 20 ) ) );
        $this->assertFalse( Json_Column::decode_roster( false ) );
        $this->assertNull( Json_Column::decode_roster( null ) );
        $this->assertNull( Json_Column::decode_roster( '' ) );
        $this->assertNull( Json_Column::decode_roster( 'invalid' ) );
        $this->assertNull( Json_Column::decode_roster( serialize( array( 10, 20 ) ) ) );
    }
}
