<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Cbor;

/**
 * Encodes the few structures a COSE verification needs: arrays, text and byte
 * strings, with the shortest length encoding.
 */
final class CborEncoder
{
    private const MAJOR_BYTES = 2;
    private const MAJOR_TEXT = 3;
    private const MAJOR_ARRAY = 4;

    /**
     * @param list<string|ByteString> $items Text strings and byte strings.
     */
    public static function array(array $items): string
    {
        $encoded = self::head(self::MAJOR_ARRAY, count($items));

        foreach ($items as $item) {
            $encoded .= $item instanceof ByteString ? self::bytes($item->bytes) : self::text($item);
        }

        return $encoded;
    }

    public static function bytes(string $bytes): string
    {
        return self::head(self::MAJOR_BYTES, strlen($bytes)) . $bytes;
    }

    public static function text(string $text): string
    {
        return self::head(self::MAJOR_TEXT, strlen($text)) . $text;
    }

    private static function head(int $major, int $length): string
    {
        $type = ($major << 5) & 0xe0;

        return match (true) {
            $length < 24 => chr(($type | $length) & 0xff),
            $length <= 0xff => chr($type | 24) . chr($length & 0xff),
            $length <= 0xffff => chr($type | 25) . pack('n', $length),
            $length <= 0xffffffff => chr($type | 26) . pack('N', $length),
            default => chr($type | 27) . pack('J', $length),
        };
    }
}
