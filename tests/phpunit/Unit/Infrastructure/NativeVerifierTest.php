<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Infrastructure;

use lloc\CardanoAddress\Address;
use lloc\CardanoAddress\Credential;
use lloc\CardanoAddress\KeyHash;
use lloc\CardanoSignatureVerifier\Infrastructure\NativeVerifier;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use lloc\CardanoSignatureVerifier\Tests\CoseBuilder;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use PHPUnit\Framework\Attributes\DataProvider;

class NativeVerifierTest extends AbstractTestCase {

	private const PAYLOAD = '{"action":"login","nonce":"test"}';

	/**
	 * Real CIP-30 signatures from the Cardano Foundation's test suite.
	 *
	 * @return array<string, array{array{signature: string, key: string, message: string|null, address: string|null, valid: bool, errorCode: string|null}}>
	 * @throws \UnexpectedValueException When the fixture does not match.
	 */
	public static function cardano_foundation_provider(): array {
		$cases = array();

		foreach ( self::fixture_array( self::json_fixture( 'cf-datasignature.json' ), 'cases' ) as $test_case ) {
			if ( ! is_array( $test_case ) ) {
				throw new \UnexpectedValueException( 'Fixture case is not an object.' );
			}

			$cases[ self::fixture_string( $test_case, 'name' ) ] = array(
				array(
					'signature' => self::fixture_string( $test_case, 'signature' ),
					'key'       => self::fixture_string( $test_case, 'key' ),
					'message'   => self::fixture_nullable_string( $test_case, 'message' ),
					'address'   => self::fixture_nullable_string( $test_case, 'address' ),
					'valid'     => true === ( $test_case['valid'] ?? null ),
					'errorCode' => self::fixture_nullable_string( $test_case, 'errorCode' ),
				),
			);
		}

		return $cases;
	}

	/**
	 * @param array{signature: string, key: string, message: string|null, address: string|null, valid: bool, errorCode: string|null} $test_case
	 */
	#[DataProvider( 'cardano_foundation_provider' )]
	public function test_cardano_foundation_vectors( array $test_case ): void {
		$result = ( new NativeVerifier() )->verify(
			new VerifySignatureCommand(
				message: $test_case['message'],
				signature: $test_case['signature'],
				public_key: $test_case['key'],
				address: $test_case['address'],
			)
		);

		$this->assertSame( $test_case['valid'], $result->valid );
		$this->assertSame( $test_case['errorCode'], $result->error_code?->value );
	}

	public function test_reward_address_signature_proves_the_stake_key(): void {
		$result = $this->verify_built( self::reward_address(), message: self::PAYLOAD );

		$this->assertTrue( $result->valid );
		$this->assertTrue( $result->stake_key_signed );
		$this->assertSame( self::PAYLOAD, $result->message );
		$this->assertSame( self::reward_address()->to_bech32(), $result->stake_key );
		$this->assertSame( self::reward_address()->to_bech32(), $result->address );
		$this->assertSame( bin2hex( CoseBuilder::public_key( self::seed( 'a' ) ) ), $result->public_key );
		$this->assertSame( array(), $result->warnings );
	}

	public function test_base_address_signature_derives_the_stake_address(): void {
		$base   = Address::from_bytes(
			"\x00" . self::key_hash( 'a' ) . self::key_hash( 's' )
		);
		$result = $this->verify_built( $base, message: self::PAYLOAD );

		$this->assertTrue( $result->valid );
		$this->assertFalse( $result->stake_key_signed );
		$this->assertSame( array( NativeVerifier::WARNING_STAKE_KEY_NOT_SIGNED ), $result->warnings );
		$this->assertSame(
			Address::from_bytes( "\xe0" . self::key_hash( 's' ) )->to_bech32(),
			$result->stake_key
		);
	}

	public function test_null_message_returns_the_payload_with_a_warning(): void {
		$result = $this->verify_built( self::reward_address(), message: null );

		$this->assertTrue( $result->valid );
		$this->assertSame( self::PAYLOAD, $result->message );
		$this->assertSame( array( NativeVerifier::WARNING_PAYLOAD_NOT_CHECKED ), $result->warnings );
	}

	public function test_accepts_tagged_cose_sign1(): void {
		$result = $this->verify_built( self::reward_address(), tagged: true );

		$this->assertTrue( $result->valid );
	}

	public function test_rejects_someone_elses_address_in_the_header(): void {
		// Valid signature by key "x", but the header claims the address of key "a".
		$built = CoseBuilder::sign( self::seed( 'x' ), self::reward_address()->bytes, self::PAYLOAD );

		$this->assert_error( VerificationErrorCode::ADDRESS_KEY_MISMATCH, $built );
	}

