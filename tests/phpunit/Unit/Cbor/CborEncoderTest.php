<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Cbor;

use lloc\CardanoSignatureVerifier\Cbor\ByteString;
use lloc\CardanoSignatureVerifier\Cbor\CborDecoder;
use lloc\CardanoSignatureVerifier\Cbor\CborEncoder;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class CborEncoderTest extends AbstractTestCase {

	/**
	 * @return array<string, array{int, string}>
	 */
	public static function length_provider(): array {
		return array(
			'inline'       => array( 23, '57' ),
			'one byte'     => array( 24, '5818' ),
			'one byte max' => array( 255, '58ff' ),
			'two bytes'    => array( 256, '590100' ),
			'four bytes'   => array( 65536, '5a00010000' ),
		);
	}

	#[DataProvider( 'length_provider' )]
	public function test_uses_shortest_length( int $length, string $head ): void {
		$encoded = CborEncoder::bytes( str_repeat( 'x', $length ) );

		$this->assertSame( $head, bin2hex( substr( $encoded, 0, intdiv( strlen( $head ), 2 ) ) ) );
		$this->assertSame( strlen( $head ) / 2 + $length, strlen( $encoded ) );
	}

	public function test_encodes_text(): void {
		$this->assertSame( '6449455446', bin2hex( CborEncoder::text( 'IETF' ) ) );
	}

	public function test_encodes_sig_structure_that_decodes_back(): void {
		$encoded = CborEncoder::array(
			array(
				'Signature1',
				new ByteString( "\xa1\x01\x27" ),
				new ByteString( '' ),
				new ByteString( 'payload' ),
			)
		);
		$decoded = CborDecoder::decode( $encoded );

		$this->assertIsArray( $decoded );
		$this->assertSame( 'Signature1', $decoded[0] );
		$this->assertInstanceOf( ByteString::class, $decoded[1] );
		$this->assertSame( "\xa1\x01\x27", $decoded[1]->bytes );
		$this->assertInstanceOf( ByteString::class, $decoded[3] );
		$this->assertSame( 'payload', $decoded[3]->bytes );
	}
}
