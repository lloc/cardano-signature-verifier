<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Cose;

use lloc\CardanoSignatureVerifier\Cbor\ByteString;
use lloc\CardanoSignatureVerifier\Cbor\CborDecoder;
use lloc\CardanoSignatureVerifier\Cbor\CborException;
use lloc\CardanoSignatureVerifier\Cbor\CborMap;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;

/**
 * An Ed25519 COSE_Key as CIP-30 wallets return it.
 */
final readonly class CoseKey
{
    private const LABEL_KTY = 1;
    private const LABEL_KID = 2;
    private const LABEL_ALG = 3;
    private const LABEL_CRV = -1;
    private const LABEL_X = -2;
    private const KTY_OKP = 1;
    private const ALG_EDDSA = -8;
    private const CRV_ED25519 = 6;

    /**
     * @param non-empty-string $publicKey 32 bytes.
     */
    private function __construct(
        public string $publicKey,
        public ?string $kid
    ) {
    }

    public static function fromBytes(string $bytes): self
    {
        try {
            $map = CborDecoder::decode($bytes);
        } catch (CborException) {
            throw new CoseException(VerificationErrorCode::MALFORMED_INPUT);
        }

        if (!$map instanceof CborMap) {
            throw new CoseException(VerificationErrorCode::MALFORMED_INPUT);
        }

        $point = $map->get(self::LABEL_X);
        $kid = $map->get(self::LABEL_KID);

        if (
            $map->get(self::LABEL_KTY) !== self::KTY_OKP
            || $map->get(self::LABEL_ALG) !== self::ALG_EDDSA
            || $map->get(self::LABEL_CRV) !== self::CRV_ED25519
            || !$point instanceof ByteString
            || strlen($point->bytes) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            || ($kid !== null && !$kid instanceof ByteString)
        ) {
            throw new CoseException(VerificationErrorCode::UNSUPPORTED_KEY);
        }

        return new self($point->bytes, $kid?->bytes);
    }
}
