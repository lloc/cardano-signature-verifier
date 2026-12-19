<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Address;

use lloc\CardanoSignatureVerifier\Address\Address;
use lloc\CardanoSignatureVerifier\Address\Bech32;
use lloc\CardanoSignatureVerifier\Address\KeyHash;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;

class KeyHashTest extends AbstractTestCase
{
    public function testPaymentKeyHashMatchesCip19Vector(): void
    {
        $key = Bech32::decode(Cip19Vectors::PAYMENT_KEY)['data'];
        $address = Address::fromBech32(Cip19Vectors::MAINNET['type-06']);

        $this->assertSame($address->payment?->hash, KeyHash::fromPublicKey($key));
    }

    public function testStakeKeyHashMatchesCip19Vector(): void
    {
        $key = Bech32::decode(Cip19Vectors::STAKE_KEY)['data'];
        $address = Address::fromBech32(Cip19Vectors::MAINNET['type-14']);

        $this->assertSame($address->stake?->hash, KeyHash::fromPublicKey($key));
    }

    public function testRejectsWrongKeyLength(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        KeyHash::fromPublicKey(str_repeat("\0", 31));
    }
}
