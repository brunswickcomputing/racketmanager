<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Value_Objects;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Value_Objects\Json_Encoder;
use stdClass;

final class Json_Encoder_Test extends TestCase {

	public function test_encode_valid_json_returns_encoded_string(): void {
		$data = array(
			'name' => 'John Doe',
			'age'  => 30,
		);

		$result = Json_Encoder::encode( $data );
		self::assertSame( '{"name":"John Doe","age":30}', $result );
	}

	public function test_encode_scalar_and_null_values(): void {
		self::assertSame( '123', Json_Encoder::encode( 123 ) );
		self::assertSame( '12.34', Json_Encoder::encode( 12.34 ) );
		self::assertSame( 'true', Json_Encoder::encode( true ) );
		self::assertSame( 'null', Json_Encoder::encode( null ) );
	}

	public function test_encode_recovers_invalid_utf8_string(): void {
		$invalid_utf8 = "\xB1\x31";
		$result       = Json_Encoder::encode( $invalid_utf8 );

		self::assertIsString( $result );
		self::assertNotFalse( $result );
		self::assertJson( $result );
	}

	public function test_encode_recovers_nested_array_with_invalid_utf8(): void {
		$invalid_utf8 = "\xB1\x31";
		$data         = array(
			'nested' => array(
				'key' => $invalid_utf8,
			),
		);

		$result = Json_Encoder::encode( $data );

		self::assertIsString( $result );
		self::assertJson( $result );
		$decoded = json_decode( $result, true );
		self::assertIsArray( $decoded );
		self::assertArrayHasKey( 'nested', $decoded );
	}

	public function test_encode_recovers_stdclass_object_with_invalid_utf8(): void {
		$invalid_utf8         = "\xB1\x31";
		$obj                  = new stdClass();
		$obj->prop            = $invalid_utf8;
		$obj->nested          = new stdClass();
		$obj->nested->subprop = 'valid';

		$result = Json_Encoder::encode( $obj );

		self::assertIsString( $result );
		self::assertJson( $result );
		$decoded = json_decode( $result );
		self::assertInstanceOf( stdClass::class, $decoded );
		self::assertSame( 'valid', $decoded->nested->subprop );
	}

	public function test_encode_recursively_handles_array_and_object_keys(): void {
		$data = array(
			'greeting' => 'hello',
			1          => 'number key',
		);

		$result = Json_Encoder::encode( $data );
		self::assertJson( $result );
	}

	public function test_encode_returns_false_when_depth_limit_exceeded(): void {
		$root    = array();
		$current = &$root;
		for ( $i = 0; $i < 520; $i++ ) {
			$current['child'] = array();
			$current          = &$current['child'];
		}
		unset( $current );

		// Force UTF-8 error at deep level so fallback sanitize() is invoked
		$current = &$root;
		for ( $i = 0; $i < 515; $i++ ) {
			$current = &$current['child'];
		}
		$current['invalid'] = "\xB1\x31";
		unset( $current );

		$result = Json_Encoder::encode( $root );
		self::assertFalse( $result );
	}
}
