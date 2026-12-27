<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests;

/**
 * Builds CIP-30 style DataSignatures with libsodium, for negative tests that
 * need a valid signature over a manipulated structure.
 */
final class CoseBuilder {

	/**
	 * @param non-empty-string              $seed
	 * @param string                        $address
	 * @param string                        $payload
	 * @param array<int|string, mixed>|null $protected_header Protected header map,
	 *                                                 default: alg EdDSA and address.
	 * @param array<int|string, mixed>      $unprotected
	 * @param bool                          $tagged
	 * @return array{signature: string, key: string} Hex encoded.
	 */
	public static function sign(
		string $seed,
		string $address,
		string $payload,
		?array $protected_header = null,
		array $unprotected = array( 'hashed' => false ),
		bool $tagged = false
	): array {

		$key_pair = sodium_crypto_sign_seed_keypair( $seed );
		$secret   = sodium_crypto_sign_secretkey( $key_pair );
		$public   = sodium_crypto_sign_publickey( $key_pair );

		$protected_bytes = self::map(
			$protected_header ?? array(
				1         => -8,
				'address' => self::bytes( $address ),
			)
		);
		$to_sign         = self::array(
			array(
				self::text( 'Signature1' ),
				self::bytes( $protected_bytes ),
				self::bytes( '' ),
				self::bytes( $payload ),
			)
		);
		$signature       = sodium_crypto_sign_detached( $to_sign, $secret );

		$sign1 = self::array(
			array(
				self::bytes( $protected_bytes ),
				self::raw( self::map( $unprotected ) ),
				self::bytes( $payload ),
				self::bytes( $signature ),
			)
		);

		if ( $tagged ) {
			$sign1 = "\xd2" . $sign1;
		}

		$key = self::map(
			array(
				1  => 1,
				3  => -8,
				-1 => 6,
				-2 => self::bytes( $public ),
			)
		);

		return array(
			'signature' => bin2hex( $sign1 ),
			'key'       => bin2hex( $key ),
		);
	}

	/**
	 * @param non-empty-string $seed
	 */
	public static function public_key( string $seed ): string {
		return sodium_crypto_sign_publickey( sodium_crypto_sign_seed_keypair( $seed ) );
	}

	/**
	 * Encoded CBOR values are passed as objects so map() can tell them apart
	 * from PHP values that still need encoding.
	 *
	 * @param string $bytes
	 */
	public static function bytes( string $bytes ): \stdClass {
		return (object) array( 'cbor' => self::head( 2, strlen( $bytes ) ) . $bytes );
	}

	/**
	 * Wraps bytes that are already CBOR.
	 *
	 * @param string $cbor
	 */
	public static function raw( string $cbor ): \stdClass {
		return (object) array( 'cbor' => $cbor );
	}

	public static function text( string $text ): \stdClass {
		return (object) array( 'cbor' => self::head( 3, strlen( $text ) ) . $text );
	}

	/**
	 * @param \stdClass[] $items
	 * @phpstan-param list<\stdClass> $items
	 */
	public static function array( array $items ): string {
		$encoded = self::head( 4, count( $items ) );

		foreach ( $items as $item ) {
			$encoded .= self::value( $item );
		}

		return $encoded;
	}

	/**
	 * @param array<int|string, mixed> $map
	 */
	public static function map( array $map ): string {
		$encoded = self::head( 5, count( $map ) );

		foreach ( $map as $key => $value ) {
			$encoded .= self::value( $key ) . self::value( $value );
		}

		return $encoded;
	}

	private static function value( mixed $value ): string {
		return match ( true ) {
			$value instanceof \stdClass => is_string( $value->cbor ) ? $value->cbor : throw new \LogicException( 'Raw CBOR must be a string.' ),
			is_bool( $value ) => $value ? "\xf5" : "\xf4",
			is_int( $value ) && $value >= 0 => self::head( 0, $value ),
			is_int( $value ) => self::head( 1, -1 - $value ),
			is_string( $value ) => self::head( 3, strlen( $value ) ) . $value,
			default => throw new \InvalidArgumentException( 'Unsupported test value.' ),
		};
	}

	private static function head( int $major, int $length ): string {
		$type = $major << 5;

		return match ( true ) {
			$length < 24 => chr( ( $type | $length ) & 0xff ),
			$length <= 0xff => chr( ( $type | 24 ) & 0xff ) . chr( $length & 0xff ),
			default => chr( ( $type | 25 ) & 0xff ) . pack( 'n', $length ),
		};
	}
}
