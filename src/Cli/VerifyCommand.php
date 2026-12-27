<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Cli;

use lloc\CardanoSignatureVerifier\SignatureVerifierInterface;
use lloc\CardanoSignatureVerifier\VerifySignatureCommand;
use WP_CLI;

final readonly class VerifyCommand {

	public function __construct(
		private SignatureVerifierInterface $verifier
	) {
	}

	/**
	 * Verifies a Cardano CIP-8 signature.
	 *
	 * ## OPTIONS
	 *
	 * <signature>
	 * : The COSE-Sign1 signature.
	 *
	 * <public-key>
	 * : The COSE public key.
	 *
	 * [--address=<address>]
	 * : Optional Cardano address.
	 *
	 * [--message=<message>]
	 * : The signed message.
	 *
	 * ## EXAMPLES
	 *
	 *     wp crypto verify <sig> <key> --address=addr_test1...
	 *
	 * @when after_wp_load
	 *
	 * @param string[]              $args
	 * @phpstan-param list<string>          $args
	 * @param array<string, string> $assoc_args
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		$command = new VerifySignatureCommand(
			message: $assoc_args['message'] ?? null,
			signature: $args[0],
			public_key: $args[1],
			address: $assoc_args['address'] ?? null,
		);

		$result = $this->verifier->verify( $command );

		foreach ( $result->warnings as $warning ) {
			WP_CLI::warning( $warning );
		}

		if ( $result->valid ) {
			// Name the signer: "verified" alone hides who signed.
			WP_CLI::success(
				null === $result->address
					? 'Signature verified, signer address unknown.'
					: sprintf( 'Signature verified for %s.', $result->address )
			);

			return;
		}

		WP_CLI::error(
			sprintf( 'Verification failed: %s', $result->error_code->value ?? 'unknown' )
		);
	}
}
