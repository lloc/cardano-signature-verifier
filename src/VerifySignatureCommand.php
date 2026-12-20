<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier;

/**
 * A signature to verify.
 *
 * $message is the expected payload. Null means: do not compare, the caller
 * checks the payload returned in VerificationResult::$message.
 */
final readonly class VerifySignatureCommand {

	public function __construct(
		public ?string $message,
		public string $signature,
		public string $public_key,
		public ?string $address = null,
		public ?string $wallet_name = null,
		public ?string $format = 'cip30'
	) {
	}
}
