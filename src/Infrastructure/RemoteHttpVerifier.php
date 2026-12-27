<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Infrastructure;

use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;
use lloc\CardanoSignatureVerifier\VerificationResult;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Delegates verification to an HTTP service, through any PSR-18 client.
 *
 * Needs psr/http-client and psr/http-factory, which this package only
 * suggests, and an implementation such as Guzzle or symfony/http-client.
 * Timeouts are set on the client.
 */
final readonly class RemoteHttpVerifier implements SignatureVerifierInterface {

	public function __construct(
		private ClientInterface $client,
		private RequestFactoryInterface $request_factory,
		private StreamFactoryInterface $stream_factory,
		private string $endpoint,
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

		try {
			$body = json_encode( $payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES );
		} catch ( \JsonException ) {
			// Fails only on invalid UTF-8 in the input.
			return VerificationResult::invalid( VerificationErrorCode::MALFORMED_INPUT );
		}

		$request = $this->request_factory->createRequest( 'POST', $this->endpoint )
			->withHeader( 'Content-Type', 'application/json' )
			->withHeader( 'Accept', 'application/json' )
			->withBody( $this->stream_factory->createStream( $body ) );

		if ( null !== $this->api_key && '' !== $this->api_key ) {
			$request = $request->withHeader( 'Authorization', 'Bearer ' . $this->api_key );
		}

		try {
			$response = $this->client->sendRequest( $request );
		} catch ( ClientExceptionInterface ) {
			return VerificationResult::invalid( VerificationErrorCode::VERIFIER_UNREACHABLE );
		}

		$status = $response->getStatusCode();
		$data   = json_decode( (string) $response->getBody(), true );

		if ( 200 !== $status || ! is_array( $data ) ) {
			return VerificationResult::invalid( VerificationErrorCode::INVALID_VERIFIER_RESPONSE );
		}

		$valid = $data['valid'] ?? null;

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

		$stake_key_signed = $data['stake_key_signed'] ?? false;

		// A proven stake key means that the reward address itself signed.
		if (
			! is_bool( $stake_key_signed )
			|| ( $stake_key_signed && ( null === $fields['stake_key'] || $fields['stake_key'] !== $fields['address'] ) )
		) {
			return VerificationResult::invalid( VerificationErrorCode::INVALID_VERIFIER_RESPONSE );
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
			stake_key_signed: $stake_key_signed,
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
