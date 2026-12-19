<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Address;

/**
 * Bech32 as defined in BIP-173, without the 90-character limit.
 *
 * Cardano base addresses are longer than 90 characters, so the limit is
 * replaced by MAX_LENGTH. Bech32m is not supported.
 */
final class Bech32
{
    public const MAX_LENGTH = 128;

    private const CHARSET = 'qpzry9x8gf2tvdw0s3jn54khce6mua7l';
    private const GENERATOR = [0x3b6a57b2, 0x26508e6d, 0x1ea119fa, 0x3d4233dd, 0x2a1462b3];
    private const CHECKSUM_LENGTH = 6;

    /**
     * @return array{hrp: string, data: string} The HRP and the decoded bytes.
     */
    public static function decode(string $bech32): array
    {
        if (strlen($bech32) > self::MAX_LENGTH) {
            throw new InvalidAddress(InvalidAddressReason::TOO_LONG);
        }

        if (strtolower($bech32) !== $bech32 && strtoupper($bech32) !== $bech32) {
            throw new InvalidAddress(InvalidAddressReason::BECH32_FORMAT);
        }

        $bech32 = strtolower($bech32);
        $separator = strrpos($bech32, '1');

        if (
            $separator === false
            || $separator < 1
            || strlen($bech32) - $separator - 1 < self::CHECKSUM_LENGTH
        ) {
            throw new InvalidAddress(InvalidAddressReason::BECH32_FORMAT);
        }

        $hrp = substr($bech32, 0, $separator);
        $values = self::toValues(substr($bech32, $separator + 1));

        self::assertHrp($hrp);

        if (self::polymod([...self::expandHrp($hrp), ...$values]) !== 1) {
            throw new InvalidAddress(InvalidAddressReason::BECH32_CHECKSUM);
        }

        $payload = array_slice($values, 0, -self::CHECKSUM_LENGTH);

        return ['hrp' => $hrp, 'data' => self::fromFiveBits($payload)];
    }

    public static function encode(string $hrp, string $data): string
    {
        self::assertHrp($hrp);

        $values = self::toFiveBits($data);
        $polymod = self::polymod([...self::expandHrp($hrp), ...$values, 0, 0, 0, 0, 0, 0]) ^ 1;

        for ($i = 0; $i < self::CHECKSUM_LENGTH; $i++) {
            $values[] = ($polymod >> (5 * (5 - $i))) & 31;
        }

        $chars = array_map(static fn (int $value): string => self::CHARSET[$value], $values);

        return $hrp . '1' . implode('', $chars);
    }

    private static function assertHrp(string $hrp): void
    {
        if ($hrp === '' || preg_match('/^[\x21-\x7e]+$/', $hrp) !== 1) {
            throw new InvalidAddress(InvalidAddressReason::BECH32_FORMAT);
        }
    }

    /**
     * @return list<int>
     */
    private static function toValues(string $chars): array
    {
        $values = [];

        foreach (str_split($chars) as $char) {
            $value = strpos(self::CHARSET, $char);

            if ($value === false) {
                throw new InvalidAddress(InvalidAddressReason::BECH32_FORMAT);
            }

            $values[] = $value;
        }

        return $values;
    }

    /**
     * @return list<int>
     */
    private static function expandHrp(string $hrp): array
    {
        $high = [];
        $low = [];

        foreach (str_split($hrp) as $char) {
            $high[] = ord($char) >> 5;
            $low[] = ord($char) & 31;
        }

        return [...$high, 0, ...$low];
    }

    /**
     * @param list<int> $values
     */
    private static function polymod(array $values): int
    {
        $checksum = 1;

        foreach ($values as $value) {
            $top = $checksum >> 25;
            $checksum = (($checksum & 0x1ffffff) << 5) ^ $value;

            foreach (self::GENERATOR as $bit => $generator) {
                $checksum ^= (($top >> $bit) & 1) === 1 ? $generator : 0;
            }
        }

        return $checksum;
    }

    /**
     * @return list<int>
     */
    private static function toFiveBits(string $data): array
    {
        $accumulator = 0;
        $bits = 0;
        $values = [];

        foreach (str_split($data) as $char) {
            $accumulator = (($accumulator << 8) | ord($char)) & 0xffff;
            $bits += 8;

            while ($bits >= 5) {
                $bits -= 5;
                $values[] = ($accumulator >> $bits) & 31;
            }
        }

        if ($bits > 0) {
            $values[] = ($accumulator << (5 - $bits)) & 31;
        }

        return $values;
    }

    /**
     * Converts 5-bit groups back to bytes. Padding must be shorter than
     * five bits and all zero.
     *
     * @param list<int> $values
     */
    private static function fromFiveBits(array $values): string
    {
        $accumulator = 0;
        $bits = 0;
        $bytes = '';

        foreach ($values as $value) {
            $accumulator = (($accumulator << 5) | $value) & 0xfff;
            $bits += 5;

            if ($bits >= 8) {
                $bits -= 8;
                $bytes .= chr(($accumulator >> $bits) & 0xff);
            }
        }

        if ($bits >= 5 || (($accumulator << (8 - $bits)) & 0xff) !== 0) {
            throw new InvalidAddress(InvalidAddressReason::BECH32_FORMAT);
        }

        return $bytes;
    }
}
