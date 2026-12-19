<?php

declare(strict_types=1);

namespace lloc\CardanoSignatureVerifier\Cbor;

/**
 * A strict decoder for the CBOR subset that COSE structures use.
 *
 * Accepts unsigned and negative integers, byte and text strings, arrays, maps
 * with integer or text keys, tags, and the simple values false, true and null.
 * Rejects indefinite lengths, floats, other simple values, integers beyond
 * PHP_INT_MAX, nesting deeper than the given limit, and trailing bytes.
 *
 * Byte strings come back as ByteString, maps as CborMap, tags as Tagged.
 */
final class CborDecoder
{
    private const DEFAULT_MAX_DEPTH = 4;

    private string $data = '';
    private int $offset = 0;
    private int $maxDepth = self::DEFAULT_MAX_DEPTH;

    public static function decode(string $data, int $maxDepth = self::DEFAULT_MAX_DEPTH): mixed
    {
        $decoder = new self();
        $decoder->data = $data;
        $decoder->maxDepth = $maxDepth;

        $value = $decoder->item(0);

        if ($decoder->offset !== strlen($data)) {
            throw new CborException('Trailing bytes after the CBOR item.');
        }

        return $value;
    }

    private function item(int $depth): mixed
    {
        $initial = ord($this->read(1));
        $major = $initial >> 5;
        $info = $initial & 0x1f;

        if ($major === 7) {
            return $this->simple($info);
        }

        $argument = $this->argument($info);

        return match ($major) {
            0 => $argument,
            1 => -1 - $argument,
            2 => new ByteString($this->read($argument)),
            3 => $this->text($argument),
            4 => $this->list($argument, $depth),
            5 => $this->map($argument, $depth),
            default => new Tagged($argument, $this->item($depth)),
        };
    }

    private function argument(int $info): int
    {
        if ($info < 24) {
            return $info;
        }

        $value = match ($info) {
            24 => ord($this->read(1)),
            25 => $this->unpack('n', 2),
            26 => $this->unpack('N', 4),
            27 => $this->unpack('J', 8),
            default => throw new CborException('Indefinite or reserved length.'),
        };

        if ($value < 0) {
            throw new CborException('Integer beyond PHP_INT_MAX.');
        }

        return $value;
    }

    private function simple(int $info): ?bool
    {
        return match ($info) {
            20 => false,
            21 => true,
            22 => null,
            default => throw new CborException('Unsupported simple value or float.'),
        };
    }

    private function text(int $length): string
    {
        $text = $this->read($length);

        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new CborException('Text string is not UTF-8.');
        }

        return $text;
    }

    /**
     * @return list<mixed>
     */
    private function list(int $count, int $depth): array
    {
        $this->enter($depth, $count);
        $items = [];

        for ($i = 0; $i < $count; $i++) {
            $items[] = $this->item($depth + 1);
        }

        return $items;
    }

    private function map(int $count, int $depth): CborMap
    {
        $this->enter($depth, $count * 2);
        $entries = [];

        for ($i = 0; $i < $count; $i++) {
            $key = $this->item($depth + 1);

            if (!is_int($key) && !is_string($key)) {
                throw new CborException('Map keys must be integers or text.');
            }

            $entries[] = [$key, $this->item($depth + 1)];
        }

        return new CborMap($entries);
    }

    /**
     * Checks the nesting depth, and that the announced number of items can
     * fit in the remaining bytes (each item takes at least one byte).
     */
    private function enter(int $depth, int $items): void
    {
        if ($depth >= $this->maxDepth) {
            throw new CborException('Nesting too deep.');
        }

        if ($items > strlen($this->data) - $this->offset) {
            throw new CborException('Container longer than the input.');
        }
    }

    private function unpack(string $format, int $length): int
    {
        $unpacked = unpack($format, $this->read($length));

        if ($unpacked === false || !is_int($unpacked[1] ?? null)) {
            throw new CborException('Invalid integer.');
        }

        return $unpacked[1];
    }

    private function read(int $length): string
    {
        if ($length > strlen($this->data) - $this->offset) {
            throw new CborException('Unexpected end of input.');
        }

        $bytes = substr($this->data, $this->offset, $length);
        $this->offset += $length;

        return $bytes;
    }
}
