<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Cose;

use lloc\CardanoSignatureVerifier\Cbor\ByteString;
use lloc\CardanoSignatureVerifier\Cbor\CborDecoder;
use lloc\CardanoSignatureVerifier\Cbor\CborEncoder;
use lloc\CardanoSignatureVerifier\Cbor\CborException;
use lloc\CardanoSignatureVerifier\Cbor\CborMap;
use lloc\CardanoSignatureVerifier\Cbor\Tagged;
use lloc\CardanoSignatureVerifier\VerificationErrorCode;

/**
 * A COSE_Sign1 structure as CIP-30 wallets return it (CIP-8).
 *
 * Only an attached, unhashed payload with an EdDSA signature and an address
 * in the protected header is accepted.
 */
final readonly class CoseSign1
{
    private const TAG_COSE_SIGN1 = 18;
    private const LABEL_ALG = 1;
    private const LABEL_KID = 4;
    private const ALG_EDDSA = -8;
    private const SIGNATURE_BYTES = 64;

    /**
     * @param non-empty-string $signature 64 bytes.
     */
    private function __construct(
        public string $protectedHeader,
        public string $address,
        public ?string $kid,
        public string $payload,
        public string $signature
    ) {
    }

    public static function fromBytes(string $bytes): self
    {
        try {
            $structure = CborDecoder::decode($bytes);
        } catch (CborException) {
            throw new CoseException(VerificationErrorCode::MALFORMED_INPUT);
        }

        if ($structure instanceof Tagged && $structure->tag === self::TAG_COSE_SIGN1) {
            $structure = $structure->value;
        }

        [$protected, $unprotected, $payload, $signature] = self::parts($structure);
        [$address, $kid] = self::protectedHeader($protected->bytes);

        if ($unprotected->get('hashed') === true) {
            throw new CoseException(VerificationErrorCode::HASHED_PAYLOAD);
        }

        // An empty payload stands for a detached one, which is not supported.
        if ($payload->bytes === '') {
            throw new CoseException(VerificationErrorCode::MALFORMED_INPUT);
        }

        /** @var non-empty-string $signatureBytes checked in parts(): 64 bytes */
        $signatureBytes = $signature->bytes;

        return new self($protected->bytes, $address, $kid, $payload->bytes, $signatureBytes);
    }

    /**
     * The bytes the signer signed: Sig_structure from RFC 9052, with the
     * protected header exactly as received.
     */
    public function signedData(): string
    {
        return CborEncoder::array([
            'Signature1',
            new ByteString($this->protectedHeader),
            new ByteString(''),
            new ByteString($this->payload),
        ]);
    }

    /**
     * @return array{ByteString, CborMap, ByteString, ByteString}
     */
    private static function parts(mixed $structure): array
    {
        if (!is_array($structure) || count($structure) !== 4) {
            throw new CoseException(VerificationErrorCode::MALFORMED_INPUT);
        }

        [$protected, $unprotected, $payload, $signature] = $structure;

        if (
            !$protected instanceof ByteString
            || !$unprotected instanceof CborMap
            || !$payload instanceof ByteString
            || !$signature instanceof ByteString
            || strlen($signature->bytes) !== self::SIGNATURE_BYTES
        ) {
            throw new CoseException(VerificationErrorCode::MALFORMED_INPUT);
        }

        return [$protected, $unprotected, $payload, $signature];
    }

    /**
     * @return array{string, string|null} The address bytes and the optional kid.
     */
    private static function protectedHeader(string $bytes): array
    {
        try {
            $header = CborDecoder::decode($bytes);
        } catch (CborException) {
            throw new CoseException(VerificationErrorCode::MALFORMED_INPUT);
        }

        if (!$header instanceof CborMap) {
            throw new CoseException(VerificationErrorCode::MALFORMED_INPUT);
        }

        if ($header->get(self::LABEL_ALG) !== self::ALG_EDDSA) {
            throw new CoseException(VerificationErrorCode::UNSUPPORTED_ALGORITHM);
        }

        $address = $header->get('address');
        $kid = $header->get(self::LABEL_KID);

        if (!$address instanceof ByteString || ($kid !== null && !$kid instanceof ByteString)) {
            throw new CoseException(VerificationErrorCode::MALFORMED_INPUT);
        }

        return [$address->bytes, $kid?->bytes];
    }
}