	public function test_rejects_a_stake_key_signature_for_a_foreign_payment_part(): void {
		// Base address: payment part of key "a", stake part of the signer "x".
		$mixed = "\x00" . self::key_hash( 'a' ) . self::key_hash( 'x' );
		$built = CoseBuilder::sign( self::seed( 'x' ), $mixed, self::PAYLOAD );

		$this->assert_error( VerificationErrorCode::ADDRESS_KEY_MISMATCH, $built );
	}

	public function test_rejects_script_address(): void {
		$script = Address::from_bytes( "\xf0" . str_repeat( "\x01", Credential::HASH_LENGTH ) );
		$built  = CoseBuilder::sign( self::seed( 'a' ), $script->bytes, self::PAYLOAD );

		$this->assert_error( VerificationErrorCode::SCRIPT_ADDRESS, $built );
	}

	public function test_rejects_byron_or_broken_header_address(): void {
		$built = CoseBuilder::sign( self::seed( 'a' ), "\x82" . self::key_hash( 'a' ), self::PAYLOAD );

		$this->assert_error( VerificationErrorCode::ADDRESS_INVALID, $built );
	}

	public function test_rejects_other_network(): void {
		$built    = CoseBuilder::sign( self::seed( 'a' ), self::reward_address()->bytes, self::PAYLOAD );
		$verifier = new NativeVerifier( Address::NETWORK_MAINNET );

		$result = $verifier->verify(
			new VerifySignatureCommand(
				message: null,
				signature: $built['signature'],
				public_key: $built['key'],
			)
		);

		$this->assertSame( VerificationErrorCode::NETWORK_MISMATCH, $result->error_code );
	}

	public function test_rejects_flipped_signature_bit(): void {
		$built              = CoseBuilder::sign( self::seed( 'a' ), self::reward_address()->bytes, self::PAYLOAD );
		$bytes              = (string) hex2bin( $built['signature'] );
		$last               = strlen( $bytes ) - 1;
		$bytes[ $last ]     = chr( ord( $bytes[ $last ] ) ^ 0x01 );
		$built['signature'] = bin2hex( $bytes );

		$this->assert_error( VerificationErrorCode::INVALID_SIGNATURE, $built );
	}

	public function test_rejects_reencoded_protected_header(): void {
		// Same header content, other key order: a different byte string, so
		// the signature over the original bytes must not verify.
		$address   = self::reward_address()->bytes;
		$original  = CoseBuilder::sign( self::seed( 'a' ), $address, self::PAYLOAD );
		$reordered = CoseBuilder::sign(
			self::seed( 'a' ),
			$address,
			self::PAYLOAD,
			array(
				'address' => CoseBuilder::bytes( $address ),
				1         => -8,
			)
		);
		$mixed     = array(
			'signature' => self::swap_signature( $reordered['signature'], $original['signature'] ),
			'key'       => $original['key'],
		);

		$this->assert_error( VerificationErrorCode::INVALID_SIGNATURE, $mixed );
	}

	public function test_rejects_hashed_payload(): void {
		$built = CoseBuilder::sign(
			self::seed( 'a' ),
			self::reward_address()->bytes,
			self::PAYLOAD,
			unprotected: array( 'hashed' => true )
		);

		$this->assert_error( VerificationErrorCode::HASHED_PAYLOAD, $built );
	}

	public function test_rejects_other_algorithm(): void {
		$built = CoseBuilder::sign(
			self::seed( 'a' ),
			self::reward_address()->bytes,
			self::PAYLOAD,
			array(
				1         => -7,
				'address' => CoseBuilder::bytes( self::reward_address()->bytes ),
			)
		);

		$this->assert_error( VerificationErrorCode::UNSUPPORTED_ALGORITHM, $built );
	}

	public function test_rejects_kid_mismatch(): void {
		$address      = self::reward_address()->bytes;
		$built        = CoseBuilder::sign(
			self::seed( 'a' ),
			$address,
			self::PAYLOAD,
			array(
				1         => -8,
				4         => CoseBuilder::bytes( 'one' ),
				'address' => CoseBuilder::bytes( $address ),
			)
		);
		$public       = CoseBuilder::public_key( self::seed( 'a' ) );
		$built['key'] = bin2hex(
			CoseBuilder::map(
				array(
					1  => 1,
					2  => CoseBuilder::bytes( 'two' ),
					3  => -8,
					-1 => 6,
					-2 => CoseBuilder::bytes( $public ),
				)
			)
		);

		$this->assert_error( VerificationErrorCode::UNSUPPORTED_KEY, $built );
	}

