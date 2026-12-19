<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Infrastructure;

use Closure;
use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

final readonly class CardanoSignerCliVerifier implements SignatureVerifierInterface {

	/**
	 * @param Closure(string): (string|null) $executor
	 * @param string                         $binary
	 */
	public function __construct(
		private Closure $executor,
		private string $binary = '/usr/local/bin/cardano-signer',
	) {
	}

	public function verify( VerifySignatureCommand $command ): VerificationResult {
		$parts = array(
			escapeshellarg( $this->binary ),
			'verify',
			'--cip8',
			'--cose-sign1',
			escapeshellarg( $command->signature ),
			'--cose-key',
			escapeshellarg( $command->public_key ),
		);

		if ( $command->address ) {
			$parts[] = '--address';
			$parts[] = escapeshellarg( $command->address );
		}

		// Extended output carries payloadDataHex, which the payload check needs.
		$parts[] = '--json-extended';

		$cmd    = implode( ' ', $parts ) . ' 2>&1';
		$output = ( $this->executor )( $cmd );

		if ( ! is_string( $output ) || trim( $output ) === '' ) {
			return VerificationResult::invalid( VerificationErrorCode::CLI_NO_OUTPUT );
		}

		$data = json_decode( $output, true );

		if ( ! is_array( $data ) ) {
			return VerificationResult::invalid( VerificationErrorCode::CLI_INVALID_JSON );
		}

		if ( ! (bool) ( $data['result'] ?? false ) ) {
			return VerificationResult::invalid( VerificationErrorCode::INVALID_SIGNATURE );
		}

		$warnings = array();

		if ( null === $command->message || '' === $command->message ) {
			// Nothing to compare: the signature is valid, but over any payload.
			$warnings[] = 'payload_not_checked';
		} elseif ( ! $this->payload_matches( $data, $command->message ) ) {
			return VerificationResult::invalid( VerificationErrorCode::MESSAGE_MISMATCH );
		}

		return VerificationResult::valid(
			message: '' === $command->message ? null : $command->message,
			address: $command->address,
			public_key: $command->public_key,
			algorithm: 'Ed25519',
			warnings: $warnings
		);
	}

	/**
	 * Compares the signed payload reported by cardano-signer with the expected message.
	 *
	 * A hashed payload reports the hash, so it never matches the plain message.
	 *
	 * @param array<mixed> $data
	 * @param string       $message
	 */
	private function payload_matches( array $data, string $message ): bool {
		$payload_hex = $data['payloadDataHex'] ?? null;

		if ( ! is_string( $payload_hex ) ) {
			return false;
		}

		return hash_equals( bin2hex( $message ), strtolower( $payload_hex ) );
	}
}
