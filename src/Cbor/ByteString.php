<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Cbor;

/**
 * A CBOR byte string (major type 2), kept apart from text strings.
 */
final readonly class ByteString
{
    public function __construct(public string $bytes)
    {
    }
}
