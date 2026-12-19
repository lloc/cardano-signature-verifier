<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Address;

use lloc\CardanoSignatureVerifier\Address\Bech32;
use lloc\CardanoSignatureVerifier\Address\InvalidAddress;
use lloc\CardanoSignatureVerifier\Address\InvalidAddressReason;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class Bech32Test extends AbstractTestCase
{
    /**
     * Valid strings from the BIP-173 test vectors.
     *
     * @return array<string, array{string}>
     */
    public static function validProvider(): array
    {
        return [
            'shortest' => ['a12uel5l'],
            'all characters' => ['abcdef1qpzry9x8gf2tvdw0s3jn54khce6mua7lmqqqxw'],
            'separator in hrp' => ['split1checkupstagehandshakeupstreamerranterredcaperred2y9e3w'],
            'empty data, symbol hrp' => ['?1ezyfcl'],
        ];
    }

    #[DataProvider('validProvider')]
    public function testDecodeAndEncodeRoundTrip(string $bech32): void
    {
        $decoded = Bech32::decode($bech32);

        $this->assertSame($bech32, Bech32::encode($decoded['hrp'], $decoded['data']));
    }

    public function testDecodeAcceptsUppercase(): void
    {
        $this->assertSame('a', Bech32::decode('A12UEL5L')['hrp']);
    }

    /**
     * @return array<string, array{string, InvalidAddressReason}>
     */
    public static function invalidProvider(): array
    {
        return [
            'mixed case' => ['A12uel5l', InvalidAddressReason::BECH32_FORMAT],
            'no separator' => ['pzry9x0s0muk', InvalidAddressReason::BECH32_FORMAT],
            'empty hrp' => ['1pzry9x0s0muk', InvalidAddressReason::BECH32_FORMAT],
            'checksum too short' => ['a1qqqqq', InvalidAddressReason::BECH32_FORMAT],
            'invalid character' => ['a1b2uel5l', InvalidAddressReason::BECH32_FORMAT],
            'flipped character' => ['a12uel5m', InvalidAddressReason::BECH32_CHECKSUM],
            'bech32m checksum' => ['a1lqfn3a', InvalidAddressReason::BECH32_CHECKSUM],
            'too long' => ['a1' . str_repeat('q', 127), InvalidAddressReason::TOO_LONG],
        ];
    }

    #[DataProvider('invalidProvider')]
    public function testDecodeRejects(string $bech32, InvalidAddressReason $reason): void
    {
        try {
            Bech32::decode($bech32);
            $this->fail('Expected InvalidAddress.');
        } catch (InvalidAddress $exception) {
            $this->assertSame($reason, $exception->reason);
        }
    }

    /**
     * @return array<string, array{list<int>}>
     */
    public static function paddingProvider(): array
    {
        return [
            'five padding bits' => [[1]],
            'non-zero padding' => [[0, 1]],
        ];
    }

    /**
     * @param list<int> $values
     */
    #[DataProvider('paddingProvider')]
    public function testDecodeRejectsBadPadding(array $values): void
    {
        $this->expectException(InvalidAddress::class);

        Bech32::decode(self::withChecksum('a', $values));
    }

    /**
     * Builds a Bech32 string from raw 5-bit values with a valid checksum.
     *
     * @param list<int> $values
     */
    private static function withChecksum(string $hrp, array $values): string
    {
        $charset = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
        $generator = [0x3b6a57b2, 0x26508e6d, 0x1ea119fa, 0x3d4233dd, 0x2a1462b3];
        $expanded = [];

        foreach (str_split($hrp) as $char) {
            $expanded[] = ord($char) >> 5;
        }

        $expanded[] = 0;

        foreach (str_split($hrp) as $char) {
            $expanded[] = ord($char) & 31;
        }

        $checksum = 1;

        foreach ([...$expanded, ...$values, 0, 0, 0, 0, 0, 0] as $value) {
            $top = $checksum >> 25;
            $checksum = (($checksum & 0x1ffffff) << 5) ^ $value;

            foreach ($generator as $bit => $item) {
                $checksum ^= (($top >> $bit) & 1) === 1 ? $item : 0;
            }
        }

        $checksum ^= 1;

        for ($i = 0; $i < 6; $i++) {
            $values[] = ($checksum >> (5 * (5 - $i))) & 31;
        }

        $chars = array_map(static fn (int $value): string => $charset[$value], $values);

        return $hrp . '1' . implode('', $chars);
    }
}
