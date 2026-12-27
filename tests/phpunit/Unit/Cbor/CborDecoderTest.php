<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Cbor;

use lloc\CardanoSignatureVerifier\Cbor\ByteString;
use lloc\CardanoSignatureVerifier\Cbor\CborDecoder;
use lloc\CardanoSignatureVerifier\Cbor\CborException;
use lloc\CardanoSignatureVerifier\Cbor\CborMap;
use lloc\CardanoSignatureVerifier\Cbor\Tagged;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class CborDecoderTest extends AbstractTestCase {

	/**
	 * Examples from RFC 8949, Appendix A.
	 *
	 * @return array<string, array{string, mixed}>
	 */
	public static function scalar_provider(): array {
		return array(
			'zero'           => array( '00', 0 ),
			'twenty-three'   => array( '17', 23 ),
			'twenty-four'    => array( '1818', 24 ),
			'thousand'       => array( '1903e8', 1000 ),
			'million'        => array( '1a000f4240', 1000000 ),
			'large'          => array( '1b000000e8d4a51000', 1000000000000 ),
			'minus one'      => array( '20', -1 ),
			'minus thousand' => array( '3903e7', -1000 ),
			'false'          => array( 'f4', false ),
			'true'           => array( 'f5', true ),
			'null'           => array( 'f6', null ),
			'text'           => array( '6449455446', 'IETF' ),
			'unicode text'   => array( '62c3bc', "\u{00fc}" ),
			'empty list'     => array( '80', array() ),
			'list'           => array( '83010203', array( 1, 2, 3 ) ),
			'nested list'    => array( '8301820203820405', array( 1, array( 2, 3 ), array( 4, 5 ) ) ),
		);
	}

	#[DataProvider( 'scalar_provider' )]
	public function test_decodes_rfc_examples( string $hex, mixed $expected ): void {
		$this->assertSame( $expected, CborDecoder::decode( (string) hex2bin( $hex ) ) );
	}

	public function test_decodes_byte_string(): void {
		$value = CborDecoder::decode( (string) hex2bin( '4401020304' ) );

		$this->assertInstanceOf( ByteString::class, $value );
		$this->assertSame( "\x01\x02\x03\x04", $value->bytes );
	}

	public function test_decodes_map_with_int_and_text_keys(): void {
		// {1: 2, "1": "a"}: a PHP array would merge both keys.
		$map = CborDecoder::decode( (string) hex2bin( 'a2010261316161' ) );
		$this->assertInstanceOf( CborMap::class, $map );
		$this->assertSame( 2, $map->get( 1 ) );
		$this->assertSame( 'a', $map->get( '1' ) );
		$this->assertNull( $map->get( 'missing' ) );
	}

	public function test_decodes_tag(): void {
		$value = CborDecoder::decode( (string) hex2bin( 'd28100' ) );

		$this->assertInstanceOf( Tagged::class, $value );
		$this->assertSame( 18, $value->tag );
		$this->assertSame( array( 0 ), $value->value );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function invalid_provider(): array {
		return array(
			'empty'                      => array( '' ),
			'trailing byte'              => array( '0000' ),
			'truncated integer'          => array( '19ff' ),
			'truncated bytes'            => array( '4401' ),
			'indefinite array'           => array( '9f01ff' ),
			'indefinite bytes'           => array( '5f4101ff' ),
			'reserved info'              => array( '1c' ),
			'float'                      => array( 'f93c00' ),
			'undefined'                  => array( 'f7' ),
			'simple value'               => array( 'f820' ),
			'integer beyond PHP_INT_MAX' => array( '1bffffffffffffffff' ),
			'invalid utf-8'              => array( '61ff' ),
			'map key not int or text'    => array( 'a1f400' ),
			'duplicate map key'          => array( 'a201000100' ),
			'array longer than input'    => array( '9a0000ffff' ),
			'nesting too deep'           => array( '8181818181' ),
			'tags nested too deep'       => array( 'c6c6c6c6c601' ),
			'map count overflows int'    => array( 'bb7fffffffffffffff' ),
		);
	}

	#[DataProvider( 'invalid_provider' )]
	public function test_rejects( string $hex ): void {
		$this->expectException( CborException::class );

		CborDecoder::decode( (string) hex2bin( $hex ) );
	}

	/**
	 * A map of n entries needs at least 2n bytes. Three entries in three bytes
	 * must fail before any entry is read.
	 *
	 * @return array<string, array{string}>
	 */
	public static function map_longer_than_input_provider(): array {
		return array(
			'three entries in three bytes' => array( 'a3010203' ),
			'one entry in one byte'        => array( 'a101' ),
		);
	}

	#[DataProvider( 'map_longer_than_input_provider' )]
	public function test_rejects_map_longer_than_input_up_front( string $hex ): void {
		$this->expectException( CborException::class );
		$this->expectExceptionMessage( 'Container longer than the input.' );

		CborDecoder::decode( (string) hex2bin( $hex ) );
	}

	public function test_map_that_fits_exactly(): void {
		$map = CborDecoder::decode( (string) hex2bin( 'a201020304' ) );

		$this->assertInstanceOf( CborMap::class, $map );
		$this->assertSame( 2, $map->get( 1 ) );
		$this->assertSame( 4, $map->get( 3 ) );
	}

	public function test_huge_map_count_fails_as_cbor_error(): void {
		$this->expectException( CborException::class );
		$this->expectExceptionMessage( 'Container longer than the input.' );

		CborDecoder::decode( (string) hex2bin( 'bb7fffffffffffffff' ) );
	}

	public function test_depth_limit_is_configurable(): void {
		$this->assertSame( array( array( array( array( array( 0 ) ) ) ) ), CborDecoder::decode( (string) hex2bin( '818181818100' ), 5 ) );
	}
}
