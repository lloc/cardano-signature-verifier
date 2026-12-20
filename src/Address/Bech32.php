<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Address;

/**
 * Bech32 as defined in BIP-173, without the 90-character limit.
 *
 * Cardano base addresses are longer than 90 characters, so the limit is
 * replaced by MAX_LENGTH. Bech32m is not supported.
 */
final class Bech32 {

	public const MAX_LENGTH = 128;

	private const CHARSET         = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
	private const GENERATOR       = array( 0x3b6a57b2, 0x26508e6d, 0x1ea119fa, 0x3d4233dd, 0x2a1462b3 );
	private const CHECKSUM_LENGTH = 6;

	/**
	 * @param string $bech32
	 * @return array{hrp: string, data: string} The HRP and the decoded bytes.
	 * @throws InvalidAddress When the input is not a valid Cardano address.
	 */
	public static function decode( string $bech32 ): array {
		if ( strlen( $bech32 ) > self::MAX_LENGTH ) {
			throw new InvalidAddress( InvalidAddressReason::TOO_LONG );
		}

		if ( strtolower( $bech32 ) !== $bech32 && strtoupper( $bech32 ) !== $bech32 ) {
			throw new InvalidAddress( InvalidAddressReason::BECH32_FORMAT );
		}

		$bech32    = strtolower( $bech32 );
		$separator = strrpos( $bech32, '1' );

		if (
			false === $separator
			|| $separator < 1
			|| strlen( $bech32 ) - $separator - 1 < self::CHECKSUM_LENGTH
		) {
			throw new InvalidAddress( InvalidAddressReason::BECH32_FORMAT );
		}

		$hrp    = substr( $bech32, 0, $separator );
		$values = self::to_values( substr( $bech32, $separator + 1 ) );

		self::assert_hrp( $hrp );

		if ( self::polymod( array( ...self::expand_hrp( $hrp ), ...$values ) ) !== 1 ) {
			throw new InvalidAddress( InvalidAddressReason::BECH32_CHECKSUM );
		}

		$payload = array_slice( $values, 0, -self::CHECKSUM_LENGTH );

		return array(
			'hrp'  => $hrp,
			'data' => self::from_five_bits( $payload ),
		);
	}

	public static function encode( string $hrp, string $data ): string {
		self::assert_hrp( $hrp );

		$values  = self::to_five_bits( $data );
		$polymod = self::polymod( array( ...self::expand_hrp( $hrp ), ...$values, 0, 0, 0, 0, 0, 0 ) ) ^ 1;

		for ( $i = 0; $i < self::CHECKSUM_LENGTH; $i++ ) {
			$values[] = ( $polymod >> ( 5 * ( 5 - $i ) ) ) & 31;
		}

		$chars = array_map( static fn ( int $value ): string => self::CHARSET[ $value ], $values );

		return $hrp . '1' . implode( '', $chars );
	}

	private static function assert_hrp( string $hrp ): void {
		if ( '' === $hrp || 1 !== preg_match( '/^[\x21-\x7e]+$/', $hrp ) ) {
			throw new InvalidAddress( InvalidAddressReason::BECH32_FORMAT );
		}
	}

	/**
	 * @param string $chars
	 * @return list<int>
	 * @throws InvalidAddress When the input is not a valid Cardano address.
	 */
	private static function to_values( string $chars ): array {
		$values = array();

		foreach ( str_split( $chars ) as $char ) {
			$value = strpos( self::CHARSET, $char );

			if ( false === $value ) {
				throw new InvalidAddress( InvalidAddressReason::BECH32_FORMAT );
			}

			$values[] = $value;
		}

		return $values;
	}

	/**
	 * @param string $hrp
	 * @return list<int>
	 */
	private static function expand_hrp( string $hrp ): array {
		$high = array();
		$low  = array();

		foreach ( str_split( $hrp ) as $char ) {
			$high[] = ord( $char ) >> 5;
			$low[]  = ord( $char ) & 31;
		}

		return array( ...$high, 0, ...$low );
	}

	/**
	 * @param int[] $values
	 * @phpstan-param list<int> $values
	 */
	private static function polymod( array $values ): int {
		$checksum = 1;

		foreach ( $values as $value ) {
			$top      = $checksum >> 25;
			$checksum = ( ( $checksum & 0x1ffffff ) << 5 ) ^ $value;

			foreach ( self::GENERATOR as $bit => $generator ) {
				$checksum ^= ( ( $top >> $bit ) & 1 ) === 1 ? $generator : 0;
			}
		}

		return $checksum;
	}

	/**
	 * @param string $data
	 * @return list<int>
	 */
	private static function to_five_bits( string $data ): array {
		$accumulator = 0;
		$bits        = 0;
		$values      = array();

		foreach ( str_split( $data ) as $char ) {
			$accumulator = ( ( $accumulator << 8 ) | ord( $char ) ) & 0xffff;
			$bits       += 8;

			while ( $bits >= 5 ) {
				$bits    -= 5;
				$values[] = ( $accumulator >> $bits ) & 31;
			}
		}

		if ( $bits > 0 ) {
			$values[] = ( $accumulator << ( 5 - $bits ) ) & 31;
		}

		return $values;
	}

	/**
	 * Converts 5-bit groups back to bytes. Padding must be shorter than
	 * five bits and all zero.
	 *
	 * @param int[] $values
	 * @phpstan-param list<int> $values
	 * @throws InvalidAddress When the input is not a valid Cardano address.
	 */
	private static function from_five_bits( array $values ): string {
		$accumulator = 0;
		$bits        = 0;
		$bytes       = '';

		foreach ( $values as $value ) {
			$accumulator = ( ( $accumulator << 5 ) | $value ) & 0xfff;
			$bits       += 5;

			if ( $bits >= 8 ) {
				$bits  -= 8;
				$bytes .= chr( ( $accumulator >> $bits ) & 0xff );
			}
		}

		if ( $bits >= 5 || ( ( $accumulator << ( 8 - $bits ) ) & 0xff ) !== 0 ) {
			throw new InvalidAddress( InvalidAddressReason::BECH32_FORMAT );
		}

		return $bytes;
	}
}