	/**
	 * @return array<string, array{string, string, VerificationErrorCode}>
	 */
	public static function malformed_provider(): array {
		$valid       = CoseBuilder::sign( self::seed( 'a' ), self::reward_address()->bytes, self::PAYLOAD );
		$wrong_curve = bin2hex(
			CoseBuilder::map(
				array(
					1  => 1,
					3  => -8,
					-1 => 7,
					-2 => CoseBuilder::bytes( CoseBuilder::public_key( self::seed( 'a' ) ) ),
				)
			)
		);
		$malformed   = VerificationErrorCode::MALFORMED_INPUT;
		$unsupported = VerificationErrorCode::UNSUPPORTED_KEY;

		return array(
			'empty signature'    => array( '', $valid['key'], $malformed ),
			'odd hex length'     => array( 'abc', $valid['key'], $malformed ),
			'not hex'            => array( 'zz', $valid['key'], $malformed ),
			'signature too long' => array( str_repeat( '00', 4097 ), $valid['key'], $malformed ),
			'key too long'       => array( $valid['signature'], str_repeat( '00', 257 ), $malformed ),
			'trailing bytes'     => array( $valid['signature'] . '00', $valid['key'], $malformed ),
			'not an array'       => array( '01', $valid['key'], $malformed ),
			'huge map as key'    => array( $valid['signature'], 'bb7fffffffffffffff', $malformed ),
			'huge map'           => array( 'bb7fffffffffffffff', $valid['key'], $malformed ),
			'key not a map'      => array( $valid['signature'], '01', $malformed ),
			'wrong curve'        => array( $valid['signature'], $wrong_curve, $unsupported ),
		);
	}

	#[DataProvider( 'malformed_provider' )]
	public function test_rejects_malformed_input(
		string $signature,
		string $key,
		VerificationErrorCode $expected
	): void {

		$this->assert_error(
			$expected,
			array(
				'signature' => $signature,
				'key'       => $key,
			)
		);
	}

	public function test_rejects_unexpected_address_and_message(): void {
		$built    = CoseBuilder::sign( self::seed( 'a' ), self::reward_address()->bytes, self::PAYLOAD );
		$verifier = new NativeVerifier();
		$other    = Address::from_bytes( "\xe0" . self::key_hash( 'x' ) )->to_bech32();

		$wrong_address = $verifier->verify(
			new VerifySignatureCommand(
				message: null,
				signature: $built['signature'],
				public_key: $built['key'],
				address: $other,
			)
		);
		$wrong_message = $verifier->verify(
			new VerifySignatureCommand(
				message: 'something else',
				signature: $built['signature'],
				public_key: $built['key'],
			)
		);

		$this->assertSame( VerificationErrorCode::ADDRESS_MISMATCH, $wrong_address->error_code );
		$this->assertSame( VerificationErrorCode::MESSAGE_MISMATCH, $wrong_message->error_code );
	}

	/**
	 * @param string $char
	 * @return non-empty-string
	 * @throws \LogicException When the precondition is broken.
	 */
	private static function seed( string $char ): string {
		$seed = str_repeat( $char, SODIUM_CRYPTO_SIGN_SEEDBYTES );

		if ( '' === $seed ) {
			throw new \LogicException( 'Empty seed.' );
		}

		return $seed;
	}

	private static function key_hash( string $char ): string {
		return KeyHash::from_public_key( CoseBuilder::public_key( self::seed( $char ) ) );
	}

	private static function reward_address(): Address {
		return Address::from_bytes( "\xe0" . self::key_hash( 'a' ) );
	}

	/**
	 * Puts the signature bytes of $from into the structure of $into.
	 *
	 * @param string $into
	 * @param string $from
	 */
	private static function swap_signature( string $into, string $from ): string {
		return substr( $into, 0, -128 ) . substr( $from, -128 );
	}

	private function verify_built(
		Address $address,
		?string $message = self::PAYLOAD,
		bool $tagged = false
	): VerificationResult {

		$seed  = self::seed( 'a' );
		$built = CoseBuilder::sign( $seed, $address->bytes, self::PAYLOAD, tagged: $tagged );

		return ( new NativeVerifier() )->verify(
			new VerifySignatureCommand(
				message: $message,
				signature: $built['signature'],
				public_key: $built['key'],
			)
		);
	}

	/**
	 * @param VerificationErrorCode                 $expected
	 * @param array{signature: string, key: string} $built
	 */
	private function assert_error( VerificationErrorCode $expected, array $built ): void {
		$result = ( new NativeVerifier() )->verify(
			new VerifySignatureCommand(
				message: null,
				signature: $built['signature'],
				public_key: $built['key'],
			)
		);

		$this->assertFalse( $result->valid );
		$this->assertSame( $expected, $result->error_code );
	}
}
