<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Address;

final class KeyHash
{
    /**
     * Returns the Blake2b-224 hash of an Ed25519 public key, as used in addresses.
     */
    public static function fromPublicKey(string $publicKey): string
    {
        if (strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw new \InvalidArgumentException('An Ed25519 public key has 32 bytes.');
        }

        return sodium_crypto_generichash($publicKey, '', Credential::HASH_LENGTH);
    }
}
