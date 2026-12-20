<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Address;

final class KeyHash {

	/**
	 * Returns the Blake2b-224 hash of an Ed25519 public key, as used in addresses.
	 *
	 * @param string $public_key
	 * @throws \InvalidArgumentException When the input has the wrong length.
	 */
	public static function from_public_key( string $public_key ): string {
		if ( strlen( $public_key ) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ) {
			throw new \InvalidArgumentException( 'An Ed25519 public key has 32 bytes.' );
		}

		return sodium_crypto_generichash( $public_key, '', Credential::HASH_LENGTH );
	}
}
