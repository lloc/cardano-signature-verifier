<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Infrastructure;

use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;

final readonly class RemoteHttpVerifier implements SignatureVerifierInterface {

	public function __construct(
		private string $endpoint,
		private int $timeout = 10,
		private ?string $api_key = null,
	) {
	}

	public function verify( VerifySignatureCommand $command ): VerificationResult {
		$payload = array(
			'message'   => $command->message,
			'signature' => $command->signature,
			'key'       => $command->public_key,
			'address'   => $command->address,
			'format'    => 'cip30',
		);

		$body = wp_json_encode( $payload );

		// Fails only on invalid UTF-8 in the input.
		if ( false === $body ) {
			return VerificationResult::invalid( VerificationErrorCode::MALFORMED_INPUT );
		}

		$args = array(
			'timeout' => $this->timeout,
			'headers' => array_filter(
				array(
					'Content-Type'  => 'application/json',
					'Authorization' => $this->api_key ? 'Bearer ' . $this->api_key : null,
				)
			),
			'body'    => $body,
		);

		$response = wp_remote_post( $this->endpoint, $args );

		if ( is_wp_error( $response ) ) {
			return VerificationResult::invalid( VerificationErrorCode::VERIFIER_UNREACHABLE );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status || ! is_array( $data ) ) {
			return VerificationResult::invalid( VerificationErrorCode::INVALID_VERIFIER_RESPONSE );
		}

		$valid = $data['valid'] ?? false;

		if ( ! is_bool( $valid ) ) {
			return VerificationResult::invalid( VerificationErrorCode::INVALID_VERIFIER_RESPONSE );
		}

		if ( ! $valid ) {
			return VerificationResult::invalid(
				$this->error_code( $data['error_code'] ?? null ),
				$this->warnings( $data['warnings'] ?? array() )
			);
		}

		$fields = array();

		foreach ( array( 'message', 'address', 'public_key', 'stake_key', 'algorithm' ) as $field ) {
			$value = $data[ $field ] ?? null;

			if ( null !== $value && ! is_string( $value ) ) {
				return VerificationResult::invalid( VerificationErrorCode::INVALID_VERIFIER_RESPONSE );
			}

			$fields[ $field ] = $value;
		}

		// Never trust the service to have applied the expectations: check both.
		if ( null !== $command->message && $fields['message'] !== $command->message ) {
			return VerificationResult::invalid( VerificationErrorCode::MESSAGE_MISMATCH );
		}

		// Bech32 is case-insensitive as long as the case is not mixed.
		if ( null !== $command->address && '' !== $command->address && strtolower( $fields['address'] ?? '' ) !== strtolower( $command->address ) ) {
			return VerificationResult::invalid( VerificationErrorCode::ADDRESS_MISMATCH );
		}

		$warnings = $this->warnings( $data['warnings'] ?? array() );

		if ( null === $command->message && ! in_array( NativeVerifier::WARNING_PAYLOAD_NOT_CHECKED, $warnings, true ) ) {
			$warnings[] = NativeVerifier::WARNING_PAYLOAD_NOT_CHECKED;
		}

		return VerificationResult::valid(
			message: $fields['message'],
			address: $fields['address'],
			public_key: $fields['public_key'],
			stake_key: $fields['stake_key'],
			algorithm: $fields['algorithm'] ?? 'Ed25519',
			warnings: $warnings,
		);
	}

	/**
	 * Maps the error code of the remote response to the enum.
	 *
	 * A missing code means the signature was rejected. An unknown code means
	 * the response does not follow the contract.
	 *
	 * @param mixed $code
	 */
	private function error_code( mixed $code ): VerificationErrorCode {
		if ( null === $code ) {
			return VerificationErrorCode::INVALID_SIGNATURE;
		}

		if ( ! is_string( $code ) ) {
			return VerificationErrorCode::INVALID_VERIFIER_RESPONSE;
		}

		return VerificationErrorCode::tryFrom( $code ) ?? VerificationErrorCode::INVALID_VERIFIER_RESPONSE;
	}

	/**
	 * Keeps only string warnings from the remote response.
	 *
	 * @param mixed $warnings
	 * @return string[]
	 */
	private function warnings( mixed $warnings ): array {
		if ( ! is_array( $warnings ) ) {
			return array();
		}

		return array_values( array_filter( $warnings, 'is_string' ) );
	}
}
