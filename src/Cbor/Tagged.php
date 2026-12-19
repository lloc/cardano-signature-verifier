<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Cbor;

/**
 * A tagged CBOR value (major type 6).
 */
final readonly class Tagged
{
    public function __construct(
        public int $tag,
        public mixed $value
    ) {
    }
}
