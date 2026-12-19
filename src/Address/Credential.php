<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Address;

/**
 * A payment or stake credential: the Blake2b-224 hash of a key or a script.
 */
final readonly class Credential
{
    public const HASH_LENGTH = 28;

    public function __construct(
        public CredentialType $type,
        public string $hash
    ) {

        if (strlen($hash) !== self::HASH_LENGTH) {
            throw new \InvalidArgumentException('A credential hash has 28 bytes.');
        }
    }

    public function isKey(): bool
    {
        return $this->type === CredentialType::KEY;
    }
}
