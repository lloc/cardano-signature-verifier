<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Tests\Unit\Cbor;

use lloc\CardanoSignatureVerifier\Cbor\ByteString;
use lloc\CardanoSignatureVerifier\Cbor\CborDecoder;
use lloc\CardanoSignatureVerifier\Cbor\CborException;
use lloc\CardanoSignatureVerifier\Cbor\CborMap;
use lloc\CardanoSignatureVerifier\Cbor\Tagged;
use lloc\CardanoSignatureVerifier\Tests\AbstractTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class CborDecoderTest extends AbstractTestCase
{
    /**
     * Examples from RFC 8949, Appendix A.
     *
     * @return array<string, array{string, mixed}>
     */
    public static function scalarProvider(): array
    {
        return [
            'zero' => ['00', 0],
            'twenty-three' => ['17', 23],
            'twenty-four' => ['1818', 24],
            'thousand' => ['1903e8', 1000],
            'million' => ['1a000f4240', 1000000],
            'large' => ['1b000000e8d4a51000', 1000000000000],
            'minus one' => ['20', -1],
            'minus thousand' => ['3903e7', -1000],
            'false' => ['f4', false],
            'true' => ['f5', true],
            'null' => ['f6', null],
            'text' => ['6449455446', 'IETF'],
            'unicode text' => ['62c3bc', "\u{00fc}"],
            'empty list' => ['80', []],
            'list' => ['83010203', [1, 2, 3]],
            'nested list' => ['8301820203820405', [1, [2, 3], [4, 5]]],
        ];
    }

    #[DataProvider('scalarProvider')]
    public function testDecodesRfcExamples(string $hex, mixed $expected): void
    {
        $this->assertSame($expected, CborDecoder::decode((string) hex2bin($hex)));
    }

    public function testDecodesByteString(): void
    {
        $value = CborDecoder::decode((string) hex2bin('4401020304'));

        $this->assertInstanceOf(ByteString::class, $value);
        $this->assertSame("\x01\x02\x03\x04", $value->bytes);
    }

    public function testDecodesMapWithIntAndTextKeys(): void
    {
        // {1: 2, "1": "a"}: a PHP array would merge both keys.
        $map = CborDecoder::decode((string) hex2bin('a2010261316161'));
        $this->assertInstanceOf(CborMap::class, $map);
        $this->assertSame(2, $map->get(1));
        $this->assertSame('a', $map->get('1'));
        $this->assertTrue($map->has('1'));
        $this->assertFalse($map->has(2));
        $this->assertNull($map->get('missing'));
    }

    public function testDecodesTag(): void
    {
        $value = CborDecoder::decode((string) hex2bin('d28100'));

        $this->assertInstanceOf(Tagged::class, $value);
        $this->assertSame(18, $value->tag);
        $this->assertSame([0], $value->value);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidProvider(): array
    {
        return [
            'empty' => [''],
            'trailing byte' => ['0000'],
            'truncated integer' => ['19ff'],
            'truncated bytes' => ['4401'],
            'indefinite array' => ['9f01ff'],
            'indefinite bytes' => ['5f4101ff'],
            'reserved info' => ['1c'],
            'float' => ['f93c00'],
            'undefined' => ['f7'],
            'simple value' => ['f820'],
            'integer beyond PHP_INT_MAX' => ['1bffffffffffffffff'],
            'invalid utf-8' => ['61ff'],
            'map key not int or text' => ['a1f400'],
            'duplicate map key' => ['a201000100'],
            'array longer than input' => ['9a0000ffff'],
            'nesting too deep' => ['8181818181'],
        ];
    }

    #[DataProvider('invalidProvider')]
    public function testRejects(string $hex): void
    {
        $this->expectException(CborException::class);

        CborDecoder::decode((string) hex2bin($hex));
    }

    public function testDepthLimitIsConfigurable(): void
    {
        $this->assertSame([[[[[0]]]]], CborDecoder::decode((string) hex2bin('818181818100'), 5));
    }
}
