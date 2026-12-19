<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier;

final readonly class VerificationResult {

	/**
	 * @param bool                       $valid
	 * @param string|null                $message
	 * @param string|null                $address
	 * @param string|null                $public_key
	 * @param string|null                $stake_key
	 * @param string|null                $algorithm
	 * @param string[]                   $warnings
	 * @param VerificationErrorCode|null $error_code
	 * @param bool                       $stake_key_signed
	 */
	public function __construct(
		public bool $valid,
		public ?string $message = null,
		public ?string $address = null,
		public ?string $public_key = null,
		public ?string $stake_key = null,
		public ?string $algorithm = null,
		public array $warnings = array(),
		public ?VerificationErrorCode $error_code = null,
		public bool $stake_key_signed = false,
	) {
	}

	/**
	 * @param string|null $message
	 * @param string|null $address
	 * @param string|null $public_key
	 * @param string|null $stake_key
	 * @param string|null $algorithm
	 * @param string[]    $warnings
	 * @param bool        $stake_key_signed
	 */
	public static function valid(
		?string $message = null,
		?string $address = null,
		?string $public_key = null,
		?string $stake_key = null,
		?string $algorithm = null,
		array $warnings = array(),
		bool $stake_key_signed = false
	): self {

		return new self(
			true,
			$message,
			$address,
			$public_key,
			$stake_key,
			$algorithm,
			$warnings,
			null,
			$stake_key_signed
		);
	}

	/**
	 * @param VerificationErrorCode $error_code
	 * @param string[]              $warnings
	 */
	public static function invalid( VerificationErrorCode $error_code, array $warnings = array() ): self {
		return new self( false, null, null, null, null, null, $warnings, $error_code );
	}
}
