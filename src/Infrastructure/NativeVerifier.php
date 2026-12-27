<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Infrastructure;

use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Address\AddressType;
use lloc\CardanoSignatureVerifier\Address\InvalidAddress;
use lloc\CardanoSignatureVerifier\Address\KeyHash;
use lloc\CardanoSignatureVerifier\Cose\CoseException;
use lloc\CardanoSignatureVerifier\Cose\CoseKey;
use lloc\CardanoSignatureVerifier\Cose\CoseSign1;
use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

/**
 * Verifies a CIP-30 DataSignature (CIP-8 COSE_Sign1 and COSE_Key) in pure PHP.
 *
 * Needs no binary, no remote service and no chain access. See
 * docs/specs/native-verifier.md for the steps.
 */
final readonly class NativeVerifier implements SignatureVerifierInterface {

	public const WARNING_PAYLOAD_NOT_CHECKED  = 'payload_not_checked';
	public const WARNING_STAKE_KEY_NOT_SIGNED = 'stake_key_not_signed';

	/** Input limits, shared with the CLI backend. */
	public const MAX_SIGNATURE_HEX = 8192;
	public const MAX_KEY_HEX       = 512;

	/**
	 * @param int|null $network Address::NETWORK_MAINNET or NETWORK_TESTNET to
	 *                          require, null to accept both.
	 */
	public function __construct( private ?int $network = null ) {
	}

	public function verify( VerifySignatureCommand $command ): VerificationResult {
		try {
			return $this->check( $command );
		} catch ( CoseException $exception ) {
			return VerificationResult::invalid( $exception->error_code );
		}
	}

	private function check( VerifySignatureCommand $command ): VerificationResult {
		$key   = CoseKey::from_bytes( self::hex_to_bytes( $command->public_key, self::MAX_KEY_HEX ) );
		$sign1 = CoseSign1::from_bytes( self::hex_to_bytes( $command->signature, self::MAX_SIGNATURE_HEX ) );

		if ( null !== $key->kid && null !== $sign1->kid && $key->kid !== $sign1->kid ) {
			throw new CoseException( VerificationErrorCode::UNSUPPORTED_KEY );
		}

		if ( ! sodium_crypto_sign_verify_detached( $sign1->signature, $sign1->signed_data(), $key->public_key ) ) {
			throw new CoseException( VerificationErrorCode::INVALID_SIGNATURE );
		}

		$address = self::signer( $sign1->address, $key->public_key );
		$this->assert_expectations( $command, $address, $sign1->payload );

		return $this->result( $command, $address, $sign1->payload, $key->public_key );
	}

	/**
	 * Decodes the header address and checks that the public key belongs to it.
	 * Without this check anyone could sign with their own key and put another
	 * person's address in the header.
	 *
	 * @param string $address_bytes
	 * @param string $public_key
	 * @throws CoseException When the structure cannot be verified.
	 */
	private static function signer( string $address_bytes, string $public_key ): Address {
		try {
			$address = Address::from_bytes( $address_bytes );
		} catch ( InvalidAddress ) {
			throw new CoseException( VerificationErrorCode::ADDRESS_INVALID );
		}

		$credential = $address->signing_credential();

		if ( ! $credential->is_key() ) {
			throw new CoseException( VerificationErrorCode::SCRIPT_ADDRESS );
		}

		if ( ! hash_equals( $credential->hash, KeyHash::from_public_key( $public_key ) ) ) {
			throw new CoseException( VerificationErrorCode::ADDRESS_KEY_MISMATCH );
		}

		return $address;
	}

	private function assert_expectations(
		VerifySignatureCommand $command,
		Address $address,
		string $payload
	): void {

		if ( null !== $command->address && '' !== $command->address ) {
			try {
				$expected = Address::from_bech32( $command->address );
			} catch ( InvalidAddress ) {
				throw new CoseException( VerificationErrorCode::ADDRESS_MISMATCH );
			}

			if ( $expected->bytes !== $address->bytes ) {
				throw new CoseException( VerificationErrorCode::ADDRESS_MISMATCH );
			}
		}

		if ( null !== $this->network && $this->network !== $address->network ) {
			throw new CoseException( VerificationErrorCode::NETWORK_MISMATCH );
		}

		if ( null !== $command->message && ! hash_equals( $command->message, $payload ) ) {
			throw new CoseException( VerificationErrorCode::MESSAGE_MISMATCH );
		}
	}

	private function result(
		VerifySignatureCommand $command,
		Address $address,
		string $payload,
		string $public_key
	): VerificationResult {

		$stake_key_signed = AddressType::REWARD === $address->type;
		$reward           = $address->reward_address();
		$warnings         = array();

		if ( null === $command->message ) {
			$warnings[] = self::WARNING_PAYLOAD_NOT_CHECKED;
		}

		if ( ! $stake_key_signed && null !== $reward ) {
			$warnings[] = self::WARNING_STAKE_KEY_NOT_SIGNED;
		}

		return VerificationResult::valid(
			message: $payload,
			address: $address->to_bech32(),
			public_key: bin2hex( $public_key ),
			stake_key: $reward?->to_bech32(),
			algorithm: 'Ed25519',
			warnings: $warnings,
			stake_key_signed: $stake_key_signed
		);
	}

	/**
	 * Decodes hex input, also used by the CLI backend to check its input.
	 *
	 * @internal
	 * @param string $hex
	 * @param int    $max_length
	 * @throws CoseException When the input is empty, too long or not hex.
	 */
	public static function hex_to_bytes( string $hex, int $max_length ): string {
		if (
			'' === $hex
			|| strlen( $hex ) > $max_length
			|| strlen( $hex ) % 2 !== 0
			|| ! ctype_xdigit( $hex )
		) {
			throw new CoseException( VerificationErrorCode::MALFORMED_INPUT );
		}

		return (string) hex2bin( $hex );
	}
}
