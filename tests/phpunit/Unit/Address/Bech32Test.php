<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Address;

use lloc\CardanoSignatureVerifier\Address\Bech32;
use lloc\CardanoSignatureVerifier\Address\InvalidAddress;
use lloc\CardanoSignatureVerifier\Address\InvalidAddressReason;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class Bech32Test extends AbstractTestCase {

	/**
	 * Valid strings from the BIP-173 test vectors.
	 *
	 * @return array<string, array{string}>
	 */
	public static function valid_provider(): array {
		return array(
			'shortest'               => array( 'a12uel5l' ),
			'all characters'         => array( 'abcdef1qpzry9x8gf2tvdw0s3jn54khce6mua7lmqqqxw' ),
			'separator in hrp'       => array( 'split1checkupstagehandshakeupstreamerranterredcaperred2y9e3w' ),
			'empty data, symbol hrp' => array( '?1ezyfcl' ),
		);
	}

	#[DataProvider( 'valid_provider' )]
	public function test_decode_and_encode_round_trip( string $bech32 ): void {
		$decoded = Bech32::decode( $bech32 );

		$this->assertSame( $bech32, Bech32::encode( $decoded['hrp'], $decoded['data'] ) );
	}

	public function test_decode_accepts_uppercase(): void {
		$this->assertSame( 'a', Bech32::decode( 'A12UEL5L' )['hrp'] );
	}

	/**
	 * @return array<string, array{string, InvalidAddressReason}>
	 */
	public static function invalid_provider(): array {
		return array(
			'mixed case'         => array( 'A12uel5l', InvalidAddressReason::BECH32_FORMAT ),
			'no separator'       => array( 'pzry9x0s0muk', InvalidAddressReason::BECH32_FORMAT ),
			'empty hrp'          => array( '1pzry9x0s0muk', InvalidAddressReason::BECH32_FORMAT ),
			'checksum too short' => array( 'a1qqqqq', InvalidAddressReason::BECH32_FORMAT ),
			'invalid character'  => array( 'a1b2uel5l', InvalidAddressReason::BECH32_FORMAT ),
			'flipped character'  => array( 'a12uel5m', InvalidAddressReason::BECH32_CHECKSUM ),
			'bech32m checksum'   => array( 'a1lqfn3a', InvalidAddressReason::BECH32_CHECKSUM ),
			'too long'           => array( 'a1' . str_repeat( 'q', 127 ), InvalidAddressReason::TOO_LONG ),
		);
	}

	#[DataProvider( 'invalid_provider' )]
	public function test_decode_rejects( string $bech32, InvalidAddressReason $reason ): void {
		try {
			Bech32::decode( $bech32 );
			$this->fail( 'Expected InvalidAddress.' );
		} catch ( InvalidAddress $exception ) {
			$this->assertSame( $reason, $exception->reason );
		}
	}

	/**
	 * @return array<string, array{list<int>}>
	 */
	public static function padding_provider(): array {
		return array(
			'five padding bits' => array( array( 1 ) ),
			'non-zero padding'  => array( array( 0, 1 ) ),
		);
	}

	/**
	 * @param int[] $values
	 * @phpstan-param list<int> $values
	 */
	#[DataProvider( 'padding_provider' )]
	public function test_decode_rejects_bad_padding( array $values ): void {
		$this->expectException( InvalidAddress::class );

		Bech32::decode( self::with_checksum( 'a', $values ) );
	}

	/**
	 * Builds a Bech32 string from raw 5-bit values with a valid checksum.
	 *
	 * @param string $hrp
	 * @param int[]  $values
	 * @phpstan-param list<int> $values
	 */
	private static function with_checksum( string $hrp, array $values ): string {
		$charset   = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
		$generator = array( 0x3b6a57b2, 0x26508e6d, 0x1ea119fa, 0x3d4233dd, 0x2a1462b3 );
		$expanded  = array();

		foreach ( str_split( $hrp ) as $char ) {
			$expanded[] = ord( $char ) >> 5;
		}

		$expanded[] = 0;

		foreach ( str_split( $hrp ) as $char ) {
			$expanded[] = ord( $char ) & 31;
		}

		$checksum = 1;

		foreach ( array( ...$expanded, ...$values, 0, 0, 0, 0, 0, 0 ) as $value ) {
			$top      = $checksum >> 25;
			$checksum = ( ( $checksum & 0x1ffffff ) << 5 ) ^ $value;

			foreach ( $generator as $bit => $item ) {
				$checksum ^= ( ( $top >> $bit ) & 1 ) === 1 ? $item : 0;
			}
		}

		$checksum ^= 1;

		for ( $i = 0; $i < 6; $i++ ) {
			$values[] = ( $checksum >> ( 5 * ( 5 - $i ) ) ) & 31;
		}

		$chars = array_map( static fn ( int $value ): string => $charset[ $value ], $values );

		return $hrp . '1' . implode( '', $chars );
	}
}
