<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Cbor;

use lloc\CardanoSignatureVerifier\Cbor\ByteString;
use lloc\CardanoSignatureVerifier\Cbor\CborDecoder;
use lloc\CardanoSignatureVerifier\Cbor\CborEncoder;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class CborEncoderTest extends AbstractTestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function lengthProvider(): array
    {
        return [
            'inline' => [23, '57'],
            'one byte' => [24, '5818'],
            'one byte max' => [255, '58ff'],
            'two bytes' => [256, '590100'],
            'four bytes' => [65536, '5a00010000'],
        ];
    }

    #[DataProvider('lengthProvider')]
    public function testUsesShortestLength(int $length, string $head): void
    {
        $encoded = CborEncoder::bytes(str_repeat('x', $length));

        $this->assertSame($head, bin2hex(substr($encoded, 0, intdiv(strlen($head), 2))));
        $this->assertSame(strlen($head) / 2 + $length, strlen($encoded));
    }

    public function testEncodesText(): void
    {
        $this->assertSame('6449455446', bin2hex(CborEncoder::text('IETF')));
    }

    public function testEncodesSigStructureThatDecodesBack(): void
    {
        $encoded = CborEncoder::array([
            'Signature1',
            new ByteString("\xa1\x01\x27"),
            new ByteString(''),
            new ByteString('payload'),
        ]);
        $decoded = CborDecoder::decode($encoded);

        $this->assertIsArray($decoded);
        $this->assertSame('Signature1', $decoded[0]);
        $this->assertInstanceOf(ByteString::class, $decoded[1]);
        $this->assertSame("\xa1\x01\x27", $decoded[1]->bytes);
        $this->assertInstanceOf(ByteString::class, $decoded[3]);
        $this->assertSame('payload', $decoded[3]->bytes);
    }
}
